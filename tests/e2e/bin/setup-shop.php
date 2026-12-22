<?php
/**
 * Shop settings for the e2e smoke tests (run by setup-site.sh with wp eval-file, theme as argument).
 * Greek store, euro, guest checkout, cash on delivery as the test payment,
 * one flat rate everywhere and one simple physical product.
 * Storefront gets the classic cart and checkout (shortcodes), Twenty Twenty-Five
 * keeps the block cart and checkout, so both kinds are tested.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$theme = isset( $args[0] ) ? $args[0] : 'storefront';

$options = array(
	'woocommerce_default_country'            => 'GR:I',
	'woocommerce_currency'                   => 'EUR',
	'woocommerce_price_thousand_sep'         => '.',
	'woocommerce_price_decimal_sep'          => ',',
	'woocommerce_store_address'              => 'Odos 1',
	'woocommerce_store_city'                 => 'Athina',
	'woocommerce_store_postcode'             => '10431',
	'woocommerce_enable_guest_checkout'      => 'yes',
	'woocommerce_enable_checkout_login_reminder' => 'no',
	'woocommerce_calc_taxes'                 => 'no',
	'woocommerce_coming_soon'                => 'no',
	'woocommerce_store_pages_only'           => 'no',
	'woocommerce_allow_tracking'             => 'no',
	'woocommerce_show_marketplace_suggestions' => 'no',
	'woocommerce_task_list_hidden'           => 'yes',
	'woocommerce_extended_task_list_hidden'  => 'yes',
	'woocommerce_onboarding_profile'         => array( 'skipped' => true ),
	'woocommerce_cod_settings'               => array(
		'enabled'            => 'yes',
		'title'              => 'Cash on delivery',
		'description'        => 'Pay with cash upon delivery.',
		'instructions'       => '',
		'enable_for_methods' => array(),
		'enable_for_virtual' => 'yes',
	),
);
foreach ( $options as $name => $value ) {
	update_option( $name, $value );
}

if ( class_exists( 'WC_Install' ) ) {
	WC_Install::create_pages();
}

// One zone for Greece and the «rest of the world» zone, both with a flat rate.
$zone = new WC_Shipping_Zone();
$zone->set_zone_name( 'Greece' );
$zone->add_location( 'GR', 'country' );
$zone->save();
foreach ( array( $zone, new WC_Shipping_Zone( 0 ) ) as $z ) {
	$instance = $z->add_shipping_method( 'flat_rate' );
	update_option( 'woocommerce_flat_rate_' . $instance . '_settings', array(
		'title'      => 'Flat rate',
		'tax_status' => 'none',
		'cost'       => '3',
	) );
}

$product = new WC_Product_Simple();
$product->set_name( 'Noxpress test product' );
$product->set_slug( 'noxpress-test-product' );
$product->set_regular_price( '12' );
$product->set_description( 'A product for the Noxpress e2e smoke tests.' );
$product->set_short_description( 'Smoke test product.' );
$product->set_weight( '0.5' );
$product->set_manage_stock( true );
$product->set_stock_quantity( 1000 );
$product->set_status( 'publish' );
$product_id = $product->save();

$cart_id     = wc_get_page_id( 'cart' );
$checkout_id = wc_get_page_id( 'checkout' );
if ( 'storefront' === $theme ) {
	$cart_content     = '<!-- wp:shortcode -->[woocommerce_cart]<!-- /wp:shortcode -->';
	$checkout_content = '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->';
} else {
	// WooCommerce's own default block content for new shops.
	$block = static function ( $method ) {
		$m = new ReflectionMethod( 'WC_Install', $method );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}
		return $m->invoke( null );
	};
	$cart_content     = $block( 'get_cart_block_content' );
	$checkout_content = $block( 'get_checkout_block_content' );
}
wp_update_post( array( 'ID' => $cart_id, 'post_content' => $cart_content ) );
wp_update_post( array( 'ID' => $checkout_id, 'post_content' => $checkout_content ) );

// Facts the tests read (ids and addresses), next to the debug log.
$facts = array(
	'theme'       => $theme,
	'product_id'  => $product_id,
	'product_url' => get_permalink( $product_id ),
	'shop_url'    => get_permalink( wc_get_page_id( 'shop' ) ),
	'cart_url'    => get_permalink( $cart_id ),
	'checkout_url'=> get_permalink( $checkout_id ),
	'checkout'    => 'storefront' === $theme ? 'classic' : 'block',
);
file_put_contents( dirname( WP_DEBUG_LOG ) . '/site.json', wp_json_encode( $facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
echo 'Shop ready, product ' . $product_id . "\n";
