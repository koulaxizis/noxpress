<?php
/**
 * Noxpress_Status — one "mode" for every suite plugin and the hub's
 * «Κατάσταση σουίτας» panel (Bible §16, Core 1.7.0).
 *
 *  - mode( $slug ): 'off' | 'test' | 'live', read from each plugin's own
 *    settings option without changing it. A plugin that is not active is
 *    'off'; an active plugin without a switch of its own is 'live'. The
 *    map of where each plugin keeps its switch is specs() below; the
 *    filter noxpress_mode lets a plugin answer for itself.
 *  - panel(): read-only table above the hub's plugin list, only for
 *    manage_options: mode, the latest PHP error from the plugin's folder
 *    (tail of the site's PHP error log) and what its settings still lack.
 *    No outside request, nothing is written.
 *  - noxpress/suite-status: the same, as a read-only ability (WordPress
 *    6.9+), without error message texts.
 *
 * Static; the hub calls it and Noxpress_Core::mode() delegates to it.
 */

defined( 'ABSPATH' ) || exit;

final class Noxpress_Status {

	/** Ability category shared by the suite (same as the plugins' own). */
	const CAT = 'noxpress';

	/** How much of the end of the PHP error log is read, in bytes. */
	const LOG_TAIL = 524288;

	/** Longest error message shown in the panel, in characters. */
	const MSG_MAX = 200;

	/** Per-request caches. */
	private static $modes  = array();
	private static $errors = null;

	public static function init(): void {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/* =====================================================================
	 * Mode
	 * =================================================================== */

	/**
	 * Where each plugin keeps its on/test/live switch (option, field and
	 * default when the option is missing). Types:
	 *  - mode:  a text field 'off' | 'test' | 'live' ('on' counts as live).
	 *  - flags: 'on' = boolean "enabled" field (none = always on), 'test' =
	 *           boolean test field: off when not enabled, test when the test
	 *           field is set, live otherwise.
	 *  - any:   live when any of the boolean fields is set, otherwise off.
	 *  - parts: several mode fields (e.g. one per feature): live when any is
	 *           live, test when any is test, off otherwise.
	 * A slug without an entry has no switch: active = live.
	 * 'mods' names a module list (field => bool) that must not be all off.
	 */
	public static function specs(): array {
		$mode = static function ( string $opt, string $def, array $more = array() ): array {
			return array_merge(
				array(
					'opt'  => $opt,
					'type' => 'mode',
					'key'  => 'mode',
					'def'  => $def,
				),
				$more
			);
		};
		return array(
			'back-in-stock'        => $mode( 'bis_settings', 'test' ),
			'broadcast'            => $mode( 'brc_settings', 'test', array( 'mods' => 'mods' ) ),
			'discount-rules'       => $mode( 'dsr_settings', 'off' ),
			'easy-withdrawal'      => $mode( 'ewd_settings', 'test' ),
			'ebook-delivery'       => $mode( 'ebd_settings', 'off' ),
			'events'               => $mode( 'evt_settings', 'test' ),
			'featured-creators'    => $mode( 'crt_settings', 'test' ),
			'forms'                => $mode( 'frm_settings', 'test' ),
			'gift-cards'           => $mode( 'gfc_settings', 'test' ),
			'hide-catalog'         => $mode( 'hic_settings', 'off' ),
			'invoice-details'      => $mode( 'ivd_settings', 'test' ),
			'live-search'          => $mode( 'lvs_settings', 'off' ),
			'login-guard'          => $mode( 'lgd_settings', 'off' ),
			'magic-login'          => $mode( 'mgl_settings', 'off' ),
			'mail-relay'           => $mode( 'mrl_settings', 'off' ),
			'oros-connect'         => $mode( 'orc_settings', 'test', array( 'mods' => 'mods' ) ),
			'pre-orders'           => $mode( 'por_settings', 'off' ),
			'product-bundles'      => $mode( 'pbn_settings', 'off' ),
			'product-tabs'         => $mode( 'ptb_settings', 'off' ),
			'publishing-quote'     => $mode( 'pbq_settings', 'test' ),
			'redirects'            => $mode( 'rdr_settings', 'test' ),
			'search-signals'       => $mode( 'ssg_settings', 'test' ),
			'site-alerts'          => $mode( 'sal_settings', 'test' ),
			'cookie-choices'       => $mode( 'ckc_settings', 'test' ),
			'store-pickup'         => $mode( 'pkp_settings', 'off' ),
			'trade-accounts'       => $mode( 'tra_settings', 'test' ),
			'variation-picker'     => $mode( 'vpk_settings', 'off' ),
			'wish-shelf'           => $mode( 'wsh_settings', 'off' ),
			'book-preview'         => array( 'opt' => 'bpv_settings', 'type' => 'flags', 'on' => array( 'enabled', false ), 'test' => array( 'test_mode', true ) ),
			'shop-filters'         => array( 'opt' => 'shf_settings', 'type' => 'flags', 'on' => array( 'enabled', false ), 'test' => array( 'test_mode', true ) ),
			'theme-patcher'        => array( 'opt' => 'tp_settings', 'type' => 'flags', 'on' => array( 'enabled', false ), 'test' => array( 'test_mode', true ) ),
			'product-formats'      => array( 'opt' => 'pfm_settings', 'type' => 'flags', 'on' => array( 'enabled', false ), 'test' => array( 'test_mode', true ) ),
			'fast-pages'           => array( 'opt' => 'fpg_settings', 'type' => 'flags', 'on' => array( 'enabled', false ), 'test' => array( 'test', true ) ),
			'lean-images'          => array( 'opt' => 'lim_settings', 'type' => 'flags', 'test' => array( 'test', true ) ),
			'live-operator'        => array( 'opt' => 'lop_settings', 'type' => 'any', 'keys' => array( 'enabled' => false ) ),
			'visitor-language'     => array( 'opt' => 'vlg_settings', 'type' => 'any', 'keys' => array( 'on' => false ) ),
			'maintenance-mode'     => array( 'opt' => 'mmd_settings', 'type' => 'any', 'keys' => array( 'on' => false ) ),
			'greeklish-permalinks' => array( 'opt' => 'glp_settings', 'type' => 'any', 'keys' => array( 'slugs' => true, 'files' => false ) ),
			'site-bridge'          => array( 'opt' => 'sbr_settings', 'type' => 'any', 'keys' => array( 'site' => false, 'hub' => false ) ),
			'checkout-extras'      => array(
				'opt'   => 'cke_settings',
				'type'  => 'parts',
				'parts' => array( 'g_mode' => 'off', 't_mode' => 'off', 'c_mode' => 'off', 'v_mode' => 'off' ),
			),
			'shipping-notes'       => array(
				'opt'   => 'shn_settings',
				'type'  => 'parts',
				'parts' => array( 'fs_mode' => 'off', 'dl_mode' => 'off', 'mx_mode' => 'off', 'sr_mode' => 'off', 'tr_mode' => 'off', 'cx_mode' => 'off', 'ca_mode' => 'off' ),
			),
		);
	}

	/** A plugin's settings option as an array (some keep it as JSON text). */
	private static function option( string $name ): array {
		$raw = get_option( $name, array() );
		if ( is_string( $raw ) && '' !== $raw ) {
			$raw = json_decode( $raw, true );
		}
		return is_array( $raw ) ? $raw : array();
	}

	/** 'off' | 'test' | 'live' from a stored mode value. */
	private static function norm( $value, string $def ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'live' : 'off';
		}
		$value = is_scalar( $value ) ? strtolower( (string) $value ) : '';
		if ( 'on' === $value ) {
			return 'live';
		}
		if ( in_array( $value, array( 'off', 'test', 'live' ), true ) ) {
			return $value;
		}
		return in_array( $def, array( 'off', 'test', 'live' ), true ) ? $def : 'off';
	}

	private static function flag( array $s, array $field ): bool {
		return array_key_exists( $field[0], $s ) ? ! empty( $s[ $field[0] ] ) : (bool) $field[1];
	}

	/** Whether a suite plugin is active on this site (or network-wide). */
	public static function is_active( string $slug ): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$file = Noxpress_Core::plugin_file( $slug );
		return is_plugin_active( $file ) || ( is_multisite() && is_plugin_active_for_network( $file ) );
	}

	/**
	 * Mode of a suite plugin, with the parts it is made of.
	 *
	 * @return array{mode: string, parts: array<string, string>, switch: bool}
	 *               switch = the plugin has a switch of its own.
	 */
	public static function detail( string $slug ): array {
		$slug = sanitize_key( $slug );
		if ( isset( self::$modes[ $slug ] ) ) {
			return self::$modes[ $slug ];
		}
		$specs = self::specs();
		$spec  = $specs[ $slug ] ?? null;
		$parts = array();

		if ( ! self::is_active( $slug ) ) {
			$mode = 'off';
		} elseif ( null === $spec ) {
			$mode = 'live';
		} else {
			$s = self::option( (string) $spec['opt'] );
			switch ( $spec['type'] ) {
				case 'flags':
					if ( isset( $spec['on'] ) && ! self::flag( $s, $spec['on'] ) ) {
						$mode = 'off';
					} else {
						$mode = self::flag( $s, $spec['test'] ) ? 'test' : 'live';
					}
					break;
				case 'any':
					$mode = 'off';
					foreach ( $spec['keys'] as $key => $def ) {
						if ( self::flag( $s, array( $key, $def ) ) ) {
							$mode = 'live';
						}
					}
					break;
				case 'parts':
					foreach ( $spec['parts'] as $key => $def ) {
						$parts[ $key ] = self::norm( $s[ $key ] ?? $def, $def );
					}
					$mode = in_array( 'live', $parts, true ) ? 'live' : ( in_array( 'test', $parts, true ) ? 'test' : 'off' );
					break;
				default:
					$mode = self::norm( $s[ $spec['key'] ] ?? $spec['def'], (string) $spec['def'] );
			}
		}

		/**
		 * Filters a suite plugin's mode (Core 1.7.0).
		 *
		 * @param string $mode  'off' | 'test' | 'live'.
		 * @param string $slug  Plugin slug.
		 * @param array  $parts Part => mode, for plugins with several switches.
		 */
		$filtered = apply_filters( 'noxpress_mode', $mode, $slug, $parts );
		$mode     = in_array( $filtered, array( 'off', 'test', 'live' ), true ) ? $filtered : $mode;

		self::$modes[ $slug ] = array(
			'mode'   => $mode,
			'parts'  => $parts,
			'switch' => null !== $spec,
		);
		return self::$modes[ $slug ];
	}

	/** Forget cached modes (after a settings change in the same request, tests). */
	public static function flush(): void {
		self::$modes  = array();
		self::$errors = null;
	}

	/* =====================================================================
	 * What a plugin's settings still lack
	 * =================================================================== */

	/**
	 * Missing settings per installed and active plugin, as texts for the
	 * administrator. Only cheap local checks; no request leaves the site.
	 *
	 * @return array<string, string[]> slug => texts
	 */
	public static function missing(): array {
		$out   = array();
		$specs = self::specs();
		foreach ( array_keys( Noxpress_Core::installed() ) as $slug ) {
			$list = array();
			if ( self::is_active( $slug ) && 'off' !== self::detail( $slug )['mode'] ) {
				$spec = $specs[ $slug ] ?? array();
				if ( ! empty( $spec['mods'] ) ) {
					$s    = self::option( (string) $spec['opt'] );
					$mods = isset( $s[ $spec['mods'] ] ) && is_array( $s[ $spec['mods'] ] ) ? $s[ $spec['mods'] ] : array();
					if ( ! array_filter( $mods ) ) {
						$list[] = __( 'Κανένα module δεν είναι ενεργό.', 'noxpress' );
					}
				}
				if ( 'mail-relay' === $slug && class_exists( 'MRL_Settings' ) ) {
					try {
						foreach ( (array) MRL_Settings::problems( 'primary', false ) as $text ) {
							$list[] = (string) $text;
						}
					} catch ( \Throwable $e ) {
						unset( $e );
					}
				}
			}
			$out[ $slug ] = $list;
		}

		/**
		 * Filters what the hub's «Κατάσταση σουίτας» lists as missing.
		 * Plugins add short texts for the administrator, never secrets.
		 *
		 * @param array $out slug => list of texts.
		 */
		$filtered = (array) apply_filters( 'noxpress_suite_checks', $out );
		$clean    = array();
		foreach ( $out as $slug => $list ) {
			$list           = isset( $filtered[ $slug ] ) ? (array) $filtered[ $slug ] : $list;
			$texts          = array_map( 'strval', array_filter( $list, 'is_scalar' ) );
			$clean[ $slug ] = array_values(
				array_filter(
					$texts,
					static function ( string $t ): bool {
						return '' !== $t;
					}
				)
			);
		}
		return $clean;
	}

	/* =====================================================================
	 * PHP errors from the plugins' folders
	 * =================================================================== */

	/** The PHP error log WordPress writes to, or '' when there is none we can read. */
	public static function log_path(): string {
		$path = (string) ini_get( 'error_log' );
		if ( '' === $path || 'syslog' === $path ) {
			$path = self::debug_log( defined( 'WP_DEBUG_LOG' ) ? constant( 'WP_DEBUG_LOG' ) : false );
		}
		if ( '' === $path || 'syslog' === $path || ! @is_file( $path ) || ! @is_readable( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir may hide the file.
			return '';
		}
		return $path;
	}

	/**
	 * File of a WP_DEBUG_LOG value: true = wp-content/debug.log, a text = that
	 * path, anything else = none.
	 *
	 * @param mixed $value WP_DEBUG_LOG.
	 */
	public static function debug_log( $value ): string {
		if ( true === $value || ( is_string( $value ) && in_array( strtolower( $value ), array( '1', 'true' ), true ) ) ) {
			return WP_CONTENT_DIR . '/debug.log';
		}
		return is_string( $value ) && ! in_array( strtolower( $value ), array( '', '0', 'false' ), true ) ? $value : '';
	}

	/** The last LOG_TAIL bytes of the log, from the first whole line. */
	private static function tail( string $path ): string {
		$size = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$fh   = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return '';
		}
		$start = max( 0, $size - self::LOG_TAIL );
		if ( $start ) {
			fseek( $fh, $start );
		}
		$data = (string) stream_get_contents( $fh, self::LOG_TAIL );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		if ( $start ) {
			$nl   = strpos( $data, "\n" );
			$data = false === $nl ? '' : (string) substr( $data, $nl + 1 );
		}
		return $data;
	}

	/**
	 * Fatal errors and warnings whose file is in a suite plugin's folder,
	 * from log text. One entry per slug: how many, and the latest.
	 *
	 * @param string   $text  Log lines.
	 * @param string[] $slugs Suite slugs to look for.
	 * @return array<string, array{count: int, last: array{type: string, file: string, line: int, time: int, message: string}}>
	 */
	public static function parse_log( string $text, array $slugs ): array {
		$out   = array();
		$known = array_flip( $slugs );
		$root  = defined( 'ABSPATH' ) ? rtrim( str_replace( '\\', '/', ABSPATH ), '/' ) : '';
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			if ( ! preg_match( '/^\[([^\]]{6,40})\]\s+PHP (Fatal error|Parse error|Recoverable fatal error|Warning):\s+(.+)$/', $line, $m ) ) {
				continue;
			}
			$line_text = str_replace( '\\', '/', $m[3] );
			if ( ! preg_match( '#/plugins/([a-z0-9-]+)/([^\s:]+\.php)(?: on line |:)(\d+)#', $line_text, $f ) || ! isset( $known[ $f[1] ] ) ) {
				continue;
			}
			$msg = (string) preg_replace( '#\s+in\s+\S+\.php(?: on line |:)\d+.*$#', '', $line_text );
			if ( '' !== $root ) {
				$msg = str_replace( $root, '', $msg );
			}
			$msg  = trim( wp_strip_all_tags( $msg ) );
			$msg  = function_exists( 'mb_substr' ) ? mb_substr( $msg, 0, self::MSG_MAX ) : substr( $msg, 0, self::MSG_MAX );
			$time = strtotime( $m[1] );

			$slug                  = $f[1];
			$count                 = isset( $out[ $slug ] ) ? $out[ $slug ]['count'] + 1 : 1;
			$out[ $slug ]          = array(
				'count' => $count,
				'last'  => array(
					'type'    => 'Warning' === $m[2] ? 'warning' : 'fatal',
					'file'    => $f[2],
					'line'    => (int) $f[3],
					'time'    => false === $time ? 0 : (int) $time,
					'message' => $msg,
				),
			);
		}
		return $out;
	}

	/** Errors of the installed suite plugins from the site's PHP error log. */
	public static function errors(): array {
		if ( null !== self::$errors ) {
			return self::$errors;
		}
		$path         = self::log_path();
		self::$errors = '' === $path ? array() : self::parse_log( self::tail( $path ), array_keys( Noxpress_Core::installed() ) );
		return self::$errors;
	}

	/* =====================================================================
	 * Rows, panel and ability
	 * =================================================================== */

	/** One row per installed suite plugin, catalog order. */
	public static function rows(): array {
		$suite   = Noxpress_Core::suite();
		$missing = self::missing();
		$errors  = self::errors();
		$rows    = array();
		foreach ( Noxpress_Core::installed() as $slug => $data ) {
			$detail = self::detail( $slug );
			$rows[] = array(
				'slug'    => $slug,
				'name'    => (string) ( $suite[ $slug ]['name'] ?? $data['Name'] ?? $slug ),
				'version' => (string) ( $data['Version'] ?? '' ),
				'active'  => self::is_active( $slug ),
				'mode'    => $detail['mode'],
				'parts'   => $detail['parts'],
				'switch'  => $detail['switch'],
				'error'   => $errors[ $slug ] ?? null,
				'missing' => $missing[ $slug ] ?? array(),
			);
		}
		return $rows;
	}

	private static function mode_label( string $mode ): string {
		if ( 'live' === $mode ) {
			return __( 'Σε λειτουργία', 'noxpress' );
		}
		if ( 'test' === $mode ) {
			return __( 'Δοκιμή', 'noxpress' );
		}
		return __( 'Κλειστό', 'noxpress' );
	}

	/** The hub panel. Prints nothing for users without manage_options. */
	public static function panel(): void {
		if ( ! current_user_can( 'manage_options' ) || is_network_admin() ) {
			return;
		}
		$rows = self::rows();
		if ( ! $rows ) {
			return;
		}
		$count = array(
			'live' => 0,
			'test' => 0,
			'off'  => 0,
		);
		$errs  = 0;
		$miss  = 0;
		foreach ( $rows as $r ) {
			if ( $r['active'] ) {
				++$count[ $r['mode'] ];
			}
			$errs += $r['error'] ? 1 : 0;
			$miss += $r['missing'] ? 1 : 0;
		}
		$inactive = count( $rows ) - $count['live'] - $count['test'] - $count['off'];
		$has_log  = '' !== self::log_path();
		?>
		<h2 class="nx-h2" id="nx-status"><?php esc_html_e( 'Κατάσταση σουίτας', 'noxpress' ); ?></h2>
		<div class="nx-zone nx-status">
			<p class="nx-status-sum">
				<span class="nx-badge nx-badge--ok"><?php echo esc_html( sprintf( /* translators: %d: number of plugins */ __( 'Σε λειτουργία: %d', 'noxpress' ), $count['live'] ) ); ?></span>
				<span class="nx-badge nx-badge--warn"><?php echo esc_html( sprintf( /* translators: %d: number of plugins */ __( 'Σε δοκιμή: %d', 'noxpress' ), $count['test'] ) ); ?></span>
				<span class="nx-badge nx-badge--muted"><?php echo esc_html( sprintf( /* translators: %d: number of plugins */ __( 'Κλειστά: %d', 'noxpress' ), $count['off'] ) ); ?></span>
				<?php if ( $inactive ) : ?>
					<span class="nx-badge nx-badge--muted"><?php echo esc_html( sprintf( /* translators: %d: number of plugins */ __( 'Ανενεργά: %d', 'noxpress' ), $inactive ) ); ?></span>
				<?php endif; ?>
				<?php if ( $errs ) : ?>
					<span class="nx-badge nx-badge--danger"><?php echo esc_html( sprintf( /* translators: %d: number of plugins */ __( 'Με σφάλμα PHP: %d', 'noxpress' ), $errs ) ); ?></span>
				<?php endif; ?>
				<?php if ( $miss ) : ?>
					<span class="nx-badge nx-badge--warn"><?php echo esc_html( sprintf( /* translators: %d: number of plugins */ __( 'Θέλουν ρύθμιση: %d', 'noxpress' ), $miss ) ); ?></span>
				<?php endif; ?>
			</p>
			<?php if ( $errs || $miss ) : ?>
				<ul class="nx-status-list nx-status-alerts">
					<?php foreach ( $rows as $r ) : ?>
						<?php if ( $r['error'] ) : ?>
							<li><strong><?php echo esc_html( $r['name'] ); ?></strong>: <?php echo esc_html( sprintf( /* translators: 1: file and line, 2: message */ __( 'σφάλμα PHP στο %1$s (%2$s)', 'noxpress' ), $r['error']['last']['file'] . ':' . $r['error']['last']['line'], $r['error']['last']['message'] ) ); ?></li>
						<?php endif; ?>
						<?php foreach ( $r['missing'] as $text ) : ?>
							<li><strong><?php echo esc_html( $r['name'] ); ?></strong>: <?php echo esc_html( $text ); ?></li>
						<?php endforeach; ?>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<details class="nx-status-more">
				<summary><?php esc_html_e( 'Λεπτομέρειες ανά plugin', 'noxpress' ); ?></summary>
				<table class="widefat nx-table nx-status-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Plugin', 'noxpress' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Λειτουργία', 'noxpress' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Τελευταίο σφάλμα PHP', 'noxpress' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Τι λείπει', 'noxpress' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $r ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( $r['name'] ); ?> <code><?php echo esc_html( $r['version'] ); ?></code></th>
								<td>
									<?php if ( ! $r['active'] ) : ?>
										<span class="nx-badge nx-badge--muted"><?php esc_html_e( 'Ανενεργό', 'noxpress' ); ?></span>
									<?php else : ?>
										<span class="nx-badge nx-mode--<?php echo esc_attr( $r['mode'] ); ?>"><?php echo esc_html( self::mode_label( $r['mode'] ) ); ?></span>
										<?php if ( ! $r['switch'] ) : ?>
											<span class="nx-muted nx-small-inline"><?php esc_html_e( 'χωρίς διακόπτη', 'noxpress' ); ?></span>
										<?php endif; ?>
										<?php if ( array_diff( $r['parts'], array( 'off' ) ) ) : ?>
											<span class="nx-status-parts nx-muted">
												<?php
												$bits = array();
												foreach ( array_diff( $r['parts'], array( 'off' ) ) as $part => $m ) {
													$bits[] = preg_replace( '/_mode$/', '', $part ) . ': ' . self::mode_label( $m );
												}
												echo esc_html( implode( ' · ', $bits ) );
												?>
											</span>
										<?php endif; ?>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $r['error'] ) : ?>
										<?php $e = $r['error']['last']; ?>
										<span class="nx-status-err">
											<strong><?php echo esc_html( 'fatal' === $e['type'] ? __( 'Fatal', 'noxpress' ) : __( 'Warning', 'noxpress' ) ); ?></strong>
											<code><?php echo esc_html( $e['file'] . ':' . $e['line'] ); ?></code>
											<?php if ( $e['time'] ) : ?>
												<span class="nx-muted"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $e['time'] ) ); ?></span>
											<?php endif; ?>
										</span>
										<span class="nx-status-msg"><?php echo esc_html( $e['message'] ); ?></span>
										<?php if ( $r['error']['count'] > 1 ) : ?>
											<span class="nx-muted nx-small-inline"><?php echo esc_html( sprintf( /* translators: %d: number of log lines */ __( '%d γραμμές στο πρόσφατο log', 'noxpress' ), $r['error']['count'] ) ); ?></span>
										<?php endif; ?>
									<?php else : ?>
										<span class="nx-muted">—</span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $r['missing'] ) : ?>
										<ul class="nx-status-list">
											<?php foreach ( $r['missing'] as $text ) : ?>
												<li><?php echo esc_html( $text ); ?></li>
											<?php endforeach; ?>
										</ul>
									<?php else : ?>
										<span class="nx-muted">—</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="nx-muted nx-small">
					<?php
					if ( $has_log ) {
						esc_html_e( 'Τα σφάλματα έρχονται από το τέλος του PHP error log του site (fatal και warnings από τον φάκελο κάθε plugin). Μόνο ανάγνωση: τίποτα δεν αλλάζει και τίποτα δεν φεύγει από το site.', 'noxpress' );
					} else {
						esc_html_e( 'Δεν βρέθηκε PHP error log που μπορεί να διαβαστεί (π.χ. WP_DEBUG_LOG κλειστό), άρα η στήλη των σφαλμάτων μένει κενή. Μόνο ανάγνωση: τίποτα δεν αλλάζει και τίποτα δεν φεύγει από το site.', 'noxpress' );
					}
					?>
				</p>
			</details>
		</div>
		<?php
	}

	/** The shared "noxpress" ability category, once for the whole suite. */
	public static function category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CAT ) ) {
			return;
		}
		wp_register_ability_category(
			self::CAT,
			array(
				'label'       => 'Noxpress',
				'description' => 'Operations of the Noxpress plugins.',
			)
		);
	}

	public static function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'noxpress/suite-status' ) ) {
			return;
		}
		wp_register_ability(
			'noxpress/suite-status',
			array(
				'label'               => 'Noxpress: suite status',
				'description'         => 'Every installed Noxpress plugin: version, active, mode (off / test / live, with parts for plugins with several switches), whether it has a switch of its own, count and place (type, file, line, time) of its recent PHP errors from the site error log, and what its settings still lack. No error message text, secret or personal data. Changes nothing.',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'execute_callback'    => array( __CLASS__, 'ability' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'manage_options' );
				},
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => false,
				),
			)
		);
	}

	/** Ability output: rows without error message texts. */
	public static function ability( $in = null ): array {
		unset( $in );
		$out = array();
		foreach ( self::rows() as $r ) {
			$err = null;
			if ( $r['error'] ) {
				$e   = $r['error']['last'];
				$err = array(
					'count' => (int) $r['error']['count'],
					'type'  => $e['type'],
					'file'  => $e['file'],
					'line'  => $e['line'],
					'time'  => $e['time'] ? gmdate( 'c', $e['time'] ) : '',
				);
			}
			$out[] = array(
				'slug'    => $r['slug'],
				'version' => $r['version'],
				'active'  => $r['active'],
				'mode'    => $r['mode'],
				'parts'   => $r['parts'] ? $r['parts'] : new \stdClass(),
				'switch'  => $r['switch'],
				'errors'  => $err,
				'missing' => $r['missing'],
			);
		}
		return array(
			'core'    => defined( 'NOXPRESS_CORE' ) ? NOXPRESS_CORE : '',
			'log'     => '' !== self::log_path(),
			'plugins' => $out,
		);
	}
}
