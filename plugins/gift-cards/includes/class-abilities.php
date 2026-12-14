<?php
/**
 * GFC_Abilities — Gift Cards in the WordPress Abilities API (1.3.0).
 *
 * For an AI or a remote tool that runs abilities (e.g. Site Bridge's
 * ability_run), with the capability of the Gift Cards screens
 * (manage_woocommerce) and the right to edit the product:
 *
 *  gift-cards/product-get   a product's gift-card settings (read)
 *  gift-cards/product-set   make a product a gift card, or change its
 *                           amounts, as the product screen does, with a
 *                           dry run
 *
 * Nothing here reads or writes cards, codes, balances or the ledger.
 * product-set never changes the type of a product that is on an order, and
 * never touches variable, grouped or external products.
 * Registered only on WordPress 6.9+, where the Abilities API exists.
 */

defined( 'ABSPATH' ) || exit;

final class GFC_Abilities {

	const CAT = 'noxpress';

	/** Highest number of fixed amounts on one card. */
	const MAX_AMOUNTS = 20;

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
		$pid   = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$cents = array(
			'type'    => 'integer',
			'minimum' => 100,
			'maximum' => 100000000,
		);
		$defs  = array(
			'product-get' => array(
				'label'       => 'Gift Cards: a product\'s gift-card settings',
				'description' => 'A product\'s type and, for a gift card, its amounts in cents (amounts_cents), whether the customer may choose an amount (custom) between min_cents and max_cents, its price and status. can_convert says whether product-set may turn it into a gift card. Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array( 'product_id' => $pid ),
					'required'             => array( 'product_id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'product_get' ),
			),
			'product-set' => array(
				'label'       => 'Gift Cards: make a product a gift card, or set its amounts',
				'description' => 'Sets a product\'s gift-card amounts as the product screen does: amounts_cents (fixed amounts in cents, €1 to €1,000,000, at most 20; duplicates dropped, sorted), custom (the customer may type an amount) with min_cents and max_cents (defaults €10 and €200). At least one amount, or custom = true. A simple product becomes a gift card only while no order holds it; variable, grouped and external products are refused. The price becomes the lowest amount, the product virtual, and tax «None» the first time (change it later only if your accountant says so). Its status (draft or published) is left as it is. Needs the right to edit that product. Idempotent. dry_run = true only checks and shows before/after.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'product_id'    => $pid,
						'amounts_cents' => array(
							'type'     => 'array',
							'items'    => $cents,
							'maxItems' => self::MAX_AMOUNTS,
						),
						'custom'        => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'min_cents'     => $cents,
						'max_cents'     => $cents,
						'dry_run'       => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'required'             => array( 'product_id', 'amounts_cents' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'product_set' ),
			),
		);
		foreach ( $defs as $id => $d ) {
			wp_register_ability(
				'gift-cards/' . $id,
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

	/** A product (not a variation) the current user may edit, or WP_Error. */
	private static function product( $in ) {
		$id = is_array( $in ) && isset( $in['product_id'] ) ? absint( $in['product_id'] ) : 0;
		$p  = $id && 'product' === get_post_type( $id ) ? wc_get_product( $id ) : null;
		if ( ! $p instanceof WC_Product ) {
			return new WP_Error( 'gfc_product', 'No such product.' );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'gfc_forbidden', 'You cannot edit this product.' );
		}
		return $p;
	}

	/** True when any order (any status, HPOS or not) has a line of this product. */
	private static function on_an_order( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one existence check, always fresh.
		$hit = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key = '_product_id' AND meta_value = %s LIMIT 1",
				(string) $id
			)
		);
		return null !== $hit;
	}

	/** Why the product cannot become a gift card, or '' when it can. */
	private static function cannot_convert( WC_Product $p ): string {
		if ( GFC_Product::is_gift_card( $p ) ) {
			return '';
		}
		if ( 'simple' !== $p->get_type() ) {
			return 'Only a simple product can become a gift card (this one is ' . $p->get_type() . ').';
		}
		if ( self::on_an_order( $p->get_id() ) ) {
			return 'This product is on an order already, so its type does not change: make a new product for the gift card.';
		}
		return '';
	}

	private static function state( WC_Product $p ): array {
		$is  = GFC_Product::is_gift_card( $p );
		$out = array(
			'product_id'   => $p->get_id(),
			'title'        => $p->get_name(),
			'status'       => $p->get_status(),
			'type'         => $p->get_type(),
			'gift_card'    => $is,
			'can_convert'  => $is || '' === self::cannot_convert( $p ),
		);
		if ( $is ) {
			$a                    = GFC_Product::amounts( $p );
			$out['amounts_cents'] = $a['amounts'];
			$out['custom']        = $a['custom'];
			$out['min_cents']     = $a['min'];
			$out['max_cents']     = $a['max'];
			$out['price']         = (string) $p->get_regular_price();
			$out['tax_status']    = $p->get_tax_status();
		}
		return $out;
	}

	public static function product_get( $in = null ) {
		$p = self::product( $in );
		return is_wp_error( $p ) ? $p : self::state( $p );
	}

	public static function product_set( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		$p  = self::product( $in );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$why = self::cannot_convert( $p );
		if ( '' !== $why ) {
			return new WP_Error( 'gfc_type', $why );
		}
		$raw = isset( $in['amounts_cents'] ) && is_array( $in['amounts_cents'] ) ? $in['amounts_cents'] : null;
		if ( null === $raw || count( $raw ) > self::MAX_AMOUNTS ) {
			return new WP_Error( 'gfc_amounts', 'amounts_cents is a list of at most ' . self::MAX_AMOUNTS . ' amounts in cents.' );
		}
		$amounts = array();
		foreach ( $raw as $c ) {
			if ( ! is_int( $c ) && ! ( is_string( $c ) && ctype_digit( $c ) ) ) {
				return new WP_Error( 'gfc_amounts', 'Amounts are whole cents, e.g. 1000 for €10.' );
			}
			$c = (int) $c;
			if ( $c < 100 || $c > 100000000 ) {
				return new WP_Error( 'gfc_amounts', 'An amount is outside €1 – €1,000,000: ' . $c . ' cents.' );
			}
			$amounts[] = $c;
		}
		$custom = ! empty( $in['custom'] );
		$min    = isset( $in['min_cents'] ) ? (int) $in['min_cents'] : null;
		$max    = isset( $in['max_cents'] ) ? (int) $in['max_cents'] : null;
		foreach ( array( $min, $max ) as $v ) {
			if ( null !== $v && ( $v < 100 || $v > 100000000 ) ) {
				return new WP_Error( 'gfc_amounts', 'min_cents and max_cents are between 100 and 100000000.' );
			}
		}
		if ( null !== $min && null !== $max && $min > $max ) {
			return new WP_Error( 'gfc_amounts', 'min_cents is above max_cents.' );
		}
		if ( ! $amounts && ! $custom ) {
			return new WP_Error( 'gfc_amounts', 'Give at least one amount, or custom = true.' );
		}

		$before = self::state( $p );
		if ( ! empty( $in['dry_run'] ) ) {
			$amounts = array_values( array_unique( $amounts ) );
			sort( $amounts );
			$min = null === $min ? 1000 : $min;
			return array(
				'dry_run' => true,
				'before'  => $before,
				'after'   => array(
					'gift_card'     => true,
					'amounts_cents' => $amounts,
					'custom'        => $custom,
					'min_cents'     => $min,
					'max_cents'     => null === $max ? max( $min, 20000 ) : max( $min, $max ),
				),
			);
		}

		if ( ! GFC_Product::is_gift_card( $p ) ) {
			// As WooCommerce's own product screen changes a type: the new class on the same id.
			$class = WC_Product_Factory::get_product_classname( $p->get_id(), GFC_Product::TYPE );
			$p     = new $class( $p->get_id() );
		}
		GFC_Product::apply_amounts( $p, $amounts, $custom, $min, $max );
		$p->save();
		wp_set_object_terms( $p->get_id(), GFC_Product::TYPE, 'product_type' );
		wc_delete_product_transients( $p->get_id() );

		$after = wc_get_product( $p->get_id() );
		if ( ! $after instanceof WC_Product || ! GFC_Product::is_gift_card( $after ) ) {
			return new WP_Error( 'gfc_save', 'The product could not be saved as a gift card.' );
		}
		return array(
			'before' => $before,
			'after'  => self::state( $after ),
		);
	}
}
