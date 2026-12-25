<?php
/**
 * CKC_List — the list of services and cookies (option ckc_list, autoload
 * off). One source of truth for the banner, the settings dialog, the
 * [ckc_cookie_list] table, the blocking and the revocation.
 *
 * Stored: services[], cookies[], info[] (first-party tools without device
 * access, Π6β), site, source, imported (time), sig (what needs consent).
 * Import formats: JSON "cookie-choices/1" (services + cookies), CSV (cookies
 * only, same column names), CookieYes (read only: legacy 1.x/2.x posts of
 * type cookielawinfo, or 3.x table {prefix}cky_cookies).
 *
 * Added at read time, never stored:
 *  - ckc_consent, the plugin's own cookie (necessary);
 *  - the suite's cookies from the filter noxpress_cookie_info (Bible §24):
 *    list of rows with the cookie fields below;
 *  - cookies registered with the WP Consent API (wp_get_cookie_info()).
 *
 * An import that changes what needs consent (a new non-necessary cookie or
 * service) raises the policy version, so visitors are asked again.
 */

defined( 'ABSPATH' ) || exit;

final class CKC_List {

	const OPTION = 'ckc_list';
	const FORMAT = 'cookie-choices/1';

	const CATEGORIES = array( 'necessary', 'preferences', 'statistics', 'marketing' );
	const STORAGES   = array( 'cookie', 'localStorage', 'sessionStorage' );

	/** Most entries kept. */
	const MAX_SERVICES = 100;
	const MAX_COOKIES  = 500;

	/** Longest import file (bytes). */
	const MAX_BYTES = 1048576;

	private static $cache = null;
	private static $merged = null;

	/* =====================================================================
	 * Read
	 * =================================================================== */

	public static function get(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$raw = get_option( self::OPTION, null );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		$list        = self::clean( $raw );
		self::$cache = $list['list'];
		return self::$cache;
	}

	public static function flush(): void {
		self::$cache  = null;
		self::$merged = null;
	}

	/** Services that are blocked until consent. */
	public static function services(): array {
		return self::get()['services'];
	}

	/** Services by id. */
	public static function service_map(): array {
		$out = array();
		foreach ( self::services() as $s ) {
			$out[ $s['id'] ] = $s;
		}
		return $out;
	}

	/**
	 * Every cookie shown to visitors: the stored ones (without the cookies of
	 * a replaced banner), ckc_consent, the suite's and the WP Consent API's.
	 */
	public static function cookies(): array {
		if ( null !== self::$merged ) {
			return self::$merged;
		}
		$out   = array();
		$names = array();
		$add   = static function ( array $c ) use ( &$out, &$names ) {
			$key = $c['storage'] . '|' . $c['name'];
			if ( isset( $names[ $key ] ) || count( $out ) >= self::MAX_COOKIES + 100 ) {
				return;
			}
			$names[ $key ] = true;
			$out[]         = $c;
		};

		$add( self::own_cookie() );
		foreach ( self::get()['cookies'] as $c ) {
			if ( empty( $c['replaced'] ) ) {
				$add( $c );
			}
		}
		foreach ( self::suite_cookies() as $c ) {
			$add( $c );
		}
		foreach ( self::consent_api_cookies() as $c ) {
			$add( $c );
		}
		self::$merged = $out;
		return $out;
	}

	/** First-party tools without device access (shown as information only). */
	public static function info(): array {
		return self::get()['info'];
	}

	/** The plugin's own cookie. */
	public static function own_cookie(): array {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return self::row(
			array(
				'name'                => 'ckc_consent',
				'match'               => 'exact',
				'storage'             => 'cookie',
				'provider'            => is_string( $host ) ? $host : '',
				'category'            => 'necessary',
				'duration_el'         => '6 μήνες',
				'duration_en'         => '6 months',
				'purpose_el'          => 'Κρατά την επιλογή σου για τα cookies (κατηγορίες, ημερομηνία, έκδοση πολιτικής και έναν τυχαίο κωδικό), ώστε να μη σε ρωτάμε σε κάθε σελίδα.',
				'purpose_en'          => 'Keeps your cookie choice (categories, date, policy version and a random code), so we do not ask you on every page.',
				'recipients_el'       => 'Κανένας',
				'recipients_en'       => 'Nobody',
				'source'              => 'documented',
				'necessary_reason_el' => 'Αποθήκευση της επιλογής συγκατάθεσης.',
			)
		);
	}

	/**
	 * The suite's cookies (filter noxpress_cookie_info, Bible §24). Each
	 * plugin that writes a cookie or a storage key adds a row.
	 */
	public static function suite_cookies(): array {
		$out = array();
		try {
			$rows = apply_filters( 'noxpress_cookie_info', array() );
			if ( ! is_array( $rows ) ) {
				return array();
			}
			foreach ( $rows as $r ) {
				if ( is_array( $r ) ) {
					$c = self::row( $r );
					if ( '' !== $c['name'] ) {
						$out[] = $c;
					}
				}
			}
		} catch ( \Throwable $e ) {
			return $out;
		}
		return $out;
	}

	/** Cookies other plugins registered with the WP Consent API. */
	public static function consent_api_cookies(): array {
		if ( ! function_exists( 'wp_get_cookie_info' ) ) {
			return array();
		}
		$out = array();
		try {
			$all = wp_get_cookie_info();
			if ( ! is_array( $all ) ) {
				return array();
			}
			$map = array(
				'functional'           => 'necessary',
				'preferences'          => 'preferences',
				'statistics-anonymous' => 'statistics',
				'statistics'           => 'statistics',
				'marketing'            => 'marketing',
			);
			foreach ( $all as $name => $i ) {
				if ( ! is_array( $i ) || ! empty( $i['administratorCookie'] ) ) {
					continue;
				}
				$cat   = isset( $i['category'], $map[ $i['category'] ] ) ? $map[ $i['category'] ] : 'marketing';
				$type  = isset( $i['type'] ) ? strtoupper( (string) $i['type'] ) : 'HTTP';
				$fn    = isset( $i['function'] ) ? (string) $i['function'] : '';
				$host  = isset( $i['domain'] ) ? wp_parse_url( (string) $i['domain'], PHP_URL_HOST ) : '';
				$out[] = self::row(
					array(
						'name'        => (string) $name,
						'storage'     => 'LOCALSTORAGE' === $type ? 'localStorage' : 'cookie',
						'provider'    => is_string( $host ) ? $host : '',
						'category'    => $cat,
						'duration_el' => isset( $i['expires'] ) ? (string) $i['expires'] : '',
						'duration_en' => isset( $i['expires'] ) ? (string) $i['expires'] : '',
						'purpose_el'  => $fn,
						'purpose_en'  => $fn,
						'service'     => '',
						'plugin'      => isset( $i['plugin_or_service'] ) ? (string) $i['plugin_or_service'] : '',
						'source'      => 'documented',
					)
				);
			}
		} catch ( \Throwable $e ) {
			return $out;
		}
		return $out;
	}

	/** Cookies of one category, for the dialog and the table. */
	public static function by_category(): array {
		$out = array_fill_keys( self::CATEGORIES, array() );
		foreach ( self::cookies() as $c ) {
			$out[ $c['category'] ][] = $c;
		}
		return $out;
	}

	/* =====================================================================
	 * Validation
	 * =================================================================== */

	private static function str( array $a, string $k, int $max = 300 ): string {
		if ( ! isset( $a[ $k ] ) || ! is_scalar( $a[ $k ] ) ) {
			return '';
		}
		$v = sanitize_text_field( (string) $a[ $k ] );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
	}

	private static function url( array $a, string $k ): string {
		$v = self::str( $a, $k, 500 );
		$v = esc_url_raw( $v, array( 'http', 'https' ) );
		return is_string( $v ) ? $v : '';
	}

	/** One cookie row, every field present. */
	public static function row( array $r ): array {
		$cat     = self::str( $r, 'category', 20 );
		$storage = self::str( $r, 'storage', 20 );
		$name    = isset( $r['name'] ) && is_scalar( $r['name'] ) ? preg_replace( '/[^A-Za-z0-9_\-\.\*:\[\]@$]/', '', (string) $r['name'] ) : '';
		return array(
			'name'                => substr( (string) $name, 0, 120 ),
			'match'               => 'prefix' === self::str( $r, 'match', 10 ) ? 'prefix' : 'exact',
			'storage'             => in_array( $storage, self::STORAGES, true ) ? $storage : 'cookie',
			'service'             => sanitize_key( self::str( $r, 'service', 40 ) ),
			'provider'            => self::str( $r, 'provider', 120 ),
			'category'            => in_array( $cat, self::CATEGORIES, true ) ? $cat : 'marketing',
			'duration_el'         => self::str( $r, 'duration_el', 60 ),
			'duration_en'         => self::str( $r, 'duration_en', 60 ),
			'purpose_el'          => self::str( $r, 'purpose_el', 500 ),
			'purpose_en'          => self::str( $r, 'purpose_en', 500 ),
			'recipients_el'       => self::str( $r, 'recipients_el', 200 ),
			'recipients_en'       => self::str( $r, 'recipients_en', 200 ),
			'source'              => 'measured' === self::str( $r, 'source', 20 ) ? 'measured' : 'documented',
			'necessary_reason_el' => self::str( $r, 'necessary_reason_el', 300 ),
			'replaced'            => ! empty( $r['replaced_by_cookie_choices'] ) || ! empty( $r['replaced'] ),
			'plugin'              => self::str( $r, 'plugin', 120 ),
		);
	}

	/** One service, or null when it has no id. */
	public static function service( array $s ): ?array {
		$id = sanitize_key( self::str( $s, 'id', 40 ) );
		if ( '' === $id ) {
			return null;
		}
		$cat   = self::str( $s, 'category', 20 );
		// Import files nest the blocking under "block"; the stored list keeps it flat.
		$block = isset( $s['block'] ) && is_array( $s['block'] ) ? $s['block'] : array(
			'script_handles' => $s['handles'] ?? array(),
			'url_patterns'   => $s['patterns'] ?? array(),
			'iframes'        => $s['iframes'] ?? false,
		);
		$list  = static function ( $v, int $max_len ): array {
			$out = array();
			foreach ( is_array( $v ) ? $v : array() as $x ) {
				if ( ! is_scalar( $x ) ) {
					continue;
				}
				$x = trim( (string) $x );
				// Patterns and handles: no spaces, quotes or angle brackets.
				$x = preg_replace( '/[\s"\'<>`]/', '', $x );
				if ( '' !== $x && strlen( $x ) >= 3 && strlen( $x ) <= $max_len && count( $out ) < 30 ) {
					$out[] = $x;
				}
			}
			return array_values( array_unique( $out ) );
		};
		$handles = array();
		foreach ( $list( $block['script_handles'] ?? array(), 100 ) as $h ) {
			$h = (string) preg_replace( '/[^A-Za-z0-9_\-\.]/', '', $h );
			if ( '' !== $h ) {
				$handles[] = $h;
			}
		}
		return array(
			'id'            => $id,
			'name'          => self::str( $s, 'name', 120 ),
			'category'      => in_array( $cat, array( 'preferences', 'statistics', 'marketing' ), true ) ? $cat : 'marketing',
			'privacy_url'   => self::url( $s, 'privacy_url' ),
			'third_country' => self::str( $s, 'third_country', 200 ),
			'handles'       => $handles,
			'patterns'      => $list( $block['url_patterns'] ?? array(), 200 ),
			'iframes'       => ! empty( $block['iframes'] ),
			'note_el'       => self::str( $s, 'note_el', 300 ),
			'note_en'       => self::str( $s, 'note_en', 300 ),
		);
	}

	/**
	 * Validates a whole list (stored or imported). Returns
	 * array( 'list' => array, 'errors' => string[] ).
	 */
	public static function clean( array $in ): array {
		$errors = array();
		$out    = array(
			'services' => array(),
			'cookies'  => array(),
			'info'     => array(),
			'site'     => self::str( $in, 'site', 120 ),
			'source'   => self::str( $in, 'source', 40 ),
			'imported' => isset( $in['imported'] ) && is_numeric( $in['imported'] ) ? (int) $in['imported'] : 0,
			'sig'      => self::str( $in, 'sig', 64 ),
		);
		$ids    = array();
		foreach ( isset( $in['services'] ) && is_array( $in['services'] ) ? $in['services'] : array() as $i => $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$c = self::service( $s );
			if ( null === $c ) {
				/* translators: %d: row number */
				$errors[] = sprintf( __( 'Υπηρεσία %d: λείπει το id.', 'cookie-choices' ), (int) $i + 1 );
				continue;
			}
			if ( ! empty( $s['info_only'] ) ) {
				$out['info'][] = array(
					'id'      => $c['id'],
					'name'    => $c['name'],
					'note_el' => $c['note_el'],
					'note_en' => $c['note_en'],
				);
				continue;
			}
			if ( isset( $ids[ $c['id'] ] ) || count( $out['services'] ) >= self::MAX_SERVICES ) {
				continue;
			}
			$ids[ $c['id'] ]   = true;
			$out['services'][] = $c;
		}
		foreach ( isset( $in['info'] ) && is_array( $in['info'] ) ? $in['info'] : array() as $s ) {
			if ( is_array( $s ) && '' !== self::str( $s, 'id', 40 ) && count( $out['info'] ) < 30 ) {
				$out['info'][] = array(
					'id'      => sanitize_key( self::str( $s, 'id', 40 ) ),
					'name'    => self::str( $s, 'name', 120 ),
					'note_el' => self::str( $s, 'note_el', 300 ),
					'note_en' => self::str( $s, 'note_en', 300 ),
				);
			}
		}
		$seen = array();
		foreach ( isset( $in['cookies'] ) && is_array( $in['cookies'] ) ? $in['cookies'] : array() as $i => $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$c = self::row( $r );
			if ( '' === $c['name'] ) {
				/* translators: %d: row number */
				$errors[] = sprintf( __( 'Cookie %d: λείπει το όνομα.', 'cookie-choices' ), (int) $i + 1 );
				continue;
			}
			if ( '' !== $c['service'] && ! isset( $ids[ $c['service'] ] ) ) {
				$c['service'] = '';
			}
			$key = $c['storage'] . '|' . $c['name'];
			if ( isset( $seen[ $key ] ) || 'ckc_consent' === $c['name'] || count( $out['cookies'] ) >= self::MAX_COOKIES ) {
				continue;
			}
			$seen[ $key ]     = true;
			$out['cookies'][] = $c;
		}
		return array(
			'list'   => $out,
			'errors' => $errors,
		);
	}

	/** What needs consent, as a short hash (a change asks visitors again). */
	public static function signature( array $list ): string {
		$parts = array();
		foreach ( $list['services'] as $s ) {
			$parts[] = 's:' . $s['id'] . ':' . $s['category'];
		}
		foreach ( $list['cookies'] as $c ) {
			if ( 'necessary' !== $c['category'] && empty( $c['replaced'] ) ) {
				$parts[] = 'c:' . $c['storage'] . ':' . $c['name'] . ':' . $c['category'];
			}
		}
		sort( $parts );
		return substr( hash( 'sha256', implode( "\n", $parts ) ), 0, 16 );
	}

	/**
	 * Stores a list. Returns true when the policy version was raised
	 * (something new needs consent).
	 */
	public static function save( array $list, string $source ): bool {
		$clean            = self::clean( $list )['list'];
		$old              = self::get();
		$clean['source']  = sanitize_key( $source );
		$clean['imported'] = time();
		$clean['sig']     = self::signature( $clean );
		update_option( self::OPTION, $clean, false );
		self::flush();
		$raised = '' !== $old['sig'] && $old['sig'] !== $clean['sig'];
		if ( '' === $old['sig'] && ( $old['services'] || $old['cookies'] ) ) {
			$raised = self::signature( $old ) !== $clean['sig'];
		}
		if ( $raised ) {
			CKC_Settings::bump_policy();
		}
		return $raised;
	}

	/** Removes every stored service and cookie. */
	public static function clear(): void {
		delete_option( self::OPTION );
		self::flush();
	}

	/* =====================================================================
	 * Import
	 * =================================================================== */

	/**
	 * Parses an uploaded file. Returns array( 'list' => ?array, 'errors' =>
	 * string[] ). JSON needs "format": "cookie-choices/1"; CSV is cookies
	 * only and keeps the stored services.
	 */
	public static function parse( string $body, string $filename ): array {
		if ( strlen( $body ) > self::MAX_BYTES ) {
			return array(
				'list'   => null,
				'errors' => array( __( 'Το αρχείο είναι μεγαλύτερο από 1 MB.', 'cookie-choices' ) ),
			);
		}
		$body = preg_replace( '/^\xEF\xBB\xBF/', '', $body );
		$ext  = strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );
		$trim = ltrim( (string) $body );
		if ( 'json' === $ext || ( '' !== $trim && '{' === $trim[0] ) ) {
			$data = json_decode( (string) $body, true );
			if ( ! is_array( $data ) ) {
				return array(
					'list'   => null,
					'errors' => array( __( 'Το αρχείο δεν είναι έγκυρο JSON.', 'cookie-choices' ) ),
				);
			}
			if ( ! isset( $data['format'] ) || self::FORMAT !== $data['format'] ) {
				return array(
					'list'   => null,
					'errors' => array( __( 'Λείπει το "format": "cookie-choices/1".', 'cookie-choices' ) ),
				);
			}
			return self::clean( $data );
		}
		return self::parse_csv( (string) $body );
	}

	/** CSV: header row with the cookie field names, one row per cookie. */
	private static function parse_csv( string $body ): array {
		$fh = fopen( 'php://temp', 'r+' );
		if ( false === $fh ) {
			return array(
				'list'   => null,
				'errors' => array( __( 'Το αρχείο δεν διαβάστηκε.', 'cookie-choices' ) ),
			);
		}
		fwrite( $fh, $body );
		rewind( $fh );
		$first = (string) fgets( $fh );
		$sep   = substr_count( $first, ';' ) > substr_count( $first, ',' ) ? ';' : ',';
		rewind( $fh );
		$head = fgetcsv( $fh, 0, $sep, '"', '\\' );
		if ( ! is_array( $head ) || ! in_array( 'name', array_map( 'trim', $head ), true ) ) {
			fclose( $fh );
			return array(
				'list'   => null,
				'errors' => array( __( 'Η πρώτη γραμμή του CSV πρέπει να έχει τα ονόματα των πεδίων (name, match, storage, category …).', 'cookie-choices' ) ),
			);
		}
		$head = array_map( 'trim', $head );
		$rows = array();
		$n    = 0;
		while ( ( $line = fgetcsv( $fh, 0, $sep, '"', '\\' ) ) !== false && $n < self::MAX_COOKIES ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$n;
			if ( ! is_array( $line ) || array( null ) === $line ) {
				continue;
			}
			$row = array();
			foreach ( $head as $i => $k ) {
				$row[ $k ] = isset( $line[ $i ] ) ? (string) $line[ $i ] : '';
			}
			$rows[] = $row;
		}
		fclose( $fh );
		$keep            = self::get();
		$data            = $keep;
		$data['cookies'] = $rows;
		return self::clean( $data );
	}

	/**
	 * Reads the cookie list of CookieYes (read only). Returns the same shape
	 * as parse(), with the stored services kept.
	 */
	public static function from_cookieyes(): array {
		global $wpdb;
		$map  = array(
			'necessary'     => 'necessary',
			'functional'    => 'preferences',
			'preferences'   => 'preferences',
			'analytics'     => 'statistics',
			'performance'   => 'statistics',
			'advertisement' => 'marketing',
			'others'        => 'marketing',
			'other'         => 'marketing',
		);
		$rows = array();
		try {
			// CookieYes 3.x: own tables.
			$table = $wpdb->prefix . 'cky_cookies';
			$cats  = $wpdb->prefix . 'cky_cookie_categories';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only, table names from $wpdb->prefix.
			if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				$slugs = array();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only.
				if ( $cats === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $cats ) ) ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only.
					foreach ( (array) $wpdb->get_results( "SELECT * FROM `{$cats}` LIMIT 50", ARRAY_A ) as $c ) {
						$id = isset( $c['category_id'] ) ? (int) $c['category_id'] : ( isset( $c['id'] ) ? (int) $c['id'] : 0 );
						if ( $id && isset( $c['slug'] ) ) {
							$slugs[ $id ] = strtolower( (string) $c['slug'] );
						}
					}
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only.
				foreach ( (array) $wpdb->get_results( "SELECT * FROM `{$table}` LIMIT 500", ARRAY_A ) as $c ) {
					$slug   = isset( $c['category'] ) && isset( $slugs[ (int) $c['category'] ] ) ? $slugs[ (int) $c['category'] ] : '';
					$rows[] = array(
						'name'        => (string) ( $c['name'] ?? '' ),
						'provider'    => (string) ( $c['domain'] ?? '' ),
						'category'    => $map[ $slug ] ?? 'marketing',
						'duration_el' => self::lang_field( $c['duration'] ?? '', 'el' ),
						'duration_en' => self::lang_field( $c['duration'] ?? '', 'en' ),
						'purpose_el'  => self::lang_field( $c['description'] ?? '', 'el' ),
						'purpose_en'  => self::lang_field( $c['description'] ?? '', 'en' ),
						'source'      => 'documented',
						'replaced'    => 0 === strpos( (string) ( $c['name'] ?? '' ), 'cookieyes' ),
					);
				}
			}
			// Legacy CookieYes / GDPR Cookie Consent 1.x–2.x: posts of type cookielawinfo.
			$posts = get_posts(
				array(
					'post_type'        => 'cookielawinfo',
					'post_status'      => 'publish',
					'numberposts'      => 500,
					'suppress_filters' => true,
				)
			);
			foreach ( $posts as $p ) {
				$terms  = wp_get_post_terms( $p->ID, 'cookielawinfo-category', array( 'fields' => 'slugs' ) );
				$slug   = is_array( $terms ) && $terms ? strtolower( (string) $terms[0] ) : (string) get_post_meta( $p->ID, '_cli_cookie_sensitivity', true );
				$name   = (string) get_post_meta( $p->ID, '_cli_cookie_slugid', true );
				$name   = '' !== $name ? $name : $p->post_title;
				$dur    = (string) get_post_meta( $p->ID, '_cli_cookie_duration', true );
				$text   = wp_strip_all_tags( (string) $p->post_content );
				$rows[] = array(
					'name'        => $name,
					'category'    => $map[ $slug ] ?? 'marketing',
					'duration_el' => $dur,
					'duration_en' => $dur,
					'purpose_el'  => $text,
					'purpose_en'  => $text,
					'source'      => 'documented',
					'replaced'    => in_array( $name, array( 'viewed_cookie_policy', 'CookieLawInfoConsent', 'cli_user_preference', 'wt_cli_cookie_consent' ), true ) || 0 === strpos( $name, 'cookielawinfo-checkbox-' ),
				);
			}
		} catch ( \Throwable $e ) {
			return array(
				'list'   => null,
				'errors' => array( __( 'Η λίστα του CookieYes δεν διαβάστηκε.', 'cookie-choices' ) ),
			);
		}
		if ( ! $rows ) {
			return array(
				'list'   => null,
				'errors' => array( __( 'Δεν βρέθηκε λίστα cookies του CookieYes σε αυτό το site.', 'cookie-choices' ) ),
			);
		}
		$data = self::get();
		// Keep the stored cookies and add those of CookieYes that are new.
		$names = array();
		foreach ( $data['cookies'] as $c ) {
			$names[ $c['name'] ] = true;
		}
		foreach ( $rows as $r ) {
			if ( ! isset( $names[ (string) $r['name'] ] ) ) {
				$data['cookies'][] = $r;
			}
		}
		return self::clean( $data );
	}

	/** A CookieYes 3.x text field: JSON {"en": …, "el": …} or plain. */
	private static function lang_field( $raw, string $lang ): string {
		$raw = is_string( $raw ) ? $raw : '';
		$j   = json_decode( $raw, true );
		if ( is_array( $j ) ) {
			$v = $j[ $lang ] ?? ( $j['en'] ?? reset( $j ) );
			return is_string( $v ) ? wp_strip_all_tags( $v ) : '';
		}
		return wp_strip_all_tags( $raw );
	}

	/** The stored list as an import file (JSON "cookie-choices/1"). */
	public static function export(): array {
		$l   = self::get();
		$out = array(
			'format'   => self::FORMAT,
			'site'     => '' !== $l['site'] ? $l['site'] : (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'services' => array(),
			'cookies'  => array(),
		);
		foreach ( $l['services'] as $s ) {
			$out['services'][] = array(
				'id'            => $s['id'],
				'name'          => $s['name'],
				'category'      => $s['category'],
				'privacy_url'   => $s['privacy_url'],
				'third_country' => $s['third_country'],
				'block'         => array(
					'script_handles' => $s['handles'],
					'url_patterns'   => $s['patterns'],
					'iframes'        => $s['iframes'],
				),
				'note_el'       => $s['note_el'],
				'note_en'       => $s['note_en'],
			);
		}
		foreach ( $l['info'] as $s ) {
			$out['services'][] = array_merge( $s, array( 'info_only' => true ) );
		}
		foreach ( $l['cookies'] as $c ) {
			$row = $c;
			unset( $row['replaced'], $row['plugin'] );
			if ( $c['replaced'] ) {
				$row['replaced_by_cookie_choices'] = true;
			}
			$out['cookies'][] = $row;
		}
		return $out;
	}
}
