<?php
/**
 * CKC_Abilities — Cookie Choices in the WordPress Abilities API (6.9+), for
 * Site Bridge's ability_run, with the capability of the settings page
 * (manage_options):
 *
 *  cookie-choices/status  read-only: mode, which banner visitors see (ours,
 *                         another plugin's, none), the policy version, the
 *                         size of the list, what is held back and the
 *                         consent counts of the last 30 days. No consent
 *                         code, no row of the log.
 */

defined( 'ABSPATH' ) || exit;

final class CKC_Abilities {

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
			'cookie-choices/status',
			array(
				'label'               => 'Cookie Choices: status',
				'description'         => 'Read-only. mode: off | test (only administrators see the banner) | live. banner: ours | other (another consent plugin, named in other_banner) | none. needs_banner: the list has a cookie or service that needs consent. healthy: needs_banner is false or a banner is shown. policy_version. services, cookies (counts, the suite\'s and the WP Consent API\'s included), held_scripts / held_iframes (number of URL patterns), gcm (Google Consent Mode: off | basic | advanced), log (on / off), consents_30d: total, all (accept all), none (reject all), custom, log_rows. Changes nothing.',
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
		return current_user_can( Cookie_Choices::CAP );
	}

	public static function status( $in = null ): array {
		$s     = CKC_Settings::get();
		$state = Cookie_Choices::banner_state();
		$needs = Cookie_Choices::needs_banner();
		$rules = CKC_Block::rules();
		$log   = array();
		try {
			$log = CKC_Log::counts( 30 );
		} catch ( \Throwable $e ) {
			$log = array();
		}
		return array(
			'version'        => CKC_VERSION,
			'mode'           => $s['mode'],
			'banner'         => $state,
			'other_banner'   => Cookie_Choices::other_cmp(),
			'needs_banner'   => $needs,
			'healthy'        => ! $needs || 'none' !== $state,
			'policy_version' => $s['policy'],
			'services'       => count( CKC_List::services() ),
			'cookies'        => count( CKC_List::cookies() ),
			'held_scripts'   => count( $rules['scripts'] ),
			'held_iframes'   => count( $rules['frames'] ),
			'gcm'            => $s['gcm'],
			'log'            => $s['log'],
			'consents_30d'   => $log,
		);
	}
}
