<?php
/**
 * SHN_Abilities — the tracking numbers in the WordPress Abilities API
 * (1.6.0), for a remote tool that runs abilities (e.g. Site Bridge's
 * ability_run), with the capability of the order screen
 * (manage_woocommerce) and the same validation as its box:
 *
 *  shipping-notes/tracking-get  the carrier, numbers and links of an order
 *                               and whether it expects a number (read)
 *  shipping-notes/tracking-set  adds or replaces the typed numbers of an
 *                               order; optionally sends the «Completed
 *                               order» email again (completed orders only)
 *
 * Registered only on WordPress 6.9+, where the Abilities API exists, and
 * only while the tracking part is on (Bible §20: an off module loads no
 * code).
 */

defined( 'ABSPATH' ) || exit;

final class SHN_Abilities {

	const CAT = 'noxpress';

	public static function init(): void {
		if ( 'off' === SHN_Settings::get()['tr_mode'] ) {
			return;
		}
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
		$order_id = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$defs     = array(
			'tracking-get' => array(
				'label'       => 'Shipping Notes: tracking numbers of an order',
				'description' => 'The tracking numbers of an order: the carrier of its shipping method, the numbers typed in the order screen and the BOX NOW voucher numbers, each with its tracking link; the order status and whether it expects a number. Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array( 'order_id' => $order_id ),
					'required'             => array( 'order_id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'get' ),
			),
			'tracking-set' => array(
				'label'       => 'Shipping Notes: set the tracking numbers of an order',
				'description' => 'Saves tracking numbers on an order, validated as in the order screen: numbers = list of { carrier, number } (carrier = a carrier id of the settings, empty = the carrier of the order\'s shipping method; number = letters, digits, - . /, at most 40), at most 5. replace = true replaces the typed numbers (an empty list removes them), false adds to them. resend = true sends the «Completed order» email to the customer again, with the numbers, when the order is completed. Returns what tracking-get returns, and sent.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'order_id' => $order_id,
						'numbers'  => array(
							'type'     => 'array',
							'maxItems' => SHN_Tracking::MAX_ROWS,
							'items'    => array(
								'type'                 => 'object',
								'properties'           => array(
									'carrier' => array( 'type' => 'string' ),
									'number'  => array( 'type' => 'string' ),
								),
								'required'             => array( 'number' ),
								'additionalProperties' => false,
							),
						),
						'replace'  => array( 'type' => 'boolean' ),
						'resend'   => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'order_id', 'numbers' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, false ),
				'run'         => array( __CLASS__, 'set' ),
			),
		);
		foreach ( $defs as $name => $d ) {
			wp_register_ability(
				'shipping-notes/' . $name,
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
		return current_user_can( 'manage_woocommerce' );
	}

	/** @return WC_Order|WP_Error */
	private static function order( $in ) {
		$id    = is_array( $in ) && isset( $in['order_id'] ) && is_numeric( $in['order_id'] ) ? (int) $in['order_id'] : 0;
		$order = $id > 0 ? wc_get_order( $id ) : false;
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) {
			return new WP_Error( 'shn_no_order', 'No such order.' );
		}
		return $order;
	}

	/** @return array|WP_Error */
	public static function get( $in = null ) {
		$order = self::order( $in );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$carriers = SHN_Tracking::carriers();
		$cid      = SHN_Tracking::order_carrier( $order );
		return array(
			'order_id'       => $order->get_id(),
			'order_number'   => (string) $order->get_order_number(),
			'status'         => $order->get_status(),
			'carrier'        => $cid,
			'carrier_name'   => isset( $carriers[ $cid ] ) ? $carriers[ $cid ]['name'] : '',
			'expects_number' => SHN_Tracking::expects_number( $order ),
			'numbers'        => array_map(
				static function ( $r ) {
					return array(
						'carrier' => $r['carrier'],
						'name'    => $r['name'],
						'number'  => $r['number'],
						'url'     => $r['url'],
						'source'  => $r['typed'] ? 'typed' : 'boxnow',
					);
				},
				SHN_Tracking::rows( $order )
			),
			'mode'           => SHN_Settings::get()['tr_mode'],
		);
	}

	/** @return array|WP_Error */
	public static function set( $in = null ) {
		$order = self::order( $in );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$in   = is_array( $in ) ? $in : array();
		$new  = isset( $in['numbers'] ) && is_array( $in['numbers'] ) ? $in['numbers'] : array();
		$rows = empty( $in['replace'] ) ? array_merge( SHN_Tracking::typed( $order ), $new ) : $new;
		SHN_Tracking::store( $order, $rows );
		$sent = false;
		if ( ! empty( $in['resend'] ) && $order->has_status( 'completed' ) ) {
			$sent = SHN_Tracking::send_completed( $order );
		}
		$out         = self::get( array( 'order_id' => $order->get_id() ) );
		$out['sent'] = $sent;
		return $out;
	}
}
