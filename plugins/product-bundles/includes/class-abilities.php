<?php
/**
 * PBN_Abilities — Product Bundles in the WordPress Abilities API (1.3.0),
 * for an AI or a remote tool that runs abilities (e.g. Site Bridge's
 * ability_run, which adds its own level and write window on top):
 *
 *  product-bundles/get           one bundle or all (read): contents,
 *                                discount, price, value, books below the
 *                                fixed book price floor
 *  product-bundles/discount-set  type and amount of a bundle's discount
 *                                (write, dry_run by default): the previous
 *                                value goes to the bundle's history
 *                                (_pbn_discount_history, last 20), the
 *                                fixed book price is checked before saving
 *
 * Capability: manage_woocommerce, plus edit_post on the bundle for the
 * write. Registered only on WordPress 6.9+, where the Abilities API exists.
 */

defined( 'ABSPATH' ) || exit;

final class PBN_Abilities {

	const CAT         = 'noxpress';
	const META_HIST   = '_pbn_discount_history';
	const MAX_HISTORY = 20;
	const MAX_LIST    = 200;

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
		$perm = static function () {
			return current_user_can( 'manage_woocommerce' );
		};
		wp_register_ability(
			'product-bundles/get',
			array(
				'label'               => 'Product Bundles: bundles',
				'description'         => 'One bundle (id) or every bundle (at most 200): name, status, contents (product id, name, quantity, fixed or the customer\'s choice), discount type (percent or price = final price) and amount, the price and the value of the contents (cheapest choices), the discount history, and the books whose share is below their fixed book price floor (when a plugin answers noxpress_book_price_floor). Changes nothing.',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'execute_callback'    => array( __CLASS__, 'get' ),
				'permission_callback' => $perm,
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
		wp_register_ability(
			'product-bundles/discount-set',
			array(
				'label'               => 'Product Bundles: set a bundle\'s discount',
				'description'         => 'Sets the discount of one bundle: type percent (0–99) or price (the final price of the bundle with its cheapest choices) and value. The previous type and value are kept in the bundle\'s history (last 20). Returns before / after (price, value) and the books that would fall below their fixed book price floor. dry_run = true (default) only shows it; with books below the floor the change is saved only with allow_below_floor = true. Needs the right to edit the bundle. Idempotent.',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'                => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'type'              => array(
							'type' => 'string',
							'enum' => array( 'percent', 'price' ),
						),
						'value'             => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'dry_run'           => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'allow_below_floor' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'required'             => array( 'id', 'type', 'value' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'discount_set' ),
				'permission_callback' => $perm,
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	/** One bundle as the abilities show it. */
	public static function describe( PBN_Product $b ): array {
		$q    = PBN_Bundle::quote( $b );
		$rows = array();
		foreach ( PBN_Bundle::rows( $b ) as $r ) {
			$p      = PBN_Bundle::product( (int) $r['p'] );
			$rows[] = array(
				'product_id' => (int) $r['p'],
				'name'       => $p ? $p->get_name() : '',
				'qty'        => (int) $r['q'],
				'mode'       => $r['m'],
			);
		}
		$hist = $b->get_meta( self::META_HIST, true, 'edit' );
		return array(
			'id'             => (int) $b->get_id(),
			'name'           => $b->get_name(),
			'status'         => $b->get_status(),
			'rows'           => $rows,
			'discount_type'  => 'price' === $b->get_meta( PBN_Bundle::META_DTYPE, true, 'edit' ) ? 'price' : 'percent',
			'discount'       => (float) $b->get_meta( PBN_Bundle::META_DISC, true, 'edit' ),
			'ok'             => ! empty( $q['ok'] ),
			'price'          => (float) $q['price'],
			'value'          => (float) $q['value'],
			'below_floor'    => PBN_Fixed::problems( $b ),
			'history'        => is_array( $hist ) ? $hist : array(),
		);
	}

	/**
	 * @param mixed $in Input.
	 * @return array|WP_Error
	 */
	public static function get( $in = array() ) {
		$in = is_array( $in ) ? $in : array();
		if ( ! empty( $in['id'] ) ) {
			$b = wc_get_product( (int) $in['id'] );
			if ( ! $b instanceof PBN_Product ) {
				return new WP_Error( 'pbn_not_bundle', 'Not a bundle.' );
			}
			return array( 'bundles' => array( self::describe( $b ) ) );
		}
		$out = array();
		foreach ( PBN_Bundle::bundle_ids( 0, self::MAX_LIST ) as $id ) {
			$b = wc_get_product( $id );
			if ( $b instanceof PBN_Product ) {
				$out[] = self::describe( $b );
			}
		}
		return array( 'bundles' => $out );
	}

	/**
	 * @param mixed $in Input.
	 * @return array|WP_Error
	 */
	public static function discount_set( $in = array() ) {
		$in = is_array( $in ) ? $in : array();
		$b  = wc_get_product( (int) ( $in['id'] ?? 0 ) );
		if ( ! $b instanceof PBN_Product ) {
			return new WP_Error( 'pbn_not_bundle', 'Not a bundle.' );
		}
		if ( ! current_user_can( 'edit_post', $b->get_id() ) ) {
			return new WP_Error( 'pbn_forbidden', 'You cannot edit this bundle.' );
		}
		$type  = isset( $in['type'] ) && 'price' === $in['type'] ? 'price' : 'percent';
		$value = isset( $in['value'] ) && is_numeric( $in['value'] ) ? (float) $in['value'] : -1.0;
		if ( $value < 0 || ( 'percent' === $type && $value > 99 ) ) {
			return new WP_Error( 'pbn_bad_value', 'percent: 0 to 99; price: 0 or more.' );
		}
		$dry   = ! array_key_exists( 'dry_run', $in ) || ! empty( $in['dry_run'] );
		$allow = ! empty( $in['allow_below_floor'] );
		$value = (float) wc_format_decimal( $value, 'percent' === $type ? 2 : wc_get_price_decimals() );

		$before = self::describe( $b );
		$test   = clone $b;
		$test->update_meta_data( PBN_Bundle::META_DTYPE, $type );
		$test->update_meta_data( PBN_Bundle::META_DISC, wc_format_decimal( $value ) );
		$q     = PBN_Bundle::quote( $test );
		$probs = PBN_Fixed::problems( $test );
		$after = array(
			'discount_type' => $type,
			'discount'      => $value,
			'price'         => (float) $q['price'],
			'value'         => (float) $q['value'],
			'below_floor'   => $probs,
		);
		$same  = $before['discount_type'] === $type && abs( $before['discount'] - $value ) < 0.000001;
		$out   = array(
			'dry_run' => $dry,
			'saved'   => false,
			'changed' => ! $same,
			'before'  => array(
				'discount_type' => $before['discount_type'],
				'discount'      => $before['discount'],
				'price'         => $before['price'],
				'value'         => $before['value'],
				'below_floor'   => $before['below_floor'],
			),
			'after'   => $after,
		);
		if ( $dry || $same ) {
			return $out;
		}
		if ( $probs && ! $allow ) {
			$out['refused'] = 'below_floor';
			return $out;
		}
		$hist   = $b->get_meta( self::META_HIST, true, 'edit' );
		$hist   = is_array( $hist ) ? $hist : array();
		$hist[] = array(
			'at'    => gmdate( 'c' ),
			'user'  => get_current_user_id(),
			'type'  => $before['discount_type'],
			'value' => $before['discount'],
		);
		$b->update_meta_data( self::META_HIST, array_slice( $hist, -self::MAX_HISTORY ) );
		$b->update_meta_data( PBN_Bundle::META_DTYPE, $type );
		$b->update_meta_data( PBN_Bundle::META_DISC, wc_format_decimal( $value ) );
		$b->save();
		$out['saved'] = true;
		$fresh        = wc_get_product( $b->get_id() );
		if ( $fresh instanceof PBN_Product ) {
			$out['after']['price'] = (float) $fresh->get_price( 'edit' );
		}
		return $out;
	}
}
