<?php
/**
 * SAL_Abilities — Site Alerts in the WordPress Abilities API (6.9+), for
 * Site Bridge's ability_run, with the capability of the settings page
 * (manage_options):
 *
 *  site-alerts/status  read-only: mode, last run and how old it is, whether
 *                      the last alert email was accepted, the last time any
 *                      email of the site failed, and every check with its
 *                      state. No recipient address. This is the outside
 *                      «dead-man switch»: a weekly reader that finds the run
 *                      older than a day, or mail failing, knows that the
 *                      site cannot warn by itself.
 */

defined( 'ABSPATH' ) || exit;

final class SAL_Abilities {

	const CAT = 'noxpress';

	public static function init(): void {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/** The shared "noxpress" category, once for every Noxpress plugin. */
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
		wp_register_ability(
			'site-alerts/status',
			array(
				'label'               => 'Site Alerts: status',
				'description'         => 'Read-only. mode: off | test (checks run, no alert email) | live. last_run (ISO 8601, site time zone), hours_since_run, run_by (cron | admin | manual), run_late (true when the last run is older than 2 hours: WP-Cron may have stopped). last_mail_ok: last alert or test email accepted by wp_mail(); last_mail_failure: last time any email of the site failed, with its error code. healthy: mode is live, the last run is under 26 hours old and no email failed after the last good one. checks: id, label, state (ok | alert | na = cannot tell), since, detail (counts only, no personal data), sent (when its alert email went out). open_alerts: number of checks in alert. Changes nothing.',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'execute_callback'    => array( __CLASS__, 'status' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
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

	public static function allowed(): bool {
		return current_user_can( Site_Alerts::CAP );
	}

	private static function iso( int $t ): string {
		return $t > 0 ? wp_date( 'c', $t ) : '';
	}

	public static function status( $in = null ): array {
		$s    = SAL_Settings::get();
		$st   = SAL_Engine::state();
		$now  = time();
		$run  = (int) $st['run']['t'];
		$ok   = (int) $st['mail']['ok'];
		$fail = (int) $st['mail']['fail'];

		$checks = array();
		$open   = 0;
		foreach ( $st['checks'] as $id => $c ) {
			if ( ! is_array( $c ) ) {
				continue;
			}
			$open    += 'alert' === ( $c['state'] ?? '' ) ? 1 : 0;
			$checks[] = array(
				'id'     => (string) $id,
				'label'  => (string) ( $c['label'] ?? $id ),
				'state'  => (string) ( $c['state'] ?? 'na' ),
				'since'  => self::iso( (int) ( $c['since'] ?? 0 ) ),
				'detail' => (string) ( $c['detail'] ?? '' ),
				'sent'   => self::iso( (int) ( $c['sent'] ?? 0 ) ),
			);
		}

		return array(
			'version'           => SAL_VERSION,
			'mode'              => $s['mode'],
			'last_run'          => self::iso( $run ),
			'hours_since_run'   => $run > 0 ? round( ( $now - $run ) / HOUR_IN_SECONDS, 1 ) : null,
			'run_by'            => $st['run']['by'],
			'run_late'          => SAL_Engine::late( $st ),
			'last_mail_ok'      => self::iso( $ok ),
			'last_mail_failure' => self::iso( $fail ),
			'mail_error_code'   => $fail > 0 ? $st['mail']['code'] : '',
			'healthy'           => 'live' === $s['mode'] && $run > $now - 26 * HOUR_IN_SECONDS && $fail <= $ok,
			'open_alerts'       => $open,
			'checks'            => $checks,
		);
	}
}
