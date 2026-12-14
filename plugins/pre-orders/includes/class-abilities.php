<?php
/**
 * POR_Abilities — Pre-Orders in the WordPress Abilities API (1.2.0,
 * category noxpress), for orOS Connect's «dates» area (orOS request
 * noxpress-20261214-oros-sync2, Chris's cards 14/12) and any other reader:
 *
 *  pre-orders/schedule  every product or variation on pre-order (with its
 *                       release date, or «tba» without one) and the ones
 *                       released in the last `days` days (default 365):
 *                       product_id, parent_id, title, sku, release
 *                       (Y-m-d or ''), preorder_end (the day before the
 *                       release, or ''), state (preorder | tba | released).
 *                       Read only. Capability manage_woocommerce.
 *
 * The release history is the product meta _por_released_on (Y-m-d), which
 * the release day job writes from 1.2.0 on; releases before 1.2.0 are not
 * known. Registered only on WordPress 6.9+, where the Abilities API exists.
 */

defined( 'ABSPATH' ) || exit;

final class POR_Abilities {

	const CAT  = 'noxpress';
	const MAX  = 500;
	const DAYS = 365;

	public static function init(): void {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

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
			'pre-orders/schedule',
			array(
				'label'               => 'Pre-Orders: release schedule',
				'description'         => 'Products and variations on pre-order (release date, or state tba without a date) and those released in the last `days` days (default 365, release history kept since Pre-Orders 1.2.0): product_id, parent_id (0 for a simple product), title, sku, release (Y-m-d or empty), preorder_end (the last day of the pre-order, the day before the release, or empty), state (preorder, tba or released). Upcoming first, then released, newest first. Changes nothing.',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'days' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 3660,
							'default' => self::DAYS,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'execute_callback'    => array( __CLASS__, 'schedule' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_woocommerce' );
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

	/** The schedule; see the class comment. */
	public static function schedule( $in = null ): array {
		$in    = is_array( $in ) ? $in : array();
		$days  = isset( $in['days'] ) ? max( 0, min( 3660, (int) $in['days'] ) ) : self::DAYS;
		$today = POR_Settings::today();
		$since = gmdate( 'Y-m-d', (int) strtotime( $today . ' 12:00:00 UTC' ) - $days * DAY_IN_SECONDS );

		$ids = get_posts(
			array(
				'post_type'        => array( 'product', 'product_variation' ),
				'post_status'      => array( 'publish', 'private', 'future', 'draft', 'pending' ),
				'posts_per_page'   => self::MAX,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'DESC',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery -- admin/ability read of two own meta keys.
				'meta_query'       => array(
					'relation' => 'OR',
					array(
						'key'   => POR_Product::M_ON,
						'value' => 'yes',
					),
					array(
						'key'     => POR_Product::M_RELEASED_ON,
						'value'   => $since,
						'compare' => '>=',
						'type'    => 'CHAR',
					),
				),
			)
		);

		$coming   = array();
		$released = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( (int) $id );
			if ( ! $p instanceof WC_Product ) {
				continue;
			}
			$r   = POR_Product::raw( $p );
			$row = array(
				'product_id' => (int) $p->get_id(),
				'parent_id'  => (int) $p->get_parent_id(),
				'title'      => html_entity_decode( wp_strip_all_tags( (string) $p->get_name() ), ENT_QUOTES, 'UTF-8' ),
				'sku'        => (string) $p->get_sku(),
			);
			if ( $r['on'] && ( '' === $r['date'] || $r['date'] > $today ) ) {
				$coming[] = $row + array(
					'release'      => $r['date'],
					'preorder_end' => '' !== $r['date'] ? self::day_before( $r['date'] ) : '',
					'state'        => '' !== $r['date'] ? 'preorder' : 'tba',
				);
				continue;
			}
			// Released: by the job (history), or the date passed and the job has not run yet.
			$day = $r['on'] ? $r['date'] : (string) $p->get_meta( POR_Product::M_RELEASED_ON, true, 'edit' );
			if ( ! POR_Settings::valid_date( $day ) || $day < $since ) {
				continue;
			}
			$released[] = $row + array(
				'release'      => $day,
				'preorder_end' => self::day_before( $day ),
				'state'        => 'released',
			);
		}
		usort(
			$coming,
			static function ( $a, $b ) {
				$x = '' !== $a['release'] ? $a['release'] : POR_Product::TBA;
				$y = '' !== $b['release'] ? $b['release'] : POR_Product::TBA;
				return strcmp( $x, $y ) ?: $a['product_id'] <=> $b['product_id'];
			}
		);
		usort(
			$released,
			static function ( $a, $b ) {
				return strcmp( $b['release'], $a['release'] ) ?: $a['product_id'] <=> $b['product_id'];
			}
		);
		return array(
			'today'    => $today,
			'since'    => $since,
			'products' => array_merge( $coming, $released ),
		);
	}

	private static function day_before( string $d ): string {
		$t = strtotime( $d . ' 12:00:00 UTC' );
		return false === $t ? '' : gmdate( 'Y-m-d', $t - DAY_IN_SECONDS );
	}
}
