<?php
/**
 * Base class of the Noxpress tests: a clean WordPress test case with a few
 * helpers for WooCommerce products and the plugins' per-request caches.
 */

abstract class Nox_TestCase extends WP_UnitTestCase {

	/**
	 * Static per-request caches of the plugins under test: class => props.
	 * The database is rolled back after every test, these are not, so they
	 * are emptied before each test.
	 */
	const STATIC_CACHES = array(
		'RS_Ledger'        => array( 'all_cache' ),
		'RS_Beneficiaries' => array( 'names_cache' ),
		'RS_Admin_UI'      => array( 'channels_cache', 'default_channel_cache' ),
		'DSR_Rules'        => array( 'cache' ),
		'DSR_Settings'     => array( 'cache' ),
		'DSR_Engine'       => array( 'cats', 'eligible', 'sale', 'rules_for', 'floor' ),
		'LGD_Settings'     => array( 'cache' ),
		'MGL_Settings'     => array( 'cache' ),
	);

	public function set_up() {
		parent::set_up();
		self::reset_caches();
	}

	public static function reset_caches(): void {
		foreach ( self::STATIC_CACHES as $class => $props ) {
			if ( ! class_exists( $class ) ) {
				continue;
			}
			$rc       = new ReflectionClass( $class );
			$defaults = $rc->getDefaultProperties();
			foreach ( $props as $prop ) {
				if ( ! $rc->hasProperty( $prop ) ) {
					continue;
				}
				$p = $rc->getProperty( $prop );
				$p->setAccessible( true );
				$p->setValue( null, $defaults[ $prop ] ?? null );
			}
		}
	}

	/** Calls a private or protected static method. */
	protected static function call( string $class, string $method, array $args = array() ) {
		$m = new ReflectionMethod( $class, $method );
		$m->setAccessible( true );
		return $m->invokeArgs( null, $args );
	}

	/** A saved simple product with a regular (and optional sale) price. */
	protected function product( float $regular, ?float $sale = null, array $cats = array() ): WC_Product_Simple {
		$p = new WC_Product_Simple();
		$p->set_name( 'Test product ' . wp_generate_password( 6, false ) );
		$p->set_regular_price( (string) $regular );
		if ( null !== $sale ) {
			$p->set_sale_price( (string) $sale );
		}
		if ( $cats ) {
			$p->set_category_ids( $cats );
		}
		$p->set_status( 'publish' );
		$p->save();
		return wc_get_product( $p->get_id() );
	}

	/** A product category term id (optionally under a parent). */
	protected function category( string $name, int $parent = 0 ): int {
		$t = wp_insert_term( $name . ' ' . wp_generate_password( 4, false ), 'product_cat', array( 'parent' => $parent ) );
		return (int) $t['term_id'];
	}
}
