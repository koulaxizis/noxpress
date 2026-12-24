<?php
/**
 * SBR_Scope — scoped write windows (1.17.0).
 *
 * A scope is a short list of permissions from a fixed catalog. A range of
 * the schedule (SBR_Schedule) can carry one: while that range keeps the
 * window open, every write call, whoever makes it, must fit the scope.
 * Every Claude routine reaches the site through the same connection, so
 * the site cannot tell routines apart: the scope is bound to the time
 * range, not to the caller.
 *
 *  sbr_scopes (autoload, read by every write check)
 *    id => array(
 *      name        up to 60 characters
 *      perms       subset of PERMS (products, orders, coupons, content,
 *                  media, cache)
 *      abilities   exact ability names ability_run may run (write class;
 *                  destructive abilities never run in a scope)
 *      options     exact option names option_set may write (SBR_Guard's
 *                  refusals still apply)
 *      delete      DELETE and force=true allowed (off by default)
 *      max         writes per opening of the range (1–2000, default 300)
 *      status      pending | approved
 *      hash        sha256 of the permissions when they were approved: a
 *                  scope counts as approved only while it matches, so any
 *                  change of the permissions needs a new approval
 *      approved_by, approved_at, created, source (admin | claude), note,
 *      range       a range proposed with the scope: days (ISO 1–7), from,
 *                  to ('HH:MM'); WP admin adds it when it approves
 *      expires     pending proposals from Claude end after 14 days
 *    )
 *  sbr_scope_state (autoload)
 *    start, id    the range and scope the counters belong to
 *    writes       write calls let through in this opening
 *    denied       calls refused by the scope in this opening
 *
 * What applies now (current()): a window opened by hand is always full
 * (the site's level). A range without a scope, or whose scope is missing
 * or not approved, is full too, as before 1.17.0 (Chris, Q5). Only a
 * range with an approved scope is narrowed.
 *
 * On a mismatch the call is refused (code window_scope) and logged; the
 * third refusal in one opening pauses the range for the rest of it, like
 * «Close now», and the owner gets an e-mail (and the app a closed window).
 *
 * Approving can only narrow what the site allows: an approved scope
 * narrows ranges that were full, and a rejected proposal was never in
 * force. That is why the Hub (and its phone app) may approve or reject;
 * only WP admin adds the proposed range to the schedule, because a new
 * range opens the window at a new time.
 *
 * Every option name starts with sbr_, so no Site Bridge tool changes it
 * (SBR_Guard::blocked_option).
 */

defined( 'ABSPATH' ) || exit;

final class SBR_Scope {

	const OPTION = 'sbr_scopes';
	const STATE  = 'sbr_scope_state';

	const PERMS = array( 'products', 'orders', 'coupons', 'content', 'media', 'cache' );

	const MAX_SCOPES   = 20;
	const MAX_PENDING  = 10;
	const MAX_NAMES    = 20;
	const MAX_WRITES   = 2000;
	const DEF_WRITES   = 300;
	const TRIP         = 3;
	const PROPOSAL_TTL = 14 * DAY_IN_SECONDS;

	/** Tools that are always allowed inside a scope (they only close or read). */
	const ALWAYS = array( 'write_window_close' );

	/** Per-request cache. */
	private static $cache = null;

	/* =====================================================================
	 * Store
	 * =================================================================== */

	/** id => scope, expired proposals left out. */
	public static function all(): array {
		if ( null === self::$cache ) {
			$raw = get_option( self::OPTION, array() );
			$out = array();
			foreach ( is_array( $raw ) ? $raw : array() as $id => $s ) {
				if ( ! self::valid_id( (string) $id ) || ! is_array( $s ) ) {
					continue;
				}
				$s = self::clean( $s );
				if ( 'pending' === $s['status'] && $s['expires'] && $s['expires'] < time() ) {
					continue;
				}
				$out[ (string) $id ] = $s;
			}
			self::$cache = $out;
		}
		return self::$cache;
	}

	public static function get( string $id ): ?array {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	private static function put( array $all ): void {
		update_option( self::OPTION, $all, true );
		self::$cache = $all;
	}

	public static function flush(): void {
		self::$cache = null;
	}

	public static function valid_id( string $id ): bool {
		return 1 === preg_match( '/^sc_[a-f0-9]{8}$/', $id );
	}

	private static function new_id( array $all ): string {
		do {
			$id = 'sc_' . bin2hex( random_bytes( 4 ) );
		} while ( isset( $all[ $id ] ) );
		return $id;
	}

	/**
	 * Strict validation of one scope (Bible §11). Unknown keys are dropped.
	 *
	 * @param array $raw Raw values.
	 */
	public static function clean( array $raw ): array {
		$perms = array();
		foreach ( (array) ( $raw['perms'] ?? array() ) as $p ) {
			if ( is_string( $p ) && in_array( $p, self::PERMS, true ) ) {
				$perms[ $p ] = true;
			}
		}
		$perms = array_keys( $perms );
		sort( $perms );

		$name = isset( $raw['name'] ) && is_scalar( $raw['name'] ) ? sanitize_text_field( (string) $raw['name'] ) : '';
		$name = '' === $name ? 'Scope' : mb_substr( $name, 0, 60 );
		$note = isset( $raw['note'] ) && is_scalar( $raw['note'] ) ? mb_substr( sanitize_textarea_field( (string) $raw['note'] ), 0, 300 ) : '';

		$max = isset( $raw['max'] ) && is_numeric( $raw['max'] ) ? (int) $raw['max'] : self::DEF_WRITES;

		return array(
			'name'        => $name,
			'perms'       => $perms,
			'abilities'   => self::names( $raw['abilities'] ?? array(), '#^[a-z0-9-]+/[a-z0-9-]+$#' ),
			'options'     => self::names( $raw['options'] ?? array(), '/^[\x21-\x7E]{1,191}$/' ),
			'delete'      => ! empty( $raw['delete'] ),
			'max'         => min( self::MAX_WRITES, max( 1, $max ) ),
			'status'      => isset( $raw['status'] ) && 'approved' === $raw['status'] ? 'approved' : 'pending',
			'hash'        => isset( $raw['hash'] ) && is_string( $raw['hash'] ) && preg_match( '/^[a-f0-9]{64}$/', $raw['hash'] ) ? $raw['hash'] : '',
			'approved_by' => isset( $raw['approved_by'] ) && is_scalar( $raw['approved_by'] ) ? mb_substr( sanitize_text_field( (string) $raw['approved_by'] ), 0, 80 ) : '',
			'approved_at' => isset( $raw['approved_at'] ) ? max( 0, (int) $raw['approved_at'] ) : 0,
			'created'     => isset( $raw['created'] ) ? max( 0, (int) $raw['created'] ) : 0,
			'source'      => isset( $raw['source'] ) && 'claude' === $raw['source'] ? 'claude' : 'admin',
			'note'        => $note,
			'range'       => self::range( $raw['range'] ?? null ),
			'expires'     => isset( $raw['expires'] ) ? max( 0, (int) $raw['expires'] ) : 0,
		);
	}

	/** A list of exact names: one per line or an array, deduplicated, at most MAX_NAMES. */
	private static function names( $raw, string $re ): array {
		$list = is_array( $raw ) ? $raw : preg_split( '/[\s,]+/', is_scalar( $raw ) ? (string) $raw : '' );
		$out  = array();
		foreach ( (array) $list as $n ) {
			$n = is_scalar( $n ) ? trim( (string) $n ) : '';
			if ( '' !== $n && 1 === preg_match( $re, $n ) ) {
				$out[ $n ] = true;
			}
		}
		$out = array_keys( $out );
		sort( $out );
		return array_slice( $out, 0, self::MAX_NAMES );
	}

	/** A proposed range: days (ISO weekdays), from, to; or null. */
	private static function range( $raw ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$days = array();
		foreach ( (array) ( $raw['days'] ?? array() ) as $d ) {
			if ( is_numeric( $d ) && (int) $d >= 1 && (int) $d <= 7 ) {
				$days[ (int) $d ] = true;
			}
		}
		$days = array_keys( $days );
		sort( $days );
		$from = isset( $raw['from'] ) && is_string( $raw['from'] ) ? trim( $raw['from'] ) : '';
		$to   = isset( $raw['to'] ) && is_string( $raw['to'] ) ? trim( $raw['to'] ) : '';
		if ( ! $days || ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $from ) || ! preg_match( '/^([01]\d|2[0-4]):[0-5]\d$/', $to ) || $from === $to || '24:00' < $to ) {
			return null;
		}
		return array(
			'days' => $days,
			'from' => $from,
			'to'   => $to,
		);
	}

	/** sha256 of what the scope allows (name, note and dates left out). */
	public static function hash( array $s ): string {
		return hash(
			'sha256',
			(string) wp_json_encode(
				array(
					'perms'     => $s['perms'],
					'abilities' => $s['abilities'],
					'options'   => $s['options'],
					'delete'    => (bool) $s['delete'],
					'max'       => (int) $s['max'],
				)
			)
		);
	}

	/** Approved, and its permissions are still the approved ones. */
	public static function approved( array $s ): bool {
		return 'approved' === $s['status'] && '' !== $s['hash'] && hash_equals( $s['hash'], self::hash( $s ) );
	}

	/** Pending proposals and scopes, oldest first. */
	public static function pending(): array {
		return array_filter(
			self::all(),
			static function ( $s ) {
				return ! self::approved( $s );
			}
		);
	}

	/* =====================================================================
	 * Changes (WP admin, the Hub, the proposal tool)
	 * =================================================================== */

	/**
	 * WP admin: add (id '') or change a scope. A change of the permissions
	 * makes it pending again; $approve approves it in the same step.
	 *
	 * @return string|WP_Error The scope id.
	 */
	public static function save( string $id, array $raw, bool $approve, string $who ) {
		$all = self::all();
		if ( '' === $id ) {
			if ( count( $all ) >= self::MAX_SCOPES ) {
				return new WP_Error( 'sbr_scope', 'Too many scopes.' );
			}
			$id = self::new_id( $all );
			$old = null;
		} elseif ( ! isset( $all[ $id ] ) ) {
			return new WP_Error( 'sbr_scope', 'Unknown scope.' );
		} else {
			$old = $all[ $id ];
		}
		$new = self::clean(
			array_merge(
				$old ? $old : array(
					'created' => time(),
					'source'  => 'admin',
				),
				array(
					'name'      => $raw['name'] ?? '',
					'perms'     => $raw['perms'] ?? array(),
					'abilities' => $raw['abilities'] ?? array(),
					'options'   => $raw['options'] ?? array(),
					'delete'    => ! empty( $raw['delete'] ),
					'max'       => $raw['max'] ?? self::DEF_WRITES,
				)
			)
		);
		if ( $old && self::hash( $new ) !== self::hash( $old ) ) {
			$new['status'] = 'pending';
			$new['hash']   = '';
		}
		if ( $approve ) {
			$new = self::approve_row( $new, $who );
		}
		$new['expires'] = 'admin' === $new['source'] || self::approved( $new ) ? 0 : $new['expires'];
		$all[ $id ]     = $new;
		self::put( $all );
		self::event( $old ? 'scope_saved' : 'scope_added', 'admin', $id, $new, array( 'who' => $who ) );
		if ( $approve ) {
			self::event( 'scope_approved', 'admin', $id, $new, array( 'who' => $who ) );
		}
		return $id;
	}

	private static function approve_row( array $s, string $who ): array {
		$s['status']      = 'approved';
		$s['hash']        = self::hash( $s );
		$s['approved_by'] = $who;
		$s['approved_at'] = time();
		$s['expires']     = 0;
		return $s;
	}

	/**
	 * Approve a pending scope.
	 *
	 * @param string $source admin | hub (also the app, through the Hub).
	 * @param bool   $add    Also add the proposed range to the schedule (WP admin only).
	 * @return array|WP_Error array( 'range' => added | attached | exists | dropped | none ).
	 */
	public static function approve( string $id, string $source, string $who, bool $add = false ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return new WP_Error( 'sbr_scope', 'Unknown scope.' );
		}
		if ( self::approved( $all[ $id ] ) ) {
			return array( 'range' => 'none' );
		}
		$s          = self::approve_row( $all[ $id ], $who );
		$all[ $id ] = $s;
		self::put( $all );
		$range = $s['range'] ? SBR_Schedule::attach_scope( $id, $s['range'], 'admin' === $source && $add ) : 'none';
		self::event( 'scope_approved', $source, $id, $s, array( 'who' => $who, 'range' => $range ) );
		return array( 'range' => $range );
	}

	/**
	 * Reject (delete) a scope. From the Hub only a pending one: an approved
	 * scope narrows its ranges, and removing it would widen them.
	 *
	 * @return true|WP_Error
	 */
	public static function remove( string $id, string $source, string $who ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return new WP_Error( 'sbr_scope', 'Unknown scope.' );
		}
		$s = $all[ $id ];
		if ( 'admin' !== $source && self::approved( $s ) ) {
			return new WP_Error( 'sbr_scope', 'An approved scope is removed only in WP admin.' );
		}
		unset( $all[ $id ] );
		self::put( $all );
		SBR_Schedule::detach_scope( $id );
		self::event( self::approved( $s ) ? 'scope_deleted' : 'scope_rejected', $source, $id, $s, array( 'who' => $who ) );
		return true;
	}

	/**
	 * The window_scope_propose tool: a pending proposal, nothing in force.
	 *
	 * @param array $a Tool arguments.
	 * @return array|WP_Error
	 */
	public static function propose( array $a ) {
		$all     = self::all();
		$pending = 0;
		foreach ( $all as $s ) {
			$pending += 'claude' === $s['source'] && ! self::approved( $s ) ? 1 : 0;
		}
		if ( $pending >= self::MAX_PENDING ) {
			return new WP_Error( 'sbr_scope', 'There are already ' . self::MAX_PENDING . ' proposals waiting for the owner. Ask the owner to approve or reject them first.' );
		}
		if ( count( $all ) >= self::MAX_SCOPES ) {
			return new WP_Error( 'sbr_scope', 'This site already has ' . self::MAX_SCOPES . ' scopes.' );
		}
		if ( ! SBR_Store::hit( 'scope_propose', DAY_IN_SECONDS, 10 ) ) {
			return new WP_Error( 'sbr_rate', 'At most 10 scope proposals a day.' );
		}
		$s = self::clean(
			array(
				'name'      => $a['name'] ?? '',
				'perms'     => $a['perms'] ?? array(),
				'abilities' => $a['abilities'] ?? array(),
				'options'   => $a['options'] ?? array(),
				'delete'    => ! empty( $a['delete'] ) && 'false' !== $a['delete'],
				'max'       => $a['max_writes'] ?? self::DEF_WRITES,
				'note'      => $a['note'] ?? '',
				'range'     => $a['range'] ?? null,
				'source'    => 'claude',
				'status'    => 'pending',
				'created'   => time(),
				'expires'   => time() + self::PROPOSAL_TTL,
			)
		);
		if ( ! $s['perms'] && ! $s['abilities'] && ! $s['options'] ) {
			return new WP_Error( 'sbr_args', 'A scope needs at least one permission, ability or option.' );
		}
		$id         = self::new_id( $all );
		$all[ $id ] = $s;
		self::put( $all );
		self::event( 'scope_proposed', 'proposal', $id, $s, array() );
		return array(
			'id'       => $id,
			'status'   => 'pending',
			'scope'    => self::describe( $s ),
			'expires'  => gmdate( 'c', $s['expires'] ),
			'next'     => 'Nothing is in force yet. The owner approves or rejects it in WP admin → Noxpress → Site Bridge → Access, or in the Site Bridge app. Until then the range opens as before (full).',
		);
	}

	/* =====================================================================
	 * What applies now
	 * =================================================================== */

	/**
	 * The scope that narrows the window now, or null when the window is
	 * full (opened by hand, a range without an approved scope, or closed).
	 *
	 * @return array|null The scope plus id, start and end of the range.
	 */
	public static function current(): ?array {
		if ( SBR_Settings::manual_until() ) {
			return null;
		}
		$cur = self::range_now();
		if ( ! $cur || '' === $cur[2] ) {
			return null;
		}
		$s = self::get( $cur[2] );
		if ( ! $s || ! self::approved( $s ) ) {
			return null;
		}
		return $s + array(
			'id'    => $cur[2],
			'start' => (int) $cur[0],
			'end'   => (int) $cur[1],
		);
	}

	/** The pending scope of the range that keeps the window open now, or null. */
	public static function current_pending(): ?array {
		if ( SBR_Settings::manual_until() ) {
			return null;
		}
		$cur = self::range_now();
		if ( ! $cur || '' === $cur[2] ) {
			return null;
		}
		$s = self::get( $cur[2] );
		return $s && ! self::approved( $s ) ? $s + array( 'id' => $cur[2] ) : null;
	}

	/** The open (not paused) range of the schedule now: [ start, end, scope id ], or null. */
	private static function range_now(): ?array {
		if ( ! SBR_Schedule::open_until() ) {
			return null;
		}
		$w = SBR_Schedule::window();
		return null !== $w['cur'] ? $w['cur'] + array( 2 => '' ) : null;
	}

	/* =====================================================================
	 * The check (SBR_Site::check(), write and admin tools only)
	 * =================================================================== */

	/**
	 * null when the call fits the scope in force (or none is), else
	 * array( code, message ). Counts writes and refusals; the TRIP-th
	 * refusal in one opening pauses the range.
	 */
	public static function check( string $tool, string $class, array $args ): ?array {
		if ( in_array( $tool, self::ALWAYS, true ) ) {
			return null;
		}
		$s = self::current();
		if ( ! $s ) {
			return null;
		}
		// The counters are read and written under a database lock, from
		// the database (not the copy loaded at the start of the request),
		// so calls at the same time cannot pass the cap or the trip-wire.
		$lock = self::lock();
		if ( ! $lock ) {
			return array( 'window_scope', 'This write window is busy with other writes right now; try again in a moment.' );
		}
		try {
			return self::check_locked( $tool, $class, $args, $s );
		} finally {
			self::unlock( $lock );
		}
	}

	/** SBR_Scope::check() under the lock. */
	private static function check_locked( string $tool, string $class, array $args, array $s ): ?array {
		$st = self::state_for( $s, true );

		$why = self::mismatch( $tool, $class, $args, $s );
		if ( '' === $why && $st['writes'] >= $s['max'] ) {
			$why = sprintf( 'this opening has used its %d writes', $s['max'] );
		}
		if ( '' !== $why ) {
			++$st['denied'];
			self::set_state( $st );
			$msg = sprintf(
				'This write window (until %1$s, scope "%2$s") allows only: %3$s. Refused: %4$s. Ask the owner to open the window by hand for other work.',
				wp_date( 'H:i', $s['end'] ),
				$s['name'],
				self::describe_line( $s ),
				$why
			);
			if ( $st['denied'] >= self::TRIP ) {
				$paused = SBR_Schedule::pause();
				self::event(
					'scope_trip',
					'schedule',
					$s['id'],
					$s,
					array(
						'paused' => $paused,
						'tool'   => $tool,
						'why'    => $why,
						'count'  => $st['denied'],
					)
				);
				$msg .= sprintf( ' This was refusal %d in this opening, so the window is now closed until %s and the owner was told.', $st['denied'], wp_date( 'H:i', $paused ? $paused : $s['end'] ) );
			}
			return array( 'window_scope', $msg );
		}
		++$st['writes'];
		self::set_state( $st );
		return null;
	}

	/** Why the call does not fit, or '' when it does. */
	public static function mismatch( string $tool, string $class, array $args, array $s ): string {
		if ( 'admin' === $class ) {
			return sprintf( '%s needs the admin level, which no scope allows', 'ability_run' === $tool ? 'a destructive ability' : $tool );
		}
		switch ( $tool ) {
			case 'rest_write':
				$route  = '/' . ltrim( strtolower( SBR_Tools::a_str( $args, 'route' ) ), '/' );
				$method = strtoupper( SBR_Tools::a_str( $args, 'method' ) );
				$perm   = self::route_perm( $route );
				if ( '' === $perm ) {
					return sprintf( 'the route %s belongs to no scope permission', $route );
				}
				if ( ! in_array( $perm, $s['perms'], true ) ) {
					return sprintf( 'the route %1$s needs "%2$s"', $route, $perm );
				}
				if ( ! $s['delete'] && ( 'DELETE' === $method || self::forced( $args ) ) ) {
					return 'deletions are not allowed in this scope';
				}
				return '';
			case 'media_upload_from_url':
				if ( ! in_array( 'media', $s['perms'], true ) ) {
					return 'uploads need "media"';
				}
				$post = SBR_Tools::a_int( $args, 'post_id', 0, 0, PHP_INT_MAX );
				if ( $post ) {
					$perm = in_array( get_post_type( $post ), array( 'product', 'product_variation' ), true ) ? 'products' : 'content';
					if ( ! in_array( $perm, $s['perms'], true ) ) {
						return sprintf( 'attaching to post %1$d needs "%2$s"', $post, $perm );
					}
				}
				return '';
			case 'option_set':
				$name = SBR_Tools::a_str( $args, 'name' );
				return in_array( $name, $s['options'], true ) ? '' : sprintf( 'the option %s is not in this scope', $name );
			case 'ability_run':
				$name = SBR_Tools::a_str( $args, 'name' );
				return in_array( $name, $s['abilities'], true ) ? '' : sprintf( 'the ability %s is not in this scope', $name );
			case 'cache_flush':
				return in_array( 'cache', $s['perms'], true ) ? '' : 'flushing caches needs "cache"';
		}
		return sprintf( 'the tool %s is not allowed in a scope', $tool );
	}

	/**
	 * The permission a rest_write route needs, or '' for none. The route
	 * is also checked by SBR_Guard::blocked_route() when the tool runs.
	 */
	public static function route_perm( string $route ): string {
		$route = untrailingslashit( $route );
		if ( false !== strpos( $route, '..' ) || false !== strpos( $route, '//' ) || 1 !== preg_match( '#^[a-z0-9/_\-.]+$#', $route ) ) {
			return '';
		}
		// Batch routes are refused when the tool runs; no scope counts them.
		if ( preg_match( '#/batch(/|$)#', $route ) ) {
			return '';
		}
		if ( preg_match( '#^/wc/v[1-3]/(products|orders|coupons)(/|$)#', $route, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '#^/wp/v2/media(/|$)#', $route ) ) {
			return 'media';
		}
		if ( preg_match( '#^/wp/v2/([a-z0-9_\-.]+)(/|$)#', $route, $m ) ) {
			if ( in_array( $m[1], self::product_bases(), true ) ) {
				return 'products';
			}
			// Only what the owner is shown as «content»: posts, pages,
			// terms, comments and menus. Templates, widgets and other
			// post types belong to no permission.
			return in_array( $m[1], self::content_bases(), true ) ? 'content' : '';
		}
		return '';
	}

	/** REST bases of «content»: posts, pages, public terms, comments, menus. */
	private static function content_bases(): array {
		$out = array( 'posts', 'pages', 'comments', 'menus', 'menu-items', 'navigation', 'blocks', 'categories', 'tags' );
		$skip = self::product_bases();
		foreach ( get_taxonomies( array( 'public' => true, 'show_in_rest' => true ), 'objects' ) as $tx ) {
			$b = strtolower( is_string( $tx->rest_base ) && '' !== $tx->rest_base ? $tx->rest_base : $tx->name );
			if ( ! in_array( $b, $skip, true ) ) {
				$out[] = $b;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** REST bases of the product post types and their taxonomies. */
	private static function product_bases(): array {
		$out = array( 'product', 'product_variation', 'product_cat', 'product_tag', 'product_brand', 'product_shipping_class' );
		foreach ( array( 'product', 'product_variation' ) as $pt ) {
			$o = get_post_type_object( $pt );
			if ( $o && is_string( $o->rest_base ) && '' !== $o->rest_base ) {
				$out[] = strtolower( $o->rest_base );
			}
			foreach ( get_object_taxonomies( $pt, 'objects' ) as $tx ) {
				$out[] = strtolower( is_string( $tx->rest_base ) && '' !== $tx->rest_base ? $tx->rest_base : $tx->name );
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function forced( array $args ): bool {
		foreach ( array( 'query', 'body' ) as $k ) {
			if ( isset( $args[ $k ] ) && is_array( $args[ $k ] ) && array_key_exists( 'force', $args[ $k ] ) ) {
				$v = $args[ $k ]['force'];
				if ( ! in_array( $v, array( false, 0, '0', 'false', '', null ), true ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/* =====================================================================
	 * Counters
	 * =================================================================== */

	private static function state_for( array $s, bool $fresh = false ): array {
		if ( $fresh ) {
			wp_cache_delete( self::STATE, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		$raw = get_option( self::STATE, array() );
		$raw = is_array( $raw ) ? $raw : array();
		if ( (int) ( $raw['start'] ?? 0 ) !== $s['start'] || (string) ( $raw['id'] ?? '' ) !== $s['id'] ) {
			$raw = array();
		}
		return array(
			'start'  => $s['start'],
			'id'     => $s['id'],
			'writes' => max( 0, (int) ( $raw['writes'] ?? 0 ) ),
			'denied' => max( 0, (int) ( $raw['denied'] ?? 0 ) ),
		);
	}

	private static function set_state( array $st ): void {
		update_option( self::STATE, $st, false );
	}

	/** The name of the database lock that is held, or '' when none was got. */
	private static function lock(): string {
		global $wpdb;
		$name = substr( 'sbr_scope_' . md5( $wpdb->options ), 0, 64 );
		$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return '1' === (string) $got ? $name : '';
	}

	private static function unlock( string $name ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Writes left in this opening of the scope in force, or null. */
	public static function writes_left( array $s ): int {
		return max( 0, $s['max'] - self::state_for( $s )['writes'] );
	}

	/* =====================================================================
	 * Labels, status and events
	 * =================================================================== */

	/** For tools, the Hub and the app (English). */
	public static function describe( array $s ): array {
		return array(
			'name'       => $s['name'],
			'perms'      => $s['perms'],
			'abilities'  => $s['abilities'],
			'options'    => $s['options'],
			'delete'     => $s['delete'],
			'max_writes' => $s['max'],
			'range'      => $s['range'],
			'note'       => $s['note'],
			'source'     => $s['source'],
			'status'     => self::approved( $s ) ? 'approved' : 'pending',
		);
	}

	/** «products, media, ability book-feed/import, no deletions, 300 writes». */
	public static function describe_line( array $s ): string {
		$parts = $s['perms'];
		foreach ( $s['abilities'] as $a ) {
			$parts[] = 'ability ' . $a;
		}
		foreach ( $s['options'] as $o ) {
			$parts[] = 'option ' . $o;
		}
		$parts[] = $s['delete'] ? 'deletions allowed' : 'no deletions';
		$parts[] = $s['max'] . ' writes per opening';
		return implode( ', ', $parts );
	}

	/** SBR_Site::status(): the scope in force, the pending one, the proposals. */
	public static function status(): array {
		$cur  = self::current();
		$pend = self::current_pending();
		$reqs = array();
		foreach ( self::pending() as $id => $s ) {
			$reqs[] = array( 'id' => $id ) + self::describe( $s ) + array(
				'created' => $s['created'],
				'expires' => $s['expires'],
			);
		}
		return array(
			'scope'          => $cur ? array(
				'id'          => $cur['id'],
				'until'       => $cur['end'],
				'writes_left' => self::writes_left( $cur ),
			) + self::describe( $cur ) : null,
			'scope_pending'  => $pend ? $pend['name'] : '',
			'scope_requests' => array_slice( $reqs, 0, self::MAX_PENDING ),
		);
	}

	/**
	 * Log row and e-mail for a change of a scope.
	 *
	 * @param string $event  scope_added, scope_saved, scope_approved, scope_rejected, scope_deleted, scope_proposed, scope_trip.
	 * @param string $source A key of SBR_Notify::SOURCES.
	 */
	private static function event( string $event, string $source, string $id, array $s, array $data ): void {
		SBR_Notify::change(
			$event,
			$source,
			$data + array(
				'scope_id'   => $id,
				'scope_name' => $s['name'],
				'scope_line' => self::describe_line( $s ),
				'scope_note' => $s['note'],
				'scope_rng'  => $s['range'] ? implode( ',', $s['range']['days'] ) . ' ' . $s['range']['from'] . '–' . $s['range']['to'] : '',
			)
		);
	}
}
