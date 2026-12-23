<?php
/**
 * ORC_Pinakas — widgets and attention signals for the orOS «Πίνακας»
 * (orOS Connect 1.7.0, part of the module «Δεδομένα για orOS»).
 *
 * Follows the orOS Πίνακας contract, version 1 (PIN-SIG, PIN-FEED,
 * PIN-WG; fixed 2026-12-19, Bible «Σήματα προσοχής και widget feed»):
 *
 *  - attention: a list of signals
 *        { id, title, level: now|soon|deadline|fyi, due?, source?, area?,
 *          amount?: {value, currency?}, link?, action?, why? }
 *    built from local rules (no AI), each with an on/off switch and a
 *    threshold in WP admin (ORC_Settings pn_*).
 *  - widgets: { version: 1, list: [declaration…], data: { id: data } }
 *    declared as data; orOS draws them with its own templates
 *    (stat | list | signals). A widget whose source plugin is missing
 *    sends { source_missing: true }.
 *  - feed (PIN-FEED): { version: 1, producer, name, updated, ttl, items }
 *    at GET /wp-json/wc/v3/oros/feed, the same items as attention, for any
 *    reader of the open widget standard (same authentication as the
 *    digest: the shop's WooCommerce REST keys or an Application Password).
 *
 * Sources: WooCommerce itself (orders, out-of-stock count, updates, cron)
 * and the suite's own read-only abilities (Store Pulse, Revenue Splitter,
 * Trade Accounts, Fast Pages), as in ORC_Data. Nothing here writes, except
 * the 5-minute transients (ORC_Data::CACHE prefix, cleared with it).
 *
 * Personal data: no customer's name, email, phone or address. Orders are
 * a number, a status, an age and a total. Beneficiaries (Revenue Splitter)
 * are business partners and show by name, as in the digest's «splits».
 *
 * Other plugins add items with the filter noxpress_attention_items
 * ( array $items, string $lang ); every item, ours too, passes sanitize()
 * so nothing outside the contract (HTML, other link schemes, write
 * actions) leaves the site.
 */

defined( 'ABSPATH' ) || exit;

final class ORC_Pinakas {

	/** Contract version (feed and widgets area). */
	const VERSION = 1;

	/** Feed freshness for readers, seconds (contract ttl 60–604800). */
	const TTL = 900;

	/** Most items per producer (contract). */
	const MAX_ITEMS = 200;

	/** Most items one rule makes (one per order). */
	const PER_RULE = 50;

	/** Levels in order of urgency. */
	const LEVELS = array( 'now', 'soon', 'deadline', 'fyi' );

	/** Contract areas. */
	const AREAS = array( 'work', 'money', 'shop', 'home', 'health', 'family', 'travel', 'learning', 'system', 'personal' );

	/**
	 * Attention rules: key => array( threshold default, min, max ) or null
	 * for rules without a threshold. Every rule is on by default.
	 *  order_stuck    processing for more than N days        → now
	 *  order_pending  pending payment for more than N hours  → soon
	 *  order_onhold   on hold for more than N days           → soon
 *                 (1.7.1: without Trade Accounts settlement orders, setting
 *                 pn_skip_consign, filter orc_onhold_skip)
	 *  stock_out      products out of stock                  → soon
	 *  stock_low      products with low stock (Store Pulse)  → fyi
	 *  rs_owed        owed to creators, at least N (currency) → deadline, end of month
 *                 (1.7.1: without the shop's own beneficiaries, pn_rs_own;
 *                 creators who owe the shop → orc-rs-owed-to-us, fyi)
	 *  ta_overdue     consignments past their date           → soon
	 *  ta_collect     sold copies not yet collected          → fyi
	 *  updates        plugin / theme / WordPress updates     → fyi (WordPress: soon)
	 *  php_eol        PHP support ends within N days         → deadline (ended: soon)
	 *  cache_off      no page cache                          → fyi
	 *  preload_stuck  Fast Pages preload running > N hours   → soon
	 *  cron_late      scheduled tasks late by more than N h  → soon
	 *  (1.8.0, orOS request oros-20261221-pinakas-digest-asks)
	 *  backup_old     newest Data Migrator backup older than N days → soon
	 *                 (twice N: now); none at all → soon
	 *  ssl_expiry     the site's certificate expires within N days → deadline
	 *                 (3 days or expired: now)
	 *  fatal_errors   WooCommerce fatal-errors log, last 24 h; plugins or
	 *                 themes paused by recovery mode           → now
	 *  health_critical critical items of the last Site Health check → soon
	 */
	public static function rules(): array {
		return ORC_Settings::pn_rules();
	}

	/**
	 * PHP security support end (php.net «Supported Versions», release
	 * cycle RFC 2024: 31 December of the fourth year). Filter orc_php_eol
	 * adds newer branches.
	 */
	public static function php_eol(): array {
		return (array) apply_filters(
			'orc_php_eol',
			array(
				'7.4' => '2022-11-28',
				'8.0' => '2023-11-26',
				'8.1' => '2025-12-31',
				'8.2' => '2026-12-31',
				'8.3' => '2027-12-31',
				'8.4' => '2028-12-31',
				'8.5' => '2029-12-31',
			)
		);
	}

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'abilities' ) );
	}

	/* =====================================================================
	 * REST: the widget feed
	 * =================================================================== */

	public static function routes(): void {
		register_rest_route(
			ORC_Data::NS,
			'/oros/feed',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'feed_route' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
				'args'                => array(
					'fresh' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'lang'  => array(
						'type'    => 'string',
						'default' => '',
						'enum'    => array( '', 'el', 'en' ),
					),
				),
			)
		);
	}

	/** Managers only (as the digest); works without the Abilities API. */
	public static function allowed() {
		if ( Oros_Connect::killed() ) {
			return new WP_Error( 'orc_off', 'orOS Connect is switched off on this site (ORC_DISABLE).', array( 'status' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'orc_auth', 'Authentication required: the shop\'s WooCommerce REST keys or an Application Password.', array( 'status' => 401 ) );
		}
		if ( ! current_user_can( Oros_Connect::cap() ) ) {
			return new WP_Error( 'orc_cap', 'This user cannot manage orOS Connect.', array( 'status' => 403 ) );
		}
		if ( ! in_array( 'attention', ORC_Data::enabled(), true ) ) {
			return new WP_Error( 'orc_area_off', 'The attention area is switched off in orOS Connect › Δεδομένα για orOS.', array( 'status' => 403 ) );
		}
		return true;
	}

	public static function feed_route( WP_REST_Request $req ): WP_REST_Response {
		$lang = self::lang( (string) $req->get_param( 'lang' ) );
		$body = self::feed( $lang, (bool) $req->get_param( 'fresh' ) );
		$etag = '"' . md5( (string) wp_json_encode( $body['items'] ) . $lang ) . '"';
		$res  = new WP_REST_Response( $body, 200 );
		$inm  = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) ) : '';
		if ( '' !== $inm && $inm === $etag ) {
			$res = new WP_REST_Response( null, 304 );
		}
		foreach ( wp_get_nocache_headers() as $k => $v ) {
			$res->header( $k, $v );
		}
		$res->header( 'ETag', $etag );
		return $res;
	}

	/** The feed (PIN-FEED). */
	public static function feed( string $lang, bool $fresh = false ): array {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host = preg_replace( '/[^a-z0-9.-]/', '', $host );
		$host = preg_match( '/^[a-z0-9][a-z0-9.-]{0,62}$/', (string) $host ) ? $host : 'wordpress-site';
		$name = mb_substr( self::plain( (string) get_bloginfo( 'name' ) ), 0, 40 );
		$out  = array(
			'version'  => self::VERSION,
			'producer' => $host,
			'updated'  => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'ttl'      => self::TTL,
			'items'    => self::attention( $lang, $fresh ),
		);
		if ( '' !== $name ) {
			$out = array_slice( $out, 0, 3, true ) + array( 'name' => $name ) + array_slice( $out, 3, null, true );
		}
		return $out;
	}

	/* =====================================================================
	 * Abilities (WordPress 6.9+): the same data for Site Bridge and others
	 * =================================================================== */

	public static function category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( 'noxpress' ) ) {
			return;
		}
		wp_register_ability_category(
			'noxpress',
			array(
				'label'       => 'Noxpress',
				'description' => 'Operations of the Noxpress plugins.',
			)
		);
	}

	public static function abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$input = array(
			'type'                 => 'object',
			'properties'           => array(
				'lang'  => array(
					'type' => 'string',
					'enum' => array( 'el', 'en' ),
				),
				'fresh' => array( 'type' => 'boolean' ),
			),
			'additionalProperties' => false,
			'default'              => array(),
		);
		$defs  = array(
			'attention' => array(
				'label'       => 'orOS Connect: attention items',
				'description' => 'What needs attention in the shop and the site, as orOS Πίνακας signals (id, title, level now|soon|deadline|fyi, due, source, area, amount, link, action, why), from the rules and thresholds set in orOS Connect › Δεδομένα για orOS. lang el|en (default: site language). No customer data. Changes nothing.',
				'run'         => array( __CLASS__, 'ability_attention' ),
			),
			'widgets'   => array(
				'label'       => 'orOS Connect: widgets',
				'description' => 'The orOS Πίνακας widgets of this site (version 1): declarations (id, name, template stat|list|signals, sizes, size, area, link) and their data: sales, open orders, top products, stock, creators\' payouts, consignments, Store Pulse figures, site health. A widget whose plugin is missing has { source_missing: true }. No customer data. Changes nothing.',
				'run'         => array( __CLASS__, 'ability_widgets' ),
			),
		);
		foreach ( $defs as $id => $d ) {
			wp_register_ability(
				'oros-connect/' . $id,
				array(
					'label'               => $d['label'],
					'description'         => $d['description'],
					'category'            => 'noxpress',
					'input_schema'        => $input,
					'execute_callback'    => $d['run'],
					'permission_callback' => static function () {
						return current_user_can( Oros_Connect::cap() );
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
	}

	public static function ability_attention( $in = null ): array {
		$in = is_array( $in ) ? $in : array();
		return array(
			'version' => self::VERSION,
			'items'   => self::attention( self::lang( isset( $in['lang'] ) ? (string) $in['lang'] : '' ), ! empty( $in['fresh'] ) ),
		);
	}

	public static function ability_widgets( $in = null ): array {
		$in = is_array( $in ) ? $in : array();
		return self::widgets( self::lang( isset( $in['lang'] ) ? (string) $in['lang'] : '' ), ! empty( $in['fresh'] ) );
	}

	/* =====================================================================
	 * Attention (PIN-SIG)
	 * =================================================================== */

	/** The signals, sanitized, most urgent first, at most 200. */
	public static function attention( string $lang, bool $fresh = false ): array {
		return self::cached(
			'a_' . $lang,
			$fresh,
			static function () use ( $lang ) {
				$items = array();
				$on    = ORC_Settings::get()['pn_rules'];
				foreach ( array_keys( self::rules() ) as $r ) {
					if ( empty( $on[ $r ] ) ) {
						continue;
					}
					try {
						$got = call_user_func( array( __CLASS__, 'rule_' . $r ), $lang );
					} catch ( \Throwable $e ) {
						$got = array();
					}
					foreach ( (array) $got as $it ) {
						$items[] = $it;
					}
				}
				/**
				 * Lets other plugins add attention items (orOS Πίνακας contract v1).
				 * Each item is checked against the contract; invalid ones are dropped.
				 *
				 * @param array  $items Signals.
				 * @param string $lang  'el' | 'en'.
				 */
				$items = apply_filters( 'noxpress_attention_items', $items, $lang );
				return self::sanitize_all( is_array( $items ) ? $items : array() );
			}
		);
	}

	/** Every item checked, duplicates (same id) dropped, sorted, capped. */
	public static function sanitize_all( array $items ): array {
		$out = array();
		foreach ( $items as $it ) {
			$c = self::sanitize( $it );
			if ( $c && ! isset( $out[ $c['id'] ] ) ) {
				$out[ $c['id'] ] = $c;
			}
		}
		$out = array_values( $out );
		usort(
			$out,
			static function ( $a, $b ) {
				$la = array_search( $a['level'], self::LEVELS, true );
				$lb = array_search( $b['level'], self::LEVELS, true );
				if ( $la !== $lb ) {
					return $la <=> $lb;
				}
				$da = isset( $a['due'] ) ? $a['due'] : '9999';
				$db = isset( $b['due'] ) ? $b['due'] : '9999';
				return strcmp( $da, $db );
			}
		);
		return array_slice( $out, 0, self::MAX_ITEMS );
	}

	/** One signal per the contract, or null (dropped). */
	public static function sanitize( $it ): ?array {
		if ( ! is_array( $it ) ) {
			return null;
		}
		$id = isset( $it['id'] ) && is_string( $it['id'] ) ? $it['id'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9._:-]{1,80}$/', $id ) ) {
			return null;
		}
		$title = isset( $it['title'] ) && is_scalar( $it['title'] ) ? mb_substr( self::plain( (string) $it['title'] ), 0, 120 ) : '';
		if ( '' === $title ) {
			return null;
		}
		$level = isset( $it['level'] ) && in_array( $it['level'], self::LEVELS, true ) ? $it['level'] : 'fyi';
		$s     = array(
			'id'    => $id,
			'title' => $title,
			'level' => $level,
		);
		if ( isset( $it['due'] ) && is_string( $it['due'] ) && self::valid_due( $it['due'] ) ) {
			$s['due'] = $it['due'];
		}
		if ( isset( $it['source'] ) && is_scalar( $it['source'] ) ) {
			$src = mb_substr( self::plain( (string) $it['source'] ), 0, 40 );
			if ( '' !== $src ) {
				$s['source'] = $src;
			}
		}
		if ( isset( $it['area'] ) && in_array( $it['area'], self::AREAS, true ) ) {
			$s['area'] = $it['area'];
		}
		if ( isset( $it['amount'] ) ) {
			$amt = self::amount( $it['amount'] );
			if ( $amt ) {
				$s['amount'] = $amt;
			}
		}
		if ( isset( $it['link'] ) && is_string( $it['link'] ) ) {
			$link = self::link( $it['link'] );
			if ( '' !== $link ) {
				$s['link'] = $link;
			}
		}
		if ( isset( $it['action'] ) && is_array( $it['action'] ) ) {
			$a     = $it['action'];
			$label = isset( $a['label'] ) && is_scalar( $a['label'] ) ? mb_substr( self::plain( (string) $a['label'] ), 0, 32 ) : '';
			$kind  = isset( $a['kind'] ) ? $a['kind'] : '';
			if ( '' !== $label && 'open' === $kind && isset( $s['link'] ) ) {
				$s['action'] = array(
					'label' => $label,
					'kind'  => 'open',
				);
			} elseif ( '' !== $label && 'url' === $kind && isset( $a['url'] ) && is_string( $a['url'] ) ) {
				$u = self::link( $a['url'] );
				if ( '' !== $u ) {
					$s['action'] = array(
						'label' => $label,
						'kind'  => 'url',
						'url'   => $u,
					);
				}
			}
		}
		if ( isset( $it['why'] ) && is_scalar( $it['why'] ) ) {
			$why = mb_substr( self::plain( (string) $it['why'] ), 0, 200 );
			if ( '' !== $why ) {
				$s['why'] = $why;
			}
		}
		return $s;
	}

	/* ---- Rules ---------------------------------------------------------- */

	private static function rule_order_stuck( string $lang ): array {
		return self::order_rule( 'processing', 'stuck', 'now', DAY_IN_SECONDS, self::threshold( 'order_stuck' ), $lang );
	}

	private static function rule_order_pending( string $lang ): array {
		return self::order_rule( 'pending', 'pending', 'soon', HOUR_IN_SECONDS, self::threshold( 'order_pending' ), $lang );
	}

	private static function rule_order_onhold( string $lang ): array {
		return self::order_rule( 'on-hold', 'onhold', 'soon', DAY_IN_SECONDS, self::threshold( 'order_onhold' ), $lang );
	}

	/** One item per order in $status older than $n units (oldest first). */
	private static function order_rule( string $status, string $tag, string $level, int $unit, int $n, string $lang ): array {
		if ( ! Oros_Connect::woo() || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$cut    = time() - $n * $unit;
		$skip   = 'onhold' === $tag && ! empty( ORC_Settings::get()['pn_skip_consign'] );
		$orders = wc_get_orders(
			array(
				'status'       => array( $status ),
				'type'         => 'shop_order',
				'date_created' => '<' . $cut,
				'limit'        => $skip ? 4 * self::PER_RULE : self::PER_RULE,
				'orderby'      => 'date',
				'order'        => 'ASC',
			)
		);
		$names  = array(
			'stuck'   => array( 'σε επεξεργασία', 'processing' ),
			'pending' => array( 'σε αναμονή πληρωμής', 'pending payment' ),
			'onhold'  => array( 'σε αναμονή', 'on hold' ),
		);
		$items  = array();
		foreach ( (array) $orders as $o ) {
			if ( ! $o instanceof WC_Order ) {
				continue;
			}
			if ( $skip && self::consignment_order( $o ) ) {
				continue;
			}
			if ( count( $items ) >= self::PER_RULE ) {
				break;
			}
			$created = $o->get_date_created();
			$age     = $created ? max( 0, time() - $created->getTimestamp() ) : 0;
			$ago     = DAY_IN_SECONDS === $unit ? (int) floor( $age / DAY_IN_SECONDS ) : (int) floor( $age / HOUR_IN_SECONDS );
			$unit_t  = DAY_IN_SECONDS === $unit ? self::t( 'ημέρες', 'days', $lang ) : self::t( 'ώρες', 'hours', $lang );
			$num     = (string) $o->get_order_number();
			$st      = self::t( $names[ $tag ][0], $names[ $tag ][1], $lang );
			$items[] = array(
				'id'     => 'orc-order-' . $o->get_id() . '-' . $tag,
				'title'  => sprintf( self::t( 'Παραγγελία #%1$s %2$s %3$d %4$s', 'Order #%1$s %2$s for %3$d %4$s', $lang ), $num, $st, $ago, $unit_t ),
				'level'  => $level,
				'source' => 'WooCommerce',
				'area'   => 'shop',
				'amount' => array(
					'value'    => round( (float) $o->get_total(), 2 ),
					'currency' => (string) $o->get_currency(),
				),
				'link'   => self::order_link( $o ),
				'action' => array(
					'label' => self::t( 'Άνοιγμα', 'Open', $lang ),
					'kind'  => 'open',
				),
				'why'    => sprintf( self::t( 'Κατάσταση «%1$s» πάνω από %2$d %3$s (όριο στο orOS Connect)', 'Status «%1$s» for more than %2$d %3$s (threshold in orOS Connect)', $lang ), $st, $n, $unit_t ),
			);
		}
		return $items;
	}

	/**
	 * An order that is on hold on purpose (1.7.1): the settlement order of
	 * a Trade Accounts consignment (meta _tra_consignment or
	 * _tra_consignment_pay), which the consignment rules already cover.
	 * Filter orc_onhold_skip lets other plugins name theirs.
	 */
	private static function consignment_order( WC_Order $o ): bool {
		$skip = (int) $o->get_meta( '_tra_consignment' ) > 0 || (int) $o->get_meta( '_tra_consignment_pay' ) > 0;
		/**
		 * Whether the on-hold rule leaves this order out.
		 *
		 * @param bool     $skip  True for Trade Accounts settlement orders.
		 * @param WC_Order $order The order.
		 */
		return (bool) apply_filters( 'orc_onhold_skip', $skip, $o );
	}

	/** Lower-case names of the shop's own beneficiaries (setting pn_rs_own). */
	private static function own_beneficiaries(): array {
		$out = array();
		foreach ( explode( ',', (string) ORC_Settings::get()['pn_rs_own'] ) as $n ) {
			$n = mb_strtolower( trim( $n ) );
			if ( '' !== $n ) {
				$out[ $n ] = true;
			}
		}
		return $out;
	}

	private static function is_own( string $name, array $own ): bool {
		return isset( $own[ mb_strtolower( trim( $name ) ) ] );
	}

	/** «since DD/MM/YYYY» of Revenue Splitter's sales start, or ''. */
	private static function since_text( $since, string $lang ): string {
		$ts = is_string( $since ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $since ) ? strtotime( $since . ' 12:00:00' ) : false;
		if ( ! $ts ) {
			return self::t( 'από την αρχή της καταγραφής', 'since records began', $lang );
		}
		return sprintf( self::t( 'από %s', 'since %s', $lang ), wp_date( 'el' === $lang ? 'd/m/Y' : 'Y-m-d', $ts ) );
	}

	private static function rule_stock_out( string $lang ): array {
		$st  = self::stock_figures();
		$cnt = null === $st ? self::woo_out_of_stock() : (int) $st['out'];
		if ( $cnt < 1 ) {
			return array();
		}
		return array(
			array(
				'id'     => 'orc-stock-out',
				'title'  => sprintf( self::t( 'Εξαντλημένα προϊόντα: %d', 'Products out of stock: %d', $lang ), $cnt ),
				'level'  => 'soon',
				'source' => 'WooCommerce',
				'area'   => 'shop',
				'link'   => self::admin( 'edit.php?post_type=product&stock_status=outofstock' ),
				'why'    => self::t( 'Προϊόντα με απόθεμα 0 που φαίνονται στο κατάστημα', 'Products with stock 0 that show in the shop', $lang ),
			),
		);
	}

	private static function rule_stock_low( string $lang ): array {
		$st = self::stock_figures();
		if ( null === $st || (int) $st['low'] < 1 ) {
			return array();
		}
		return array(
			array(
				'id'     => 'orc-stock-low',
				'title'  => sprintf( self::t( 'Χαμηλό απόθεμα: %d προϊόντα', 'Low stock: %d products', $lang ), (int) $st['low'] ),
				'level'  => 'fyi',
				'source' => 'Store Pulse',
				'area'   => 'shop',
				'link'   => self::admin( 'admin.php?page=store-pulse' ),
				'why'    => sprintf( self::t( 'Απόθεμα από 1 έως %d (όριο του Store Pulse)', 'Stock from 1 to %d (Store Pulse threshold)', $lang ), (int) $st['threshold'] ),
			),
		);
	}

	private static function rule_rs_owed( string $lang ): array {
		$b = self::run( 'revenue-splitter/balances', array() );
		if ( ! is_array( $b ) || empty( $b['beneficiaries'] ) ) {
			return array();
		}
		// 1.7.1: the shop's own beneficiary is not a creator, and a creator
		// who owes the shop is a separate item.
		$own  = self::own_beneficiaries();
		$sum  = 0.0;
		$n    = 0;
		$back = 0.0;
		$nb   = 0;
		foreach ( (array) $b['beneficiaries'] as $r ) {
			if ( self::is_own( (string) ( $r['name'] ?? '' ), $own ) ) {
				continue;
			}
			$rem = isset( $r['remaining'] ) ? round( (float) $r['remaining'], 2 ) : 0.0;
			if ( $rem >= 0.01 ) {
				$sum += $rem;
				++$n;
			} elseif ( $rem <= -0.01 ) {
				$back += -$rem;
				++$nb;
			}
		}
		$since = self::since_text( $b['sales_since'] ?? '', $lang );
		$items = array();
		$min   = (float) self::threshold( 'rs_owed' );
		if ( $n > 0 && $sum >= max( 0.01, $min ) ) {
			$items[] = array(
				'id'     => 'orc-rs-owed',
				'title'  => sprintf( self::t( 'Οφειλές σε δημιουργούς: %d δικαιούχοι', 'Owed to creators: %d beneficiaries', $lang ), $n ),
				'level'  => 'deadline',
				'due'    => wp_date( 'Y-m-t' ),
				'source' => 'Revenue Splitter',
				'area'   => 'money',
				'amount' => self::money_amount( $sum ),
				'link'   => self::admin( 'admin.php?page=revenue-splitter' ),
				'why'    => sprintf( self::t( 'Υπόλοιπα %s, πριν από πληρωμές που δεν έχουν καταχωριστεί· η εξόφληση γίνεται στο κλείσιμο του μήνα', 'Balances %s, before payments not yet recorded; settle them at month end', $lang ), $since ),
			);
		}
		if ( $nb > 0 ) {
			$items[] = array(
				'id'     => 'orc-rs-owed-to-us',
				'title'  => sprintf( self::t( 'Δημιουργοί που μας οφείλουν: %d', 'Creators who owe us: %d', $lang ), $nb ),
				'level'  => 'fyi',
				'source' => 'Revenue Splitter',
				'area'   => 'money',
				'amount' => self::money_amount( $back ),
				'link'   => self::admin( 'admin.php?page=revenue-splitter' ),
				'why'    => sprintf( self::t( 'Αρνητικά υπόλοιπα %s (κρατήσεις ή αγορές πάνω από τα μερίσματα)', 'Negative balances %s (deductions or purchases above their shares)', $lang ), $since ),
			);
		}
		return $items;
	}

	/**
	 * Consignment totals (open, copies, value, overdue, to collect), or null.
	 * 1.10.6: they come from trade-accounts/status, its «consignments» block;
	 * consignment-summary lists products and has no totals.
	 */
	private static function consign_totals(): ?array {
		$st = self::run( 'trade-accounts/status', array() );
		return is_array( $st ) && isset( $st['consignments'] ) && is_array( $st['consignments'] ) ? $st['consignments'] : null;
	}

	private static function rule_ta_overdue( string $lang ): array {
		$s = self::consign_totals();
		if ( ! is_array( $s ) || empty( $s['overdue'] ) ) {
			return array();
		}
		return array(
			array(
				'id'     => 'orc-ta-overdue',
				'title'  => sprintf( self::t( 'Παρακαταθήκες που έληξαν: %d', 'Consignments past their date: %d', $lang ), (int) $s['overdue'] ),
				'level'  => 'soon',
				'source' => 'Trade Accounts',
				'area'   => 'shop',
				'link'   => self::admin( 'admin.php?page=trade-accounts&tab=consign' ),
				'why'    => self::t( 'Ανοιχτές παρακαταθήκες μετά την ημερομηνία εκκαθάρισης', 'Open consignments past their settlement date', $lang ),
			),
		);
	}

	private static function rule_ta_collect( string $lang ): array {
		$s = self::consign_totals();
		$v = is_array( $s ) && isset( $s['to_collect'] ) ? (float) $s['to_collect'] : 0.0;
		if ( $v < 0.01 ) {
			return array();
		}
		return array(
			array(
				'id'     => 'orc-ta-collect',
				'title'  => self::t( 'Προς είσπραξη από βιβλιοπωλεία', 'To collect from bookstores', $lang ),
				'level'  => 'fyi',
				'source' => 'Trade Accounts',
				'area'   => 'money',
				'amount' => self::money_amount( $v ),
				'link'   => self::admin( 'admin.php?page=trade-accounts&tab=consign' ),
				'why'    => self::t( 'Αντίτυπα που πουλήθηκαν σε παρακαταθήκες και δεν έχουν πληρωθεί', 'Consigned copies sold and not yet paid for', $lang ),
			),
		);
	}

	private static function rule_updates( string $lang ): array {
		$u     = self::updates();
		$items = array();
		if ( $u['core'] ) {
			$items[] = array(
				'id'     => 'orc-updates-core',
				'title'  => sprintf( self::t( 'Νέα έκδοση WordPress: %s', 'New WordPress version: %s', $lang ), $u['core'] ),
				'level'  => 'soon',
				'source' => 'WordPress',
				'area'   => 'system',
				'link'   => self::admin( 'update-core.php' ),
			);
		}
		if ( $u['plugins'] > 0 ) {
			$items[] = array(
				'id'     => 'orc-updates-plugins',
				'title'  => sprintf( self::t( 'Ενημερώσεις plugins: %d', 'Plugin updates: %d', $lang ), $u['plugins'] ),
				'level'  => 'fyi',
				'source' => 'WordPress',
				'area'   => 'system',
				'link'   => self::admin( 'plugins.php?plugin_status=upgrade' ),
				'why'    => self::names_why( $u['plugin_names'], $u['plugins'], $lang ), // 1.8.0: which ones.
			);
		}
		if ( $u['themes'] > 0 ) {
			$items[] = array(
				'id'     => 'orc-updates-themes',
				'title'  => sprintf( self::t( 'Ενημερώσεις θεμάτων: %d', 'Theme updates: %d', $lang ), $u['themes'] ),
				'level'  => 'fyi',
				'source' => 'WordPress',
				'area'   => 'system',
				'link'   => self::admin( 'update-core.php' ),
				'why'    => self::names_why( $u['theme_names'], $u['themes'], $lang ), // 1.8.0: which ones.
			);
		}
		return $items;
	}

	private static function rule_php_eol( string $lang ): array {
		$branch = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		$eol    = self::php_eol();
		if ( ! isset( $eol[ $branch ] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $eol[ $branch ] ) ) {
			return array();
		}
		$end  = (string) $eol[ $branch ];
		$days = (int) floor( ( strtotime( $end . ' 23:59:59 UTC' ) - time() ) / DAY_IN_SECONDS );
		if ( $days > self::threshold( 'php_eol' ) ) {
			return array();
		}
		$ended = $days < 0;
		$it    = array(
			'id'     => 'orc-php-eol',
			'title'  => $ended
				? sprintf( self::t( 'Η PHP %s δεν έχει πια ενημερώσεις ασφαλείας', 'PHP %s no longer gets security updates', $lang ), $branch )
				: sprintf( self::t( 'Η υποστήριξη της PHP %1$s λήγει σε %2$d ημέρες', 'PHP %1$s support ends in %2$d days', $lang ), $branch, $days ),
			'level'  => $ended ? 'soon' : 'deadline',
			'source' => 'PHP',
			'area'   => 'system',
			'link'   => self::admin( 'site-health.php?tab=debug' ),
			'why'    => sprintf( self::t( 'Τέλος ενημερώσεων ασφαλείας: %s· ζήτησε νεότερη PHP από τον πάροχο', 'Security support ends %s; ask the host for a newer PHP', $lang ), $end ),
		);
		if ( ! $ended ) {
			$it['due'] = $end;
		}
		return array( $it );
	}

	private static function rule_cache_off( string $lang ): array {
		if ( self::page_cache() ) {
			return array();
		}
		return array(
			array(
				'id'     => 'orc-cache-off',
				'title'  => self::t( 'Χωρίς cache σελίδων: το site φορτώνει πιο αργά', 'No page cache: the site loads slower', $lang ),
				'level'  => 'fyi',
				'source' => 'WordPress',
				'area'   => 'system',
				'why'    => self::t( 'Ούτε το Fast Pages ούτε άλλο cache σελίδων (WP_CACHE) είναι ενεργό', 'Neither Fast Pages nor another page cache (WP_CACHE) is on', $lang ),
			),
		);
	}

	private static function rule_preload_stuck( string $lang ): array {
		$fp = self::run( 'fast-pages/status', array() );
		$p  = is_array( $fp ) && isset( $fp['preload'] ) && is_array( $fp['preload'] ) ? $fp['preload'] : array();
		if ( ! isset( $p['state'], $p['started'] ) || 'running' !== $p['state'] || ! $p['started'] ) {
			return array();
		}
		$h = (int) floor( ( time() - (int) strtotime( (string) $p['started'] ) ) / HOUR_IN_SECONDS );
		if ( $h < self::threshold( 'preload_stuck' ) ) {
			return array();
		}
		return array(
			array(
				'id'     => 'orc-preload-stuck',
				'title'  => sprintf( self::t( 'Το preload του Fast Pages τρέχει %1$d ώρες (%2$d/%3$d)', 'Fast Pages preload running for %1$d hours (%2$d/%3$d)', $lang ), $h, (int) ( $p['pos'] ?? 0 ), (int) ( $p['total'] ?? 0 ) ),
				'level'  => 'soon',
				'source' => 'Fast Pages',
				'area'   => 'system',
				'link'   => self::admin( 'admin.php?page=fast-pages' ),
				'why'    => self::t( 'Ίσως κόλλησε· το cache γεμίζει και από τις επισκέψεις', 'It may be stuck; the cache still fills from visits', $lang ),
			),
		);
	}

	private static function rule_cron_late( string $lang ): array {
		$late = self::cron_late( self::threshold( 'cron_late' ) );
		if ( $late < 1 ) {
			return array();
		}
		return array(
			array(
				'id'     => 'orc-cron-late',
				'title'  => sprintf( self::t( 'Καθυστερημένες προγραμματισμένες εργασίες: %d', 'Late scheduled tasks: %d', $lang ), $late ),
				'level'  => 'soon',
				'source' => 'WP-Cron',
				'area'   => 'system',
				'link'   => self::admin( 'site-health.php' ),
				'why'    => sprintf( self::t( 'Εργασίες WP-Cron πάνω από %d ώρες μετά την ώρα τους', 'WP-Cron tasks more than %d hours past their time', $lang ), self::threshold( 'cron_late' ) ),
			),
		);
	}

	/*
	 * 1.8.0 (orOS request oros-20261221-pinakas-digest-asks, item 2): site
	 * health as attention lines: backup age, SSL expiry, fatal errors, Site
	 * Health critical items. Counts and names only: never an error message,
	 * a file path or a customer detail.
	 */

	/** The newest finished Data Migrator backup is older than N days (or there is none). */
	private static function rule_backup_old( string $lang ): array {
		$b = self::run( 'data-migrator/backups', array( 'limit' => 100 ) );
		if ( ! is_array( $b ) || ! isset( $b['backups'] ) || ! is_array( $b['backups'] ) ) {
			return array(); // No Data Migrator (or no storage): nothing known.
		}
		$last = 0;
		foreach ( $b['backups'] as $row ) {
			if ( ! is_array( $row ) || 'done' !== ( $row['status'] ?? '' ) ) {
				continue;
			}
			$t = (int) strtotime( (string) ( $row['created'] ?? '' ) );
			if ( $t > $last ) {
				$last = $t;
			}
		}
		$n    = self::threshold( 'backup_old' );
		$link = self::admin( 'admin.php?page=data-migrator' );
		if ( ! $last ) {
			return array(
				array(
					'id'     => 'orc-backup-none',
					'title'  => self::t( 'Κανένα ολοκληρωμένο backup του site', 'No finished backup of the site', $lang ),
					'level'  => 'soon',
					'source' => 'Data Migrator',
					'area'   => 'system',
					'link'   => $link,
					'why'    => self::t( 'Το Data Migrator δεν έχει κανένα ολοκληρωμένο αντίγραφο', 'Data Migrator has no finished backup', $lang ),
				),
			);
		}
		$days = (int) floor( ( time() - $last ) / DAY_IN_SECONDS );
		if ( $days < $n ) {
			return array();
		}
		return array(
			array(
				'id'     => 'orc-backup-old',
				'title'  => sprintf( self::t( 'Τελευταίο backup πριν από %d ημέρες', 'Last backup %d days ago', $lang ), $days ),
				'level'  => $days >= 2 * $n ? 'now' : 'soon',
				'source' => 'Data Migrator',
				'area'   => 'system',
				'link'   => $link,
				'why'    => sprintf( self::t( 'Τελευταίο ολοκληρωμένο αντίγραφο: %1$s· όριο %2$d ημέρες', 'Last finished backup: %1$s; limit %2$d days', $lang ), wp_date( 'd/m/Y H:i', $last ), $n ),
			),
		);
	}

	/** The site's own TLS certificate expires within N days (or has expired). */
	private static function rule_ssl_expiry( string $lang ): array {
		$to = self::cert_valid_to();
		if ( $to <= 0 ) {
			return array();
		}
		$days = (int) floor( ( $to - time() ) / DAY_IN_SECONDS );
		$n    = self::threshold( 'ssl_expiry' );
		if ( $days >= $n ) {
			return array();
		}
		$ended = $to <= time();
		$it    = array(
			'id'     => 'orc-ssl-expiry',
			'title'  => $ended
				? self::t( 'Το πιστοποιητικό SSL του site έληξε', 'The site\'s SSL certificate has expired', $lang )
				: sprintf( self::t( 'Το πιστοποιητικό SSL λήγει σε %d ημέρες', 'SSL certificate expires in %d days', $lang ), max( 0, $days ) ),
			'level'  => ( $ended || $days <= 3 ) ? 'now' : 'deadline',
			'source' => 'SSL',
			'area'   => 'system',
			'link'   => self::link( home_url( '/' ) ),
			'why'    => sprintf( self::t( 'Λήξη: %1$s· όριο %2$d ημέρες· η ανανέωση γίνεται συνήθως από τον πάροχο', 'Expires %1$s; limit %2$d days; the host usually renews it', $lang ), wp_date( 'd/m/Y', $to ), $n ),
		);
		if ( ! $ended ) {
			$it['due'] = wp_date( 'Y-m-d', $to );
		}
		return array( $it );
	}

	/** Fatal errors logged by WooCommerce in the last 24 hours, and plugins or themes paused by WordPress. */
	private static function rule_fatal_errors( string $lang ): array {
		$items = array();
		$n     = self::fatal_count();
		if ( $n > 0 ) {
			$items[] = array(
				'id'     => 'orc-fatal-errors',
				'title'  => sprintf( self::t( 'Σοβαρά σφάλματα PHP τις τελευταίες 24 ώρες: %d', 'Fatal PHP errors in the last 24 hours: %d', $lang ), $n ),
				'level'  => 'now',
				'source' => 'WooCommerce',
				'area'   => 'system',
				'link'   => self::admin( 'admin.php?page=wc-status&tab=logs&source=fatal-errors' ),
				'why'    => self::t( 'Καταγραφές «fatal-errors» του WooCommerce· οι λεπτομέρειες μένουν στο site', 'WooCommerce «fatal-errors» log entries; the details stay on the site', $lang ),
			);
		}
		$paused = self::paused_extensions();
		if ( $paused ) {
			$items[] = array(
				'id'     => 'orc-paused-extensions',
				'title'  => sprintf( self::t( 'Σε παύση λόγω σφάλματος: %s', 'Paused after an error: %s', $lang ), implode( ', ', $paused ) ),
				'level'  => 'now',
				'source' => 'WordPress',
				'area'   => 'system',
				'link'   => self::admin( 'plugins.php' ),
				'why'    => self::t( 'Η λειτουργία ανάκτησης του WordPress σταμάτησε αυτά τα plugins ή θέματα μετά από σοβαρό σφάλμα', 'WordPress recovery mode paused these plugins or themes after a fatal error', $lang ),
			);
		}
		return $items;
	}

	/** Critical items of the last Site Health check (WordPress keeps the counts). */
	private static function rule_health_critical( string $lang ): array {
		$r = get_transient( 'health-check-site-status-result' );
		$r = is_string( $r ) ? json_decode( $r, true ) : null;
		$c = is_array( $r ) && isset( $r['critical'] ) ? (int) $r['critical'] : 0;
		if ( $c < 1 ) {
			return array();
		}
		return array(
			array(
				'id'     => 'orc-health-critical',
				'title'  => sprintf( self::t( 'Κρίσιμα θέματα στην Υγεία ιστότοπου: %d', 'Critical Site Health issues: %d', $lang ), $c ),
				'level'  => 'soon',
				'source' => 'WordPress',
				'area'   => 'system',
				'link'   => self::admin( 'site-health.php' ),
				'why'    => self::t( 'Από τον τελευταίο έλεγχο Υγείας ιστότοπου του WordPress (τρέχει κάθε εβδομάδα)', 'From WordPress\'s last Site Health check (runs weekly)', $lang ),
			),
		);
	}

	/* =====================================================================
	 * Widgets (PIN-WG)
	 * =================================================================== */

	/** Declarations: id => array( name en, name el, template, sizes, size, area, link path ). */
	private static function declarations(): array {
		return array(
			'sales'        => array( 'Sales', 'Πωλήσεις', 'stat', array( 'S', 'M', 'L', 'F' ), 'M', 'shop', 'admin.php?page=store-pulse' ),
			'orders'       => array( 'Open orders', 'Ανοιχτές παραγγελίες', 'list', array( 'M', 'L', 'F' ), 'M', 'shop', 'edit.php?post_type=shop_order' ),
			'top-products' => array( 'Top products', 'Top προϊόντα', 'list', array( 'M', 'L', 'F' ), 'M', 'shop', 'admin.php?page=store-pulse' ),
			'stock'        => array( 'Low stock', 'Χαμηλό απόθεμα', 'list', array( 'M', 'L', 'F' ), 'M', 'shop', 'admin.php?page=store-pulse' ),
			'payouts'      => array( 'Payouts', 'Μερίσματα', 'list', array( 'M', 'L', 'F' ), 'M', 'money', 'admin.php?page=revenue-splitter' ),
			'consignments' => array( 'Consignments', 'Παρακαταθήκες', 'stat', array( 'S', 'M', 'L', 'F' ), 'M', 'shop', 'admin.php?page=trade-accounts&tab=consign' ),
			'shop-kpis'    => array( 'Shop figures', 'Δείκτες καταστήματος', 'stat', array( 'S', 'M', 'L', 'F' ), 'M', 'shop', 'admin.php?page=store-pulse' ),
			'site-health'  => array( 'Site health', 'Υγεία site', 'stat', array( 'S', 'M', 'L', 'F' ), 'S', 'system', 'site-health.php' ),
		);
	}

	/** The widgets area: { version, list, data }. */
	public static function widgets( string $lang, bool $fresh = false ): array {
		return self::cached(
			'w_' . $lang,
			$fresh,
			static function () use ( $lang ) {
				$list = array();
				$data = array();
				foreach ( self::declarations() as $id => $d ) {
					if ( 'orders' === $id && ! Oros_Connect::woo() ) {
						continue;
					}
					$decl = array(
						'id'       => $id,
						'name'     => array(
							'en' => $d[0],
							'el' => $d[1],
						),
						'template' => $d[2],
						'sizes'    => $d[3],
						'size'     => $d[4],
						'area'     => $d[5],
					);
					$link = self::admin( $d[6] );
					if ( '' !== $link ) {
						$decl['link'] = $link;
					}
					$list[] = $decl;
					try {
						$got = call_user_func( array( __CLASS__, 'w_' . str_replace( '-', '_', $id ) ), $lang );
					} catch ( \Throwable $e ) {
						$got = null;
					}
					$data[ $id ] = null === $got ? array( 'source_missing' => true ) : $got;
				}
				return array(
					'version' => self::VERSION,
					'list'    => $list,
					'data'    => (object) $data,
				);
			}
		);
	}

	private static function w_sales( string $lang ): ?array {
		$m = self::run( 'store-pulse/overview', array( 'period' => 'month' ) );
		if ( ! is_array( $m ) || empty( $m['completed'] ) ) {
			return null;
		}
		$t    = self::run( 'store-pulse/overview', array( 'period' => 'today' ) );
		$tm   = self::run( 'store-pulse/overview', array( 'period' => 'this_month' ) );
		$pe   = new DateTimeImmutable( 'today', wp_timezone() );
		$prev = self::run(
			'store-pulse/overview',
			array(
				'from' => $pe->modify( '-59 days' )->format( 'Y-m-d' ),
				'to'   => $pe->modify( '-30 days' )->format( 'Y-m-d' ),
			)
		);
		$cur  = self::currency();
		$g30  = (float) $m['completed']['gross'];
		$items = array();
		if ( is_array( $t ) && isset( $t['completed']['gross'] ) ) {
			$items[] = self::stat( self::t( 'Σήμερα', 'Today', $lang ), (float) $t['completed']['gross'], $cur );
		}
		$s30 = self::stat( self::t( '30 ημέρες', '30 days', $lang ), $g30, $cur );
		if ( is_array( $prev ) && isset( $prev['completed']['gross'] ) && (float) $prev['completed']['gross'] > 0 ) {
			$s30['delta'] = round( ( $g30 - (float) $prev['completed']['gross'] ) / (float) $prev['completed']['gross'] * 100, 1 );
			$s30['hint']  = self::t( 'σε σχέση με τις προηγούμενες 30', 'vs the previous 30', $lang );
		}
		$items[] = $s30;
		if ( is_array( $tm ) && isset( $tm['completed']['gross'] ) ) {
			$items[] = self::stat( self::t( 'Αυτός ο μήνας', 'This month', $lang ), (float) $tm['completed']['gross'], $cur );
		}
		$items[] = self::stat( self::t( 'Παραγγελίες 30 ημ.', 'Orders 30 d', $lang ), (int) $m['completed']['count'] );
		return array( 'items' => $items );
	}

	private static function w_orders( string $lang ): ?array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return null;
		}
		$res   = wc_get_orders(
			array(
				'status'   => array( 'processing', 'on-hold', 'pending' ),
				'type'     => 'shop_order',
				'limit'    => 20,
				'orderby'  => 'date',
				'order'    => 'ASC',
				'paginate' => true,
			)
		);
		$names = array(
			'processing' => self::t( 'Σε επεξεργασία', 'Processing', $lang ),
			'on-hold'    => self::t( 'Σε αναμονή', 'On hold', $lang ),
			'pending'    => self::t( 'Αναμονή πληρωμής', 'Pending payment', $lang ),
		);
		$rows  = array();
		foreach ( (array) $res->orders as $o ) {
			if ( ! $o instanceof WC_Order ) {
				continue;
			}
			$created = $o->get_date_created();
			$days    = $created ? (int) floor( max( 0, time() - $created->getTimestamp() ) / DAY_IN_SECONDS ) : 0;
			$st      = (string) $o->get_status();
			$row     = array(
				'title'  => '#' . $o->get_order_number() . ' · ' . ( isset( $names[ $st ] ) ? $names[ $st ] : $st ),
				'text'   => sprintf( self::t( '%d ημέρες', '%d days', $lang ), $days ),
				'amount' => array(
					'value'    => round( (float) $o->get_total(), 2 ),
					'currency' => (string) $o->get_currency(),
				),
			);
			$link    = self::order_link( $o );
			if ( '' !== $link ) {
				$row['link'] = $link;
			}
			$rows[] = $row;
		}
		$out = array( 'rows' => $rows );
		$more = (int) $res->total - count( $rows );
		if ( $more > 0 ) {
			$out['more'] = $more;
		}
		return $out;
	}

	private static function w_top_products( string $lang ): ?array {
		$m = self::run( 'store-pulse/overview', array( 'period' => 'month' ) );
		if ( ! is_array( $m ) || ! isset( $m['completed']['products'] ) ) {
			return null;
		}
		$rows = array();
		foreach ( array_slice( (array) $m['completed']['products'], 0, 10 ) as $p ) {
			$row = array(
				'title'  => mb_substr( self::plain( (string) ( $p['title'] ?? '' ) ), 0, 120 ),
				'text'   => sprintf( self::t( '%d τεμ. σε 30 ημέρες', '%d sold in 30 days', $lang ), (int) ( $p['qty'] ?? 0 ) ),
				'amount' => self::money_amount( (float) ( $p['gross'] ?? 0 ) ),
			);
			if ( ! empty( $p['id'] ) ) {
				$row['link'] = self::admin( 'post.php?post=' . (int) $p['id'] . '&action=edit' );
			}
			$rows[] = $row;
		}
		return array( 'rows' => $rows );
	}

	private static function w_stock( string $lang ): ?array {
		$s = self::run( 'store-pulse/stock', array() );
		if ( ! is_array( $s ) || ! isset( $s['low'], $s['out'] ) ) {
			return null;
		}
		$rows = array();
		foreach ( array( 'out', 'low' ) as $k ) {
			foreach ( (array) ( $s[ $k ]['items'] ?? array() ) as $p ) {
				if ( count( $rows ) >= 20 ) {
					break 2;
				}
				$row = array(
					'title' => mb_substr( self::plain( (string) ( $p['title'] ?? '' ) ), 0, 120 ),
					'text'  => 'out' === $k ? self::t( 'Εξαντλήθηκε', 'Out of stock', $lang ) : sprintf( self::t( 'Απόθεμα: %d', 'Stock: %d', $lang ), (int) ( $p['stock'] ?? 0 ) ),
				);
				if ( ! empty( $p['id'] ) ) {
					$row['link'] = self::admin( 'post.php?post=' . (int) $p['id'] . '&action=edit' );
				}
				$rows[] = $row;
			}
		}
		$total = (int) ( $s['out']['count'] ?? 0 ) + (int) ( $s['low']['count'] ?? 0 );
		$out   = array( 'rows' => $rows );
		if ( $total > count( $rows ) ) {
			$out['more'] = $total - count( $rows );
		}
		return $out;
	}

	private static function w_payouts( string $lang ): ?array {
		$b = self::run( 'revenue-splitter/balances', array() );
		if ( ! is_array( $b ) || ! isset( $b['beneficiaries'] ) ) {
			return null;
		}
		$rows = array();
		$all  = 0;
		$own  = self::own_beneficiaries();
		foreach ( (array) $b['beneficiaries'] as $r ) {
			if ( self::is_own( (string) ( $r['name'] ?? '' ), $own ) ) {
				continue; // 1.7.1: the shop itself.
			}
			$rem = round( (float) ( $r['remaining'] ?? 0 ), 2 );
			if ( abs( $rem ) < 0.01 ) {
				continue;
			}
			++$all;
			if ( count( $rows ) >= 20 ) {
				continue;
			}
			$rows[] = array(
				'title'  => mb_substr( self::plain( (string) ( $r['name'] ?? '' ) ), 0, 120 ),
				'text'   => $rem > 0 ? self::t( 'Τους οφείλουμε', 'We owe them', $lang ) : self::t( 'Μας οφείλουν', 'They owe us', $lang ),
				'amount' => self::money_amount( abs( $rem ) ),
			);
		}
		$out = array( 'rows' => $rows );
		if ( $all > count( $rows ) ) {
			$out['more'] = $all - count( $rows );
		}
		return $out;
	}

	private static function w_consignments( string $lang ): ?array {
		$s = self::consign_totals();
		if ( ! is_array( $s ) || ! isset( $s['consignments'] ) ) {
			return null;
		}
		$cur = self::currency();
		return array(
			'items' => array(
				self::stat( self::t( 'Ανοιχτές', 'Open', $lang ), (int) $s['consignments'] ),
				self::stat( self::t( 'Αντίτυπα έξω', 'Copies out', $lang ), (int) ( $s['copies'] ?? 0 ) ),
				self::stat( self::t( 'Αξία έξω', 'Value out', $lang ), (float) ( $s['open_value'] ?? 0 ), $cur ),
				self::stat( self::t( 'Έληξαν', 'Overdue', $lang ), (int) ( $s['overdue'] ?? 0 ) ),
				self::stat( self::t( 'Προς είσπραξη', 'To collect', $lang ), (float) ( $s['to_collect'] ?? 0 ), $cur ),
			),
		);
	}

	private static function w_shop_kpis( string $lang ): ?array {
		$m = self::run( 'store-pulse/overview', array( 'period' => 'month' ) );
		if ( ! is_array( $m ) || empty( $m['completed'] ) ) {
			return null;
		}
		$cur  = self::currency();
		$hint = self::t( '30 ημέρες', '30 days', $lang );
		$aov  = self::stat( self::t( 'Μέση παραγγελία', 'Average order', $lang ), (float) ( $m['completed']['aov'] ?? 0 ), $cur );
		$cus  = self::stat( self::t( 'Πελάτες', 'Customers', $lang ), (int) ( $m['completed']['customers'] ?? 0 ) );
		$ref  = self::stat( self::t( 'Επιστροφές χρημάτων', 'Refunds', $lang ), (float) ( $m['refunds']['amount'] ?? 0 ), $cur );
		$can  = self::stat( self::t( 'Ακυρώσεις', 'Cancelled', $lang ), (int) ( $m['cancelled']['count'] ?? 0 ) );
		$pen  = self::stat( self::t( 'Εκκρεμείς παραγγελίες', 'Pending orders', $lang ), (int) ( $m['pending']['count'] ?? 0 ) );
		foreach ( array( &$aov, &$cus, &$ref, &$can ) as &$x ) {
			$x['hint'] = $hint;
		}
		unset( $x );
		return array( 'items' => array( $pen, $aov, $cus, $ref, $can ) );
	}

	private static function w_site_health( string $lang ): array {
		$u     = self::updates();
		$items = array(
			self::stat( self::t( 'Ενημερώσεις plugins', 'Plugin updates', $lang ), $u['plugins'] ),
			self::stat( self::t( 'Ενημερώσεις θεμάτων', 'Theme updates', $lang ), $u['themes'] ),
			self::stat( 'WordPress', '' !== $u['core'] ? $u['core'] : self::t( 'ενημερωμένο', 'up to date', $lang ) ),
			self::stat( 'PHP', PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION ),
			self::stat( self::t( 'Cache σελίδων', 'Page cache', $lang ), self::page_cache() ? self::t( 'ενεργό', 'on', $lang ) : self::t( 'κλειστό', 'off', $lang ) ),
		);
		$eol = self::php_eol();
		$br  = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		if ( isset( $eol[ $br ] ) ) {
			$items[3]['hint'] = sprintf( self::t( 'υποστήριξη έως %s', 'supported until %s', $lang ), (string) $eol[ $br ] );
		}
		if ( '' !== $u['core'] ) {
			$items[2]['hint'] = self::t( 'υπάρχει νέα έκδοση', 'a new version is out', $lang );
		}
		return array( 'items' => $items );
	}

	/* =====================================================================
	 * Helpers
	 * =================================================================== */

	/** 'el' | 'en': the asked one, else the site language. */
	public static function lang( string $want = '' ): string {
		if ( 'el' === $want || 'en' === $want ) {
			return $want;
		}
		return ORC_Lang::from_locale( (string) get_locale() );
	}

	/** Greek or English text (machine output: not a gettext msgid). */
	private static function t( string $el, string $en, string $lang ): string {
		return 'en' === $lang ? $en : $el;
	}

	/** The threshold of a rule, from the settings. */
	private static function threshold( string $rule ): int {
		$s = ORC_Settings::get();
		$d = self::rules();
		return isset( $s[ 'pn_' . $rule ] ) ? (int) $s[ 'pn_' . $rule ] : (int) ( $d[ $rule ][0] ?? 0 );
	}

	/** Runs a listed read-only ability (as ORC_Data), or null. */
	private static function run( string $name, array $input ) {
		static $memo = array();
		$key = $name . '|' . wp_json_encode( $input );
		if ( array_key_exists( $key, $memo ) ) {
			return $memo[ $key ];
		}
		$memo[ $key ] = null;
		if ( ! function_exists( 'wp_get_ability' ) ) {
			return null;
		}
		if ( function_exists( 'wp_has_ability' ) && ! wp_has_ability( $name ) ) {
			return null;
		}
		$ab = wp_get_ability( $name );
		if ( ! $ab ) {
			return null;
		}
		$meta = method_exists( $ab, 'get_meta' ) ? (array) $ab->get_meta() : array();
		$ann  = isset( $meta['annotations'] ) ? (array) $meta['annotations'] : array();
		if ( empty( $ann['readonly'] ) || ! empty( $ann['destructive'] ) ) {
			return null;
		}
		try {
			$res = $ab->execute( $input ? $input : null );
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( is_wp_error( $res ) ) {
			return null;
		}
		$memo[ $key ] = ORC_Data::clean( $res );
		return $memo[ $key ];
	}

	/** Store Pulse stock counts, or null without it. */
	private static function stock_figures(): ?array {
		$s = self::run( 'store-pulse/stock', array() );
		if ( ! is_array( $s ) || ! isset( $s['low'], $s['out'] ) ) {
			return null;
		}
		return array(
			'threshold' => (int) ( $s['threshold'] ?? 0 ),
			'low'       => (int) ( $s['low']['count'] ?? 0 ),
			'out'       => (int) ( $s['out']['count'] ?? 0 ),
		);
	}

	/** Published products out of stock, from WooCommerce itself. */
	private static function woo_out_of_stock(): int {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return 0;
		}
		$r = wc_get_products(
			array(
				'status'       => 'publish',
				'stock_status' => 'outofstock',
				'limit'        => 1,
				'paginate'     => true,
				'return'       => 'ids',
			)
		);
		return is_object( $r ) && isset( $r->total ) ? (int) $r->total : 0;
	}

	/** Update counts from the transients WordPress keeps (no remote call). */
	private static function updates(): array {
		$p    = get_site_transient( 'update_plugins' );
		$t    = get_site_transient( 'update_themes' );
		$c    = get_site_transient( 'update_core' );
		$core = '';
		if ( is_object( $c ) && ! empty( $c->updates ) ) {
			foreach ( (array) $c->updates as $u ) {
				if ( is_object( $u ) && isset( $u->response, $u->current ) && 'upgrade' === $u->response ) {
					$core = preg_replace( '/[^0-9.]/', '', (string) $u->current );
					break;
				}
			}
		}
		$pn = array();
		if ( is_object( $p ) && ! empty( $p->response ) ) {
			$all = self::plugin_names();
			foreach ( array_keys( (array) $p->response ) as $file ) {
				$pn[] = self::plugin_label( (string) $file, $all );
			}
		}
		$tn = array();
		if ( is_object( $t ) && ! empty( $t->response ) ) {
			foreach ( array_keys( (array) $t->response ) as $slug ) {
				$th   = wp_get_theme( (string) $slug );
				$tn[] = $th->exists() ? self::plain( (string) $th->get( 'Name' ) ) : sanitize_key( (string) $slug );
			}
		}
		return array(
			'plugins'       => count( $pn ),
			'themes'        => count( $tn ),
			'core'          => (string) $core,
			'plugin_names'  => $pn, // 1.8.0.
			'theme_names'   => $tn, // 1.8.0.
		);
	}

	/**
	 * valid_to (Unix time) of the certificate the site serves at its own
	 * https host and port, or 0. Read once a day (12 h when it fails) and
	 * kept in its own transient: a TLS handshake is not done on every pull.
	 * Same reading as Site Bridge's expiry-check, without verification
	 * (an expired certificate must still be read).
	 */
	private static function cert_valid_to(): int {
		$home = home_url( '/' );
		if ( 'https' !== strtolower( (string) wp_parse_url( $home, PHP_URL_SCHEME ) ) ) {
			return 0;
		}
		$host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		$port = (int) wp_parse_url( $home, PHP_URL_PORT );
		$port = $port > 0 ? $port : 443;
		if ( '' === $host || strlen( $host ) > 253 || ! preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host ) ) {
			return 0;
		}
		$key  = 'orc_ssl_' . substr( md5( $host . ':' . $port ), 0, 12 );
		$kept = get_transient( $key );
		if ( is_array( $kept ) && isset( $kept['to'] ) ) {
			return (int) $kept['to'];
		}
		$to = 0;
		if ( function_exists( 'openssl_x509_parse' ) && function_exists( 'stream_socket_client' ) ) {
			$ctx   = stream_context_create(
				array(
					'ssl' => array(
						'capture_peer_cert' => true,
						'verify_peer'       => false,
						'verify_peer_name'  => false,
						'allow_self_signed' => true,
						'peer_name'         => $host,
						'SNI_enabled'       => true,
					),
				)
			);
			$errno = 0;
			$errs  = '';
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed connection only means «unknown».
			$fp = @stream_socket_client( 'ssl://' . $host . ':' . $port, $errno, $errs, 5, STREAM_CLIENT_CONNECT, $ctx );
			if ( $fp ) {
				$params = stream_context_get_params( $fp );
				fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				$cert = $params['options']['ssl']['peer_certificate'] ?? null;
				$x    = $cert ? openssl_x509_parse( $cert ) : false;
				$to   = is_array( $x ) && ! empty( $x['validTo_time_t'] ) ? (int) $x['validTo_time_t'] : 0;
			}
		}
		set_transient( $key, array( 'to' => $to ), $to ? DAY_IN_SECONDS : 12 * HOUR_IN_SECONDS );
		return $to;
	}

	/**
	 * Entries of the WooCommerce «fatal-errors» log source in the last 24
	 * hours, from the log files (file handler) and the log table (database
	 * handler). Only counted: no message leaves the site.
	 */
	private static function fatal_count(): int {
		$since = time() - DAY_IN_SECONDS;
		$n     = 0;
		if ( defined( 'WC_LOG_DIR' ) && is_dir( WC_LOG_DIR ) ) {
			foreach ( (array) glob( trailingslashit( WC_LOG_DIR ) . 'fatal-errors-*.log' ) as $f ) {
				$f = (string) $f;
				if ( '' === $f || ! is_file( $f ) || (int) filemtime( $f ) < $since ) {
					continue;
				}
				$n += self::fatal_lines( $f, $since );
				if ( $n >= 10000 ) {
					break;
				}
			}
		}
		global $wpdb;
		$table = $wpdb->prefix . 'woocommerce_log';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce's own log table, read only, counted.
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
			$n += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE source = %s AND timestamp >= %s", 'fatal-errors', gmdate( 'Y-m-d H:i:s', $since ) ) );
		}
		return $n;
	}

	/** Entries since $since in one log file (its last 1 MB). */
	private static function fatal_lines( string $file, int $since ): int {
		$size = (int) filesize( $file );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- a local log file, read only.
		$fh = fopen( $file, 'rb' );
		if ( ! $fh ) {
			return 0;
		}
		if ( $size > 1048576 ) {
			fseek( $fh, -1048576, SEEK_END );
			fgets( $fh ); // Skip the cut line.
		}
		$n = 0;
		while ( false !== ( $line = fgets( $fh ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			if ( preg_match( '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:[+-]\d{2}:?\d{2}|Z)?)\s+(CRITICAL|EMERGENCY|ALERT|ERROR)\b/i', $line, $m ) ) {
				$t = strtotime( $m[1] );
				if ( $t && $t >= $since ) {
					++$n;
				}
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $n;
	}

	/** Names of the plugins and themes WordPress paused after a fatal error. */
	private static function paused_extensions(): array {
		$names = array();
		if ( function_exists( 'wp_paused_plugins' ) ) {
			$all = self::plugin_names();
			foreach ( array_keys( (array) wp_paused_plugins()->get_all() ) as $slug ) {
				$names[] = self::plugin_label( (string) $slug, $all );
			}
		}
		if ( function_exists( 'wp_paused_themes' ) ) {
			foreach ( array_keys( (array) wp_paused_themes()->get_all() ) as $slug ) {
				$th      = wp_get_theme( (string) $slug );
				$names[] = $th->exists() ? self::plain( (string) $th->get( 'Name' ) ) : sanitize_key( (string) $slug );
			}
		}
		return array_slice( array_values( array_unique( array_filter( $names ) ) ), 0, 8 );
	}

	/** Installed plugins: file => name. */
	private static function plugin_names(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = array();
		foreach ( (array) get_plugins() as $file => $data ) {
			$out[ (string) $file ] = self::plain( (string) ( $data['Name'] ?? '' ) );
		}
		return $out;
	}

	/** A plugin's name from its file or folder slug. */
	private static function plugin_label( string $key, array $all ): string {
		if ( isset( $all[ $key ] ) && '' !== $all[ $key ] ) {
			return $all[ $key ];
		}
		foreach ( $all as $file => $name ) {
			if ( 0 === strpos( $file, $key . '/' ) && '' !== $name ) {
				return $name;
			}
		}
		return sanitize_key( $key );
	}

	/** Names of a list, joined and cut to the contract's why (≤ 200). */
	private static function names_why( array $names, int $total, string $lang ): string {
		$names = array_values( array_filter( $names ) );
		$s     = implode( ', ', array_slice( $names, 0, 8 ) );
		if ( $total > 8 ) {
			$s .= sprintf( self::t( ' και %d ακόμα', ' and %d more', $lang ), $total - 8 );
		}
		return mb_substr( $s, 0, 200 );
	}

	/** True when a page cache is on (Fast Pages, or another one via WP_CACHE). */
	private static function page_cache(): bool {
		$fp = self::run( 'fast-pages/status', array() );
		if ( is_array( $fp ) && ! empty( $fp['enabled'] ) && ! empty( $fp['ready'] ) ) {
			return true;
		}
		return defined( 'WP_CACHE' ) && WP_CACHE;
	}

	/** WP-Cron events more than $hours past their time. */
	private static function cron_late( int $hours ): int {
		if ( ! function_exists( '_get_cron_array' ) ) {
			return 0;
		}
		$cut  = time() - $hours * HOUR_IN_SECONDS;
		$late = 0;
		foreach ( (array) _get_cron_array() as $ts => $hooks ) {
			if ( (int) $ts >= $cut ) {
				break; // Sorted by time.
			}
			foreach ( (array) $hooks as $events ) {
				$late += count( (array) $events );
			}
		}
		return $late;
	}

	/** Edit link of an order (classic or HPOS screen). */
	private static function order_link( WC_Order $o ): string {
		$u = method_exists( $o, 'get_edit_order_url' ) ? (string) $o->get_edit_order_url() : '';
		return self::link( '' !== $u ? $u : admin_url( 'post.php?post=' . $o->get_id() . '&action=edit' ) );
	}

	/** An admin URL that passes the contract's link rule, or ''. */
	private static function admin( string $path ): string {
		return self::link( admin_url( $path ) );
	}

	/** https:// (http:// only for localhost / 127.0.0.1), ≤ 500, else ''. */
	public static function link( string $u ): string {
		$u = html_entity_decode( trim( $u ), ENT_QUOTES, 'UTF-8' );
		if ( '' === $u || strlen( $u ) > 500 || preg_match( '/[\s<>"\x00-\x1f]/', $u ) ) {
			return '';
		}
		$p = wp_parse_url( $u );
		if ( ! is_array( $p ) || empty( $p['scheme'] ) || empty( $p['host'] ) ) {
			return '';
		}
		$scheme = strtolower( $p['scheme'] );
		$host   = strtolower( $p['host'] );
		if ( 'https' === $scheme ) {
			return $u;
		}
		if ( 'http' === $scheme && in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
			return $u;
		}
		return '';
	}

	/** A contract date (YYYY-MM-DD) or RFC 3339 date-time with offset/Z. */
	public static function valid_due( string $d ): bool {
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) ) {
			return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
		}
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})$/', $d, $m ) ) {
			return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
		}
		return false;
	}

	/** { value, currency? } from an amount or a bare number, or null. */
	private static function amount( $a ): ?array {
		if ( is_int( $a ) || is_float( $a ) ) {
			$a = array( 'value' => $a );
		}
		if ( ! is_array( $a ) || ! isset( $a['value'] ) || ! ( is_int( $a['value'] ) || is_float( $a['value'] ) ) ) {
			return null;
		}
		$v = (float) $a['value'];
		if ( ! is_finite( $v ) || abs( $v ) >= 1e12 ) {
			return null;
		}
		$out = array( 'value' => round( $v, 2 ) );
		if ( isset( $a['currency'] ) && is_string( $a['currency'] ) && preg_match( '/^[A-Z]{3}$/', $a['currency'] ) ) {
			$out['currency'] = $a['currency'];
		}
		return $out;
	}

	/** An amount in the shop's currency. */
	private static function money_amount( float $v ): array {
		$a   = array( 'value' => round( $v, 2 ) );
		$cur = self::currency();
		if ( '' !== $cur ) {
			$a['currency'] = $cur;
		}
		return $a;
	}

	/** One stat line of a stat widget. */
	private static function stat( string $label, $value, string $currency = '' ): array {
		$s = array(
			'label' => mb_substr( $label, 0, 40 ),
			'value' => is_string( $value ) ? mb_substr( self::plain( $value ), 0, 24 ) : ( is_float( $value ) ? round( $value, 2 ) : (int) $value ),
		);
		if ( '' !== $currency && ! is_string( $value ) ) {
			$s['currency'] = $currency;
		}
		return $s;
	}

	/** The shop's ISO 4217 currency, or ''. */
	private static function currency(): string {
		$c = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
		return preg_match( '/^[A-Z]{3}$/', $c ) ? $c : '';
	}

	/** Plain text: no tags, no entities, no control characters, one line. */
	private static function plain( string $s ): string {
		$s = wp_strip_all_tags( html_entity_decode( $s, ENT_QUOTES, 'UTF-8' ) );
		$s = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $s );
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $s ) );
	}

	/**
	 * Forgets the kept copies (after the settings change). delete_transient()
	 * also reaches a persistent object cache, which ORC_Data::flush()'s
	 * options query does not.
	 */
	public static function forget(): void {
		foreach ( array( 'a', 'w' ) as $w ) {
			foreach ( array( 'el', 'en' ) as $l ) {
				foreach ( array( 'o', 'm' ) as $who ) {
					delete_transient( self::key( $w . '_' . $l, $who ) );
				}
			}
		}
	}

	/**
	 * Who may see a copy: 'o' for a user who can manage_options, 'm' for a
	 * shop manager. Some sources (backups, page cache) answer only the
	 * first, so the two never share a copy (1.10.2).
	 */
	public static function viewer(): string {
		return current_user_can( 'manage_options' ) ? 'o' : 'm';
	}

	/** Transient name; the settings' hash makes a changed rule a new copy. */
	private static function key( string $what, ?string $who = null ): string {
		$s = ORC_Settings::get();
		$p = array( $s['od_areas'], $s['pn_rules'] );
		foreach ( array_keys( self::rules() ) as $r ) {
			$p[] = isset( $s[ 'pn_' . $r ] ) ? $s[ 'pn_' . $r ] : null;
		}
		return ORC_Data::CACHE . 'pn_' . $what . '_' . ( $who ?? self::viewer() ) . '_' . substr( md5( (string) wp_json_encode( $p ) ), 0, 10 );
	}

	/** 5-minute copy (fresh = skip a copy older than 60 s), as the digest. */
	private static function cached( string $what, bool $fresh, callable $build ) {
		$key  = self::key( $what );
		$hold = get_transient( $key );
		if ( is_array( $hold ) && isset( $hold['t'] ) && array_key_exists( 'v', $hold ) ) {
			$age = time() - (int) $hold['t'];
			if ( ! $fresh || $age < ORC_Data::FRESH ) {
				return $hold['v'];
			}
		}
		$v = $build();
		set_transient(
			$key,
			array(
				't' => time(),
				'v' => $v,
			),
			ORC_Data::TTL
		);
		return $v;
	}
}
