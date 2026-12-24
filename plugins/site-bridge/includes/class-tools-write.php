<?php
/**
 * SBR_Tools_Write — write and admin tools.
 *
 * The caller (SBR_Site::execute) has already checked the site's level,
 * the open write window and the connection's scope. These tools only use
 * WordPress APIs (REST, update_option, media_handle_sideload, the
 * upgraders), so plugins' own hooks, validation and caches run.
 *
 * A tool may return '_log_extra' (e.g. the old value of an option): the
 * executor moves it into the audit log and drops it from the answer.
 */

defined( 'ABSPATH' ) || exit;

final class SBR_Tools_Write {

	/* =====================================================================
	 * Write
	 * =================================================================== */

	public static function tool_rest_write( array $a ) {
		$method = strtoupper( SBR_Tools::a_str( $a, 'method' ) );
		if ( ! in_array( $method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ) {
			return new WP_Error( 'sbr_args', 'method must be POST, PUT, PATCH or DELETE.' );
		}
		$body  = SBR_Tools::a_obj( $a, 'body' );
		$query = SBR_Tools::a_obj( $a, 'query' );
		$route = SBR_Tools::a_str( $a, 'route' );
		// 1.13.11: meta goes around the content filters, so protected and
		// plugin keys are refused and values get the author's HTML filter.
		// 1.13.12: wherever WordPress may read it from (body, query, the
		// route's query string) and at any depth (batch items, line items).
		$more = array();
		if ( false !== strpos( $route, '?' ) ) {
			parse_str( (string) substr( $route, strpos( $route, '?' ) + 1 ), $more );
		}
		$path = '/' . ltrim( strtolower( (string) strtok( $route, '?' ) ), '/' );
		foreach ( array( $body, $query, (array) $more ) as $part ) {
			$why = SBR_Guard::blocked_meta_deep( $part );
			if ( '' !== $why ) {
				return new WP_Error( 'sbr_meta', $why );
			}
			// 1.16.1: downloadable files of products only from the uploads.
			if ( 1 === preg_match( '#^/wc/#', $path ) ) {
				$why = SBR_Guard::blocked_downloads( $part );
				if ( '' !== $why ) {
					return new WP_Error( 'sbr_downloads', $why );
				}
			}
			// 1.17.0: no new e-mail address on an existing order while
			// personal data is masked: WooCommerce mails the order, with
			// the customer's address and phone, to its billing e-mail.
			$why = SBR_Guard::blocked_order_mail( $path, $method, $part );
			if ( '' !== $why ) {
				return new WP_Error( 'sbr_order_mail', $why );
			}
			// 1.17.0: content the site fetches from later (feeds, embeds,
			// pingbacks) only with public addresses.
			$why = SBR_Guard::blocked_fetch_targets( $part );
			if ( '' !== $why ) {
				return new WP_Error( 'sbr_fetch', $why );
			}
		}
		if ( 1 !== preg_match( '#^/wp/v2/(widgets|sidebars)(/|$)#', $path ) ) {
			return SBR_Tools::rest( $method, $route, $query, $body );
		}
		// 1.14.0: widgets and sidebars (Access → «Widgets»). The route is
		// checked by SBR_Tools::rest; the body and the backup are here.
		$why = SBR_Guard::blocked_widget_route( $path );
		if ( '' === $why ) {
			$why = SBR_Guard::blocked_widget_ids( $path, $method, array( $body, $query, (array) $more ) );
		}
		if ( '' !== $why ) {
			return new WP_Error( 'sbr_route', $why );
		}
		// 1.17.0: a widget is written only from instance in the body, where
		// its checks run. WordPress also reads instance from the query and
		// takes a URL-encoded form_data (which can name another widget).
		foreach ( array( $query, (array) $more ) as $part ) {
			if ( array_key_exists( 'instance', $part ) || array_key_exists( 'form_data', $part ) ) {
				return new WP_Error( 'sbr_widget', 'Send a widget\'s instance in the body only, not in the query.' );
			}
		}
		if ( array_key_exists( 'form_data', $body ) ) {
			return new WP_Error( 'sbr_widget', 'Widgets are written with instance.raw, not form_data.' );
		}
		$before = self::widget_backup( $path );
		// A caller saw this widget masked: its real e-mails, phones and
		// IPs come back where the body still holds their masked form.
		if ( isset( $before['instance'], $body['instance']['raw'] ) && is_array( $body['instance']['raw'] ) && SBR_Settings::v( 'pii_mask' ) ) {
			$old_text                = implode( "\n", self::strings( $before['instance'] ) );
			$body['instance']['raw'] = self::map_strings(
				$body['instance']['raw'],
				static function ( string $v ) use ( $old_text ): string {
					return SBR_Guard::unmask_from( $v, $old_text );
				}
			);
		}
		$why = SBR_Guard::blocked_widget_body( $body );
		if ( '' !== $why ) {
			return new WP_Error( 'sbr_widget', $why );
		}
		$out = SBR_Tools::rest( $method, $route, $query, $body );
		if ( is_array( $out ) ) {
			$out['_log_extra'] = $before;
		}
		return $out;
	}

	/** 1.14.0: every string leaf of a value. */
	private static function strings( $v, int $depth = 0 ): array {
		if ( is_string( $v ) ) {
			return array( $v );
		}
		if ( $depth > 40 || ( ! is_array( $v ) && ! is_object( $v ) ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) $v as $x ) {
			$out = array_merge( $out, self::strings( $x, $depth + 1 ) );
		}
		return $out;
	}

	/** 1.14.0: $fn applied to every string leaf of an array. */
	private static function map_strings( array $a, callable $fn, int $depth = 0 ): array {
		foreach ( $a as $k => $v ) {
			if ( is_string( $v ) ) {
				$a[ $k ] = $fn( $v );
			} elseif ( is_array( $v ) && $depth < 40 ) {
				$a[ $k ] = self::map_strings( $v, $fn, $depth + 1 );
			}
		}
		return $a;
	}

	/**
	 * 1.14.0: the state a widget write replaces, for the audit log (the
	 * real values, not the masked answer): the sidebars and, for one
	 * widget, its stored instance.
	 */
	private static function widget_backup( string $path ): array {
		$back = array( 'sidebars_widgets' => get_option( 'sidebars_widgets', array() ) );
		if ( 1 === preg_match( '#^/wp/v2/widgets/([a-z0-9_\-]+)-([0-9]+)/?$#', $path, $m ) ) {
			$all              = get_option( 'widget_' . $m[1], array() );
			$back['widget']   = $m[1] . '-' . $m[2];
			$back['instance'] = is_array( $all ) && array_key_exists( (int) $m[2], $all ) ? $all[ (int) $m[2] ] : null;
		}
		return $back;
	}

	public static function tool_option_set( array $a ) {
		$name = SBR_Guard::option_name( SBR_Tools::a_str( $a, 'name' ) );
		if ( '' === $name ) {
			return new WP_Error( 'sbr_args', 'Invalid option name: plain ASCII without spaces, written exactly as it is stored (same case).' );
		}
		$why = SBR_Guard::blocked_option( $name );
		if ( '' !== $why ) {
			return new WP_Error( 'sbr_option', $why );
		}
		if ( ! array_key_exists( 'value', $a ) ) {
			return new WP_Error( 'sbr_args', 'Give a value.' );
		}
		$sentinel = new stdClass();
		$old      = get_option( $name, $sentinel );
		$existed  = $old !== $sentinel;
		// 1.13.9: a value with secrets inside (gateway keys in a settings
		// array) is neither replaced nor written.
		if ( ( $existed && SBR_Guard::has_secret_key( $old ) ) || SBR_Guard::has_secret_key( $a['value'] ) ) {
			return new WP_Error( 'sbr_option', 'This option holds secrets inside its value, so it changes only on the site.' );
		}
		// 1.13.11: options are often printed as they are, so their HTML gets
		// the same filter as an author's content.
		if ( null !== SBR_Guard::unfiltered_string( $a['value'] ) ) {
			return new WP_Error( 'sbr_option', 'The value holds HTML that an author could not save, so it changes only on the site.' );
		}
		$autoload = array_key_exists( 'autoload', $a ) ? SBR_Tools::a_bool( $a, 'autoload' ) : null;
		$changed  = update_option( $name, $a['value'], $autoload );
		$shown    = $existed ? ( is_string( $old ) ? SBR_Guard::clean_string( $old ) : SBR_Guard::clean_tree( is_object( $old ) ? get_object_vars( $old ) : $old ) ) : null;
		// 1.13.8: the old value is masked like option_get masks it.
		if ( $existed && SBR_Settings::v( 'pii_mask' ) && is_scalar( $shown ) && SBR_Guard::is_pii( $name ) ) {
			$shown = SBR_Guard::mask_value( $name, $shown );
		}
		return array(
			'name'       => $name,
			'existed'    => $existed,
			'changed'    => (bool) $changed,
			'old'        => $shown,
			'_log_extra' => array(
				'option'  => $name,
				'existed' => $existed,
				'old'     => $existed ? $old : null,
			),
		);
	}

	public static function tool_media_upload_from_url( array $a ) {
		$url = SBR_Tools::a_str( $a, 'url' );
		// 1.13.2: Core's public check (169.254/16, 100.64/10 and the other
		// non-public ranges), on the URL and on every redirect.
		if ( ! wp_http_validate_url( $url ) || ! Noxpress_Safe::public_url( $url ) ) {
			return new WP_Error( 'sbr_args', 'Invalid or non-public URL.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( $url );
		if ( ! $tmp ) {
			return new WP_Error( 'sbr_http', 'Download failed: no temporary file.' );
		}
		$res = Noxpress_Safe::public_get(
			$url,
			array(
				'timeout'  => 60,
				'stream'   => true,
				'filename' => $tmp,
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'sbr_http', 'Download failed: ' . ( is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . (int) wp_remote_retrieve_response_code( $res ) ) );
		}
		$name = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$name = '' === $name ? 'file' : $name;
		$file = array(
			'name'     => sanitize_file_name( rawurldecode( $name ) ),
			'tmp_name' => $tmp,
		);
		$post = SBR_Tools::a_int( $a, 'post_id', 0, 0, PHP_INT_MAX );
		$id   = media_handle_sideload( $file, $post, SBR_Tools::a_str( $a, 'title' ) ? sanitize_text_field( SBR_Tools::a_str( $a, 'title' ) ) : null );
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$alt = SBR_Tools::a_str( $a, 'alt' );
		if ( '' !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}
		return array(
			'id'   => (int) $id,
			'url'  => wp_get_attachment_url( $id ),
			'mime' => get_post_mime_type( $id ),
		);
	}

	public static function tool_cache_flush( array $a ): array {
		$done = array();
		if ( wp_cache_flush() ) {
			$done[] = 'object cache';
		}
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients();
			$done[] = 'WooCommerce product transients';
		}
		if ( function_exists( 'wc_delete_shop_order_transients' ) ) {
			wc_delete_shop_order_transients();
			$done[] = 'WooCommerce order transients';
		}
		// The suite's page cache (Fast Pages 1.0.0+, Bible §6): everything.
		if ( has_action( 'noxpress_purge_page_cache' ) ) {
			do_action( 'noxpress_purge_page_cache' );
			$done[] = 'page cache';
		}
		return array( 'flushed' => $done );
	}

	/** The class an ability call needs: read, write or admin. */
	public static function ability_class( array $a ): string {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			return 'write';
		}
		$ab = wp_get_ability( SBR_Tools::a_str( $a, 'name' ) );
		if ( ! $ab ) {
			return 'write';
		}
		$meta = method_exists( $ab, 'get_meta' ) ? (array) $ab->get_meta() : array();
		$ann  = (array) ( $meta['annotations'] ?? array() );
		if ( ! empty( $ann['destructive'] ) ) {
			return 'admin';
		}
		if ( ! empty( $ann['readonly'] ) ) {
			return 'read';
		}
		return 'write';
	}

	/** 1.17.0: a pending scope proposal; nothing is in force until the owner approves it. */
	public static function tool_window_scope_propose( array $a ) {
		return SBR_Scope::propose( $a );
	}

	public static function tool_ability_run( array $a ) {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			return new WP_Error( 'sbr_tool', 'This site has no Abilities API (WordPress 6.9+).' );
		}
		$ab = wp_get_ability( SBR_Tools::a_str( $a, 'name' ) );
		if ( ! $ab ) {
			return new WP_Error( 'sbr_args', 'Unknown ability.' );
		}
		$res = $ab->execute( $a['input'] ?? null );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array( 'result' => SBR_Guard::clean_tree( $res ) );
	}

	/** Closes the write window now (it never opens or extends it). */
	public static function tool_write_window_close( array $a ): array {
		$was = SBR_Settings::window_until();
		SBR_Settings::close_window( 'claude' );
		return array(
			'closed'     => true,
			'was_until'  => $was ? gmdate( 'c', $was ) : null,
			'_log_extra' => array( 'was_until' => $was ),
		);
	}

	/* =====================================================================
	 * Admin: plugins, themes, channel
	 * =================================================================== */

	/**
	 * 1.13.2: the run-as user must hold WordPress's own capability for the
	 * change (on multisite only network administrators do), not only the
	 * site's admin level.
	 */
	private static function may( string ...$caps ) {
		foreach ( $caps as $cap ) {
			if ( ! current_user_can( $cap ) ) {
				return new WP_Error( 'sbr_cap', 'The run-as user lacks the "' . $cap . '" capability on this site.' );
			}
		}
		return true;
	}

	private static function upgrader_ready() {
		if ( ! wp_is_file_mod_allowed( 'site_bridge' ) ) {
			return new WP_Error( 'sbr_files', 'DISALLOW_FILE_MODS is set on this site: plugins and themes cannot change.' );
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( 'direct' !== get_filesystem_method() || ! WP_Filesystem() ) {
			return new WP_Error( 'sbr_files', 'WordPress needs FTP credentials to write files on this server, so remote installs and updates are not possible.' );
		}
		return true;
	}

	/** Plugin file for a slug or a file, or ''. */
	private static function plugin_file( string $p ): string {
		$all = get_plugins();
		if ( isset( $all[ $p ] ) ) {
			return $p;
		}
		foreach ( array_keys( $all ) as $file ) {
			if ( 0 === strpos( $file, $p . '/' ) || $file === $p . '.php' ) {
				return $file;
			}
		}
		return '';
	}

	private static function zip_allowed( string $url ): bool {
		if ( 0 !== strpos( $url, 'https://' ) ) {
			return false;
		}
		// The prefix is compared as text: no dot segments (an HTTP client
		// resolves "/../" and leaves the prefix), escapes, user info,
		// query or fragment.
		if ( preg_match( '#[%\\\\@?\#]|/\.\.?(/|$)#', $url ) ) {
			return false;
		}
		foreach ( SBR_Settings::lines( 'zip_hosts' ) as $prefix ) {
			if ( 0 === strpos( $url, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	public static function tool_plugins_install( array $a ) {
		$cap = self::may( 'install_plugins', 'activate_plugins' );
		if ( is_wp_error( $cap ) ) {
			return $cap;
		}
		$ok = self::upgrader_ready();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$items = isset( $a['items'] ) && is_array( $a['items'] ) ? array_slice( $a['items'], 0, 20 ) : array();
		if ( ! $items ) {
			return new WP_Error( 'sbr_args', 'Give items: [{"slug": "…"} or {"zip_url": "…"}].' );
		}
		$out = array();
		foreach ( $items as $item ) {
			$item = is_array( $item ) ? $item : array( 'slug' => (string) $item );
			$slug = sanitize_key( SBR_Tools::a_str( $item, 'slug' ) );
			$zip  = SBR_Tools::a_str( $item, 'zip_url' );
			$row  = array(
				'slug'    => $slug,
				'zip_url' => $zip,
			);
			if ( '' !== $slug && '' !== self::plugin_file( $slug ) ) {
				$row['status'] = 'already installed';
				$row['file']   = self::plugin_file( $slug );
			} else {
				if ( '' !== $zip ) {
					if ( ! self::zip_allowed( $zip ) ) {
						$row['status'] = 'error';
						$row['error']  = 'This zip URL is not in the allowed hosts of the site\'s settings.';
						$out[]         = $row;
						continue;
					}
					$package = $zip;
				} elseif ( '' !== $slug ) {
					$api = plugins_api(
						'plugin_information',
						array(
							'slug'   => $slug,
							'fields' => array( 'sections' => false ),
						)
					);
					if ( is_wp_error( $api ) || empty( $api->download_link ) ) {
						$row['status'] = 'error';
						$row['error']  = is_wp_error( $api ) ? $api->get_error_message() : 'No download link.';
						$out[]         = $row;
						continue;
					}
					$package = (string) $api->download_link;
				} else {
					$row['status'] = 'error';
					$row['error']  = 'Give a slug or a zip_url.';
					$out[]         = $row;
					continue;
				}
				$skin     = new WP_Ajax_Upgrader_Skin();
				$upgrader = new Plugin_Upgrader( $skin );
				$res      = $upgrader->install( $package );
				if ( true !== $res ) {
					$err           = is_wp_error( $res ) ? $res : $skin->get_errors();
					$row['status'] = 'error';
					$row['error']  = is_wp_error( $err ) && $err->has_errors() ? $err->get_error_message() : 'The install failed.';
					$out[]         = $row;
					continue;
				}
				$row['status'] = 'installed';
				$row['file']   = (string) $upgrader->plugin_info();
			}
			if ( SBR_Tools::a_bool( $a, 'activate' ) && ! empty( $row['file'] ) && ! is_plugin_active( $row['file'] ) ) {
				$act              = activate_plugin( $row['file'] );
				$row['activated'] = ! is_wp_error( $act );
				if ( is_wp_error( $act ) ) {
					$row['activate_error'] = $act->get_error_message();
				}
			}
			$out[] = $row;
		}
		wp_clean_plugins_cache();
		return array( 'results' => $out );
	}

	public static function tool_plugins_activate( array $a ) {
		$cap = self::may( 'activate_plugins' );
		if ( is_wp_error( $cap ) ) {
			return $cap;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$out = array();
		foreach ( SBR_Tools::a_list( $a, 'plugins', 50 ) as $p ) {
			$file = self::plugin_file( $p );
			if ( '' === $file ) {
				$out[] = array(
					'plugin' => $p,
					'status' => 'error',
					'error'  => 'Not installed.',
				);
				continue;
			}
			if ( is_plugin_active( $file ) ) {
				$out[] = array(
					'plugin' => $p,
					'file'   => $file,
					'status' => 'already active',
				);
				continue;
			}
			// 1.13.2: on multisite a network-only plugin needs a network administrator.
			if ( is_multisite() && is_network_only_plugin( $file ) && ! current_user_can( 'manage_network_plugins' ) ) {
				$out[] = array(
					'plugin' => $p,
					'file'   => $file,
					'status' => 'error',
					'error'  => 'This plugin activates only for the whole network, which needs a network administrator.',
				);
				continue;
			}
			$res   = activate_plugin( $file );
			$out[] = is_wp_error( $res )
				? array(
					'plugin' => $p,
					'file'   => $file,
					'status' => 'error',
					'error'  => $res->get_error_message(),
				)
				: array(
					'plugin' => $p,
					'file'   => $file,
					'status' => 'activated',
				);
		}
		return array( 'results' => $out );
	}

	public static function tool_plugins_deactivate( array $a ) {
		$cap = self::may( 'activate_plugins' );
		if ( is_wp_error( $cap ) ) {
			return $cap;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$self = plugin_basename( SBR_FILE );
		$out  = array();
		foreach ( SBR_Tools::a_list( $a, 'plugins', 50 ) as $p ) {
			$file = self::plugin_file( $p );
			if ( '' === $file ) {
				$out[] = array(
					'plugin' => $p,
					'status' => 'error',
					'error'  => 'Not installed.',
				);
				continue;
			}
			if ( $file === $self ) {
				$out[] = array(
					'plugin' => $p,
					'status' => 'error',
					'error'  => 'Site Bridge never deactivates itself.',
				);
				continue;
			}
			if ( ! is_plugin_active( $file ) ) {
				$out[] = array(
					'plugin' => $p,
					'file'   => $file,
					'status' => 'already inactive',
				);
				continue;
			}
			// 1.13.2: a network-activated plugin is off for every site only by a network administrator.
			if ( is_multisite() && is_plugin_active_for_network( $file ) && ! current_user_can( 'manage_network_plugins' ) ) {
				$out[] = array(
					'plugin' => $p,
					'file'   => $file,
					'status' => 'error',
					'error'  => 'This plugin is active for the whole network; only a network administrator can deactivate it.',
				);
				continue;
			}
			deactivate_plugins( $file );
			$out[] = array(
				'plugin' => $p,
				'file'   => $file,
				'status' => is_plugin_active( $file ) ? 'error' : 'deactivated',
			);
		}
		return array( 'results' => $out );
	}

	public static function tool_plugins_update( array $a ) {
		$cap = self::may( 'update_plugins' );
		if ( is_wp_error( $cap ) ) {
			return $cap;
		}
		$ok = self::upgrader_ready();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		// 1.5.1: a fresh check, as the hub's "Check now" does. Without it
		// the 12-hour caches of WordPress and of the Noxpress manifest hide
		// a release made since the last check.
		if ( class_exists( 'Noxpress_Updater' ) && method_exists( 'Noxpress_Updater', 'refresh' ) ) {
			Noxpress_Updater::refresh();
		} else {
			delete_site_transient( 'update_plugins' );
			wp_update_plugins();
		}
		$tr     = get_site_transient( 'update_plugins' );
		$avail  = isset( $tr->response ) && is_array( $tr->response ) ? $tr->response : array();
		$wanted = SBR_Tools::a_list( $a, 'plugins', 100 );
		$files  = array();
		$out    = array();
		if ( in_array( 'all', $wanted, true ) ) {
			$files = array_keys( $avail );
		} else {
			foreach ( $wanted as $p ) {
				$file = self::plugin_file( $p );
				if ( '' === $file ) {
					$out[] = array(
						'plugin' => $p,
						'status' => 'error',
						'error'  => 'Not installed.',
					);
				} elseif ( ! isset( $avail[ $file ] ) ) {
					$out[] = array(
						'plugin' => $p,
						'file'   => $file,
						'status' => 'no update',
					);
				} else {
					$files[] = $file;
				}
			}
		}
		if ( $files ) {
			$before   = get_plugins();
			$skin     = new WP_Ajax_Upgrader_Skin();
			$upgrader = new Plugin_Upgrader( $skin );
			$res      = $upgrader->bulk_upgrade( $files );
			wp_clean_plugins_cache();
			$after = get_plugins();
			foreach ( $files as $file ) {
				$r     = is_array( $res ) ? ( $res[ $file ] ?? null ) : null;
				$err   = is_wp_error( $r ) ? $r->get_error_message() : '';
				$out[] = array(
					'file'   => $file,
					'from'   => $before[ $file ]['Version'] ?? '',
					'to'     => $after[ $file ]['Version'] ?? '',
					'status' => ( $r && ! is_wp_error( $r ) ) ? 'updated' : 'error',
					'error'  => '' !== $err ? $err : ( ( $r && ! is_wp_error( $r ) ) ? '' : implode( ' ', $skin->get_error_messages() ? (array) $skin->get_error_messages() : array( 'The update failed.' ) ) ),
				);
			}
		}
		return array( 'results' => $out );
	}

	public static function tool_themes_update( array $a ) {
		$cap = self::may( 'update_themes' );
		if ( is_wp_error( $cap ) ) {
			return $cap;
		}
		$ok = self::upgrader_ready();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		wp_update_themes();
		$tr     = get_site_transient( 'update_themes' );
		$avail  = isset( $tr->response ) && is_array( $tr->response ) ? $tr->response : array();
		$wanted = SBR_Tools::a_list( $a, 'themes', 50 );
		$slugs  = in_array( 'all', $wanted, true ) ? array_keys( $avail ) : array_values( array_intersect( $wanted, array_keys( $avail ) ) );
		$out    = array();
		foreach ( array_diff( $wanted, $slugs, array( 'all' ) ) as $s ) {
			$out[] = array(
				'theme'  => $s,
				'status' => wp_get_theme( $s )->exists() ? 'no update' : 'error',
			);
		}
		if ( $slugs ) {
			$skin     = new WP_Ajax_Upgrader_Skin();
			$upgrader = new Theme_Upgrader( $skin );
			$res      = $upgrader->bulk_upgrade( $slugs );
			foreach ( $slugs as $s ) {
				$r     = is_array( $res ) ? ( $res[ $s ] ?? null ) : null;
				$out[] = array(
					'theme'   => $s,
					'version' => wp_get_theme( $s )->get( 'Version' ),
					'status'  => ( $r && ! is_wp_error( $r ) ) ? 'updated' : 'error',
				);
			}
		}
		return array( 'results' => $out );
	}

	public static function tool_noxpress_channel_set( array $a ) {
		if ( ! class_exists( 'Noxpress_Updater' ) ) {
			return new WP_Error( 'sbr_tool', 'Noxpress Core is not loaded on this site.' );
		}
		// 1.13.2: the channel is a network-wide setting on multisite.
		$cap = self::may( is_multisite() ? 'manage_network_options' : 'manage_options' );
		if ( is_wp_error( $cap ) ) {
			return $cap;
		}
		$ch = 'beta' === SBR_Tools::a_str( $a, 'channel' ) ? 'beta' : 'stable';
		$old = Noxpress_Updater::channel();
		Noxpress_Updater::set_channel( $ch );
		Noxpress_Updater::refresh();
		return array(
			'channel'  => Noxpress_Updater::channel(),
			'previous' => $old,
		);
	}
}
