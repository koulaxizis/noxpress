<?php
/**
 * HMS_Abilities — Home Sections in the WordPress Abilities API (1.5.0),
 * for an AI or a remote tool that runs abilities (e.g. Site Bridge's
 * ability_run), with the same capability as the settings page
 * (manage_woocommerce):
 *
 *  home-sections/front-assets       status of the page code (read)
 *  home-sections/front-assets-mode  off | test | live (the mode only)
 *
 * No ability reads or writes the code itself: it changes only in the
 * settings page, by a user with unfiltered_html (Bible §11). Registered
 * only on WordPress 6.9+, where the Abilities API exists. Site Bridge
 * adds its own level and write window on top.
 */

defined( 'ABSPATH' ) || exit;

final class HMS_Abilities {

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
		$defs = array(
			'front-assets'      => array(
				'label'       => 'Home Sections: page code status',
				'description' => 'The CSS and JS that Home Sections prints on one page (default: the front page) instead of inline <style> / <script> in its content. mode: off | test (only shop managers see it) | live. page_id / page_url: the page. css_bytes, js_bytes: stored code. imported_blocks: inline blocks copied by the import; imported_left: how many of them the page content still holds (they are left out of the output while the code is on, so nothing runs twice; save the page without them). inline_blocks: all inline <style>/<script> still in the content. inline_handlers: inline onclick= etc. still in the content (a save without unfiltered_html drops them: use <button data-hs-embed="https://…" data-kind="spotify|video|audio" data-title="…" data-target="parent"> for click-to-load players). disabled: HMS_DISABLE is set.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'status' ),
			),
			'front-assets-mode' => array(
				'label'       => 'Home Sections: page code mode',
				'description' => 'Switches the page code on or off: off | test (only shop managers get it, visitors see the page as before) | live (everyone). Changes nothing else; the code itself changes only in the settings page. The page cache is purged. Returns the new status.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'mode' => array(
							'type' => 'string',
							'enum' => HMS_Front_Assets::MODES,
						),
					),
					'required'             => array( 'mode' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'mode' ),
			),
		);
		foreach ( $defs as $name => $d ) {
			wp_register_ability(
				'home-sections/' . $name,
				array(
					'label'               => $d['label'],
					'description'         => $d['description'],
					'category'            => self::CAT,
					'input_schema'        => $d['input'],
					'execute_callback'    => $d['run'],
					'permission_callback' => array( __CLASS__, 'allowed' ),
					'meta'                => array(
						'annotations'  => array(
							'readonly'    => $d['ann'][0],
							'destructive' => $d['ann'][1],
							'idempotent'  => $d['ann'][2],
						),
						'show_in_rest' => false,
					),
				)
			);
		}
	}

	public static function allowed(): bool {
		return current_user_can( HMS_Front_Assets::CAP );
	}

	public static function status( $in = null ): array {
		return HMS_Front_Assets::status();
	}

	/** @return array|WP_Error */
	public static function mode( $in = null ) {
		$mode = is_array( $in ) && isset( $in['mode'] ) && is_string( $in['mode'] ) ? $in['mode'] : '';
		$s    = HMS_Front_Assets::get();
		if ( 'off' !== $mode && '' === $s['css'] && '' === $s['js'] ) {
			return new WP_Error( 'hms_no_code', 'There is no page code yet: import it in the settings page first.' );
		}
		if ( ! HMS_Front_Assets::set_mode( $mode ) ) {
			return new WP_Error( 'hms_bad_mode', 'Unknown mode.' );
		}
		return HMS_Front_Assets::status();
	}
}
