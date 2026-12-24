<?php
/**
 * SBR_Notify — an e-mail for every change of the write window (1.12.0).
 *
 * Sent by the site whose window changed, to its admin e-mail, when the
 * Access setting «E-mail for every change of the write window» is on (on
 * by default). Changes:
 *  - open            opened by hand (WP admin, Hub, app or Claude)
 *  - close           closed by hand; inside a stretch of the schedule it
 *                    is a pause until the stretch ends
 *  - schedule_open   a stretch of the schedule started (cron)
 *  - schedule_close  a stretch of the schedule ended (cron)
 *  - schedule_saved  the schedule was changed (old → new)
 *  - scope_*         1.17.0, scoped windows (SBR_Scope): scope_added,
 *                    scope_saved, scope_approved, scope_rejected,
 *                    scope_deleted (WP admin or the Hub/app), scope_proposed
 *                    (Claude, window_scope_propose) and scope_trip (the
 *                    third call outside the scope paused the range)
 *
 * The schedule's own events also go to the log here; opening and closing
 * by hand are logged by their callers, as before. The phone app learns
 * the same changes from the Hub (SBR_App, window state of every site).
 * E-mails are English, like the other Site Bridge mails.
 */

defined( 'ABSPATH' ) || exit;

final class SBR_Notify {

	/** Names of the sources in the e-mails. */
	const SOURCES = array(
		'admin'    => 'WP admin',
		'hub'      => 'the Hub',
		'app'      => 'the Site Bridge app',
		'claude'   => 'Claude (write_window_close)',
		'schedule' => 'the schedule',
		'proposal' => 'Claude (window_scope_propose)',
	);

	/** 1.17.0: scope events are logged and e-mailed even with window_email off. */
	const ALWAYS_MAIL = array( 'scope_proposed', 'scope_trip' );

	/**
	 * One change of the window.
	 *
	 * @param string $event  open, close, schedule_open, schedule_close, schedule_saved, scope_*.
	 * @param string $source A key of SOURCES.
	 * @param array  $data   until, minutes, paused, next, ended, still, who, old, new, scope_*.
	 */
	public static function change( string $event, string $source, array $data = array() ): void {
		if ( 0 === strpos( $event, 'scope_' ) ) {
			SBR_Store::log(
				array(
					'side'    => 'site',
					'client'  => 'schedule' === $source ? 'schedule' : ( 'proposal' === $source ? 'claude' : (string) ( $data['who'] ?? '' ) ),
					'tool'    => 'window_' . $event,
					'class'   => 'scope_proposed' === $event ? 'read' : 'admin',
					'args'    => array_filter(
						array(
							'scope' => (string) ( $data['scope_id'] ?? '' ),
							'name'  => (string) ( $data['scope_name'] ?? '' ),
							'allow' => (string) ( $data['scope_line'] ?? '' ),
							'range' => (string) ( $data['scope_rng'] ?? '' ),
							'tool'  => (string) ( $data['tool'] ?? '' ),
							'why'   => (string) ( $data['why'] ?? '' ),
							'added' => (string) ( $data['range'] ?? '' ),
						)
					),
					'status'  => 'scope_trip' === $event ? 'denied' : 'ok',
					'message' => self::SOURCES[ $source ] ?? $source,
				)
			);
		}
		if ( 0 === strpos( $event, 'schedule_' ) ) {
			SBR_Store::log(
				array(
					'side'    => 'site',
					'client'  => 'schedule' === $source ? 'schedule' : (string) ( $data['who'] ?? '' ),
					'tool'    => 'window_' . $event,
					'class'   => 'admin',
					'args'    => self::log_args( $data ),
					'status'  => 'ok',
					'message' => 'schedule_saved' === $event ? 'WP admin' : 'Schedule',
				)
			);
		}
		if ( ! SBR_Settings::v( 'window_email' ) && ! in_array( $event, self::ALWAYS_MAIL, true ) ) {
			return;
		}
		list( $subject, $lines ) = self::text( $event, $source, $data );
		$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$tz   = wp_timezone_string();
		$body = implode( "\n", $lines ) . "\n\n"
			. sprintf( "Site: %s\nTime: %s (%s)\n", home_url( '/' ), wp_date( 'Y-m-d H:i' ), $tz )
			. ( 'schedule' !== $source && 'schedule_saved' !== $event ? sprintf( "IP: %s\n", Site_Bridge::ip() ? Site_Bridge::ip() : '—' ) : '' )
			. sprintf( "\nAccess and schedule: %s\nHistory: %s\n", admin_url( 'admin.php?page=sbr-settings&tab=access' ), admin_url( 'admin.php?page=sbr-settings&tab=log' ) );
		wp_mail( get_option( 'admin_email' ), sprintf( '[%s] Site Bridge: %s', $name, $subject ), $body );
	}

	/** Subject and body lines. */
	private static function text( string $event, string $source, array $data ): array {
		$by    = self::SOURCES[ $source ] ?? $source;
		$who   = isset( $data['who'] ) && '' !== $data['who'] ? ' (' . $data['who'] . ')' : '';
		$until = (int) ( $data['until'] ?? 0 );
		$next  = (int) ( $data['next'] ?? 0 );
		switch ( $event ) {
			case 'open':
				return array(
					'write window opened until ' . self::t( $until ),
					array(
						'The write window was opened by ' . $by . $who . '.',
						'Open until: ' . self::t( $until, true ),
						'If this was not you, close it now and check the History tab.',
					),
				);
			case 'close':
				$lines = array( 'The write window was closed by ' . $by . $who . '.' );
				if ( ! empty( $data['paused'] ) ) {
					$lines[] = 'The schedule is paused until ' . self::t( (int) $data['paused'], true ) . '.';
				}
				$lines[] = $next ? 'Next scheduled opening: ' . self::t( $next, true ) : 'No scheduled opening.';
				return array( 'write window closed', $lines );
			case 'schedule_open':
				$lines = array(
					'The schedule opened the write window.',
					'Open until: ' . self::t( $until, true ),
				);
				if ( ! empty( $data['scope_line'] ) ) {
					$lines[] = 'Scope: ' . $data['scope_name'] . ' (' . $data['scope_line'] . ')';
				} elseif ( ! empty( $data['scope_name'] ) ) {
					$lines[] = 'Scope: ' . $data['scope_name'] . ' is waiting for approval, so the window is full, as before.';
				}
				$lines[] = 'Close it early in WP admin → Noxpress → Site Bridge → Access, from the Hub or from the app; the next stretch opens as planned.';
				return array( 'write window opened by the schedule until ' . self::t( $until ), $lines );
			case 'schedule_close':
				$lines = array( 'The schedule closed the write window.' );
				if ( ! empty( $data['still'] ) ) {
					$lines[] = 'It stays open until ' . self::t( (int) $data['still'], true ) . ', opened by hand.';
				}
				$lines[] = $next ? 'Next scheduled opening: ' . self::t( $next, true ) : 'No scheduled opening.';
				return array( 'write window closed by the schedule', $lines );
			case 'schedule_saved':
				return array(
					'write window schedule changed',
					array(
						'The schedule of the write window was changed in WP admin' . $who . '.',
						'',
						'Before:',
						(string) ( $data['old'] ?? '' ),
						'',
						'Now:',
						(string) ( $data['new'] ?? '' ),
						'',
						$next ? 'Next scheduled opening: ' . self::t( $next, true ) : 'No scheduled opening.',
					),
				);
		}
		if ( 0 === strpos( $event, 'scope_' ) ) {
			return self::scope_text( $event, $by . $who, $data );
		}
		return array( 'write window changed', array( 'The write window changed.' ) );
	}

	/** 1.17.0: subject and lines of a scope event. */
	private static function scope_text( string $event, string $by, array $data ): array {
		$name  = (string) ( $data['scope_name'] ?? '' );
		$about = array(
			'Scope: ' . $name,
			'Allows: ' . (string) ( $data['scope_line'] ?? '' ),
		);
		if ( ! empty( $data['scope_rng'] ) ) {
			$about[] = 'Proposed range (ISO weekdays, site time): ' . $data['scope_rng'];
		}
		if ( ! empty( $data['scope_note'] ) ) {
			$about[] = 'Note: ' . $data['scope_note'];
		}
		switch ( $event ) {
			case 'scope_proposed':
				return array(
					'Claude proposes a write-window scope: ' . $name,
					array_merge(
						array( 'Claude proposed a scope for a range of the write-window schedule. Nothing is in force until you approve it.', '' ),
						$about,
						array( '', 'Approve or reject it in WP admin → Noxpress → Site Bridge → Access, or in the Site Bridge app. Proposals end after 14 days.' )
					),
				);
			case 'scope_trip':
				return array(
					'write window closed early: calls outside the scope',
					array_merge(
						array(
							sprintf( '%d calls in this opening asked for more than the scope allows, so the range is paused until %s.', (int) ( $data['count'] ?? 0 ), self::t( (int) ( $data['paused'] ?? 0 ), true ) ),
							'Last refused: ' . (string) ( $data['tool'] ?? '' ) . ' (' . (string) ( $data['why'] ?? '' ) . ')',
							'This can be a mistake in a routine or text on the site that tried to steer Claude. Check the History tab.',
							'',
						),
						$about
					),
				);
			case 'scope_approved':
				$range = array(
					'added'    => 'The proposed range was added to the schedule.',
					'attached' => 'The matching range of the schedule now uses this scope.',
					'exists'   => 'The range already used this scope.',
					'dropped'  => 'The proposed range did not fit the schedule (overlap or over 12 hours) and was not added.',
					'missing'  => 'The proposed range is not in the schedule: add it in WP admin → Access.',
				);
				$lines = array_merge( array( 'A write-window scope was approved by ' . $by . '.', '' ), $about );
				if ( isset( $range[ $data['range'] ?? '' ] ) ) {
					$lines[] = '';
					$lines[] = $range[ $data['range'] ];
				}
				return array( 'scope approved: ' . $name, $lines );
			case 'scope_rejected':
				return array( 'scope proposal rejected: ' . $name, array_merge( array( 'A write-window scope proposal was rejected by ' . $by . '.', '' ), $about ) );
			case 'scope_deleted':
				return array( 'scope deleted: ' . $name, array_merge( array( 'A write-window scope was deleted by ' . $by . '. Its ranges are full again.', '' ), $about ) );
			case 'scope_added':
				return array( 'scope added: ' . $name, array_merge( array( 'A write-window scope was added by ' . $by . '. It is in force only once approved.', '' ), $about ) );
			case 'scope_saved':
				return array( 'scope changed: ' . $name, array_merge( array( 'A write-window scope was changed by ' . $by . '. A change of what it allows needs a new approval.', '' ), $about ) );
		}
		return array( 'scope changed', $about );
	}

	/** Site time, «14:00» or «Tue 2026-11-10 14:00». */
	private static function t( int $ts, bool $long = false ): string {
		if ( $ts <= 0 ) {
			return '—';
		}
		return $long ? wp_date( 'D Y-m-d H:i', $ts ) : wp_date( 'H:i', $ts );
	}

	private static function log_args( array $data ): array {
		$out = array();
		foreach ( array( 'until', 'paused', 'next', 'ended', 'still' ) as $k ) {
			if ( ! empty( $data[ $k ] ) ) {
				$out[ $k ] = gmdate( 'c', (int) $data[ $k ] );
			}
		}
		if ( isset( $data['new'] ) ) {
			$out['old'] = (string) ( $data['old'] ?? '' );
			$out['new'] = (string) $data['new'];
		}
		return $out;
	}
}
