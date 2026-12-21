<?php
/**
 * PBN_Admin_Coupon — "Applies to bundle products too" on the coupon screen
 * (1.3.1).
 *
 * With the setting «Κουπόνια στα προϊόντα ενός πακέτου» = "Do not apply"
 * (the default), every coupon below 100 % skips the lines of a bundle. A
 * coupon with this box ticked applies to them like to any line, e.g. the
 * shop's own coupons for bookstore or wholesale orders entered by hand.
 * The box is stored as coupon meta _pbn_bundles = 'yes' and read by
 * PBN_Cart::coupon_allowed(), in the cart, the Store API and when coupons
 * are applied to an order in the admin.
 *
 * Saving: woocommerce_coupon_options_save, which WooCommerce runs only
 * after its own meta box nonce and edit_post check.
 */

defined( 'ABSPATH' ) || exit;

final class PBN_Admin_Coupon {

	public static function init(): void {
		add_action( 'woocommerce_coupon_options_usage_restriction', array( __CLASS__, 'field' ), 20, 2 );
		add_action( 'woocommerce_coupon_options_save', array( __CLASS__, 'save' ), 20, 2 );
	}

	/**
	 * The checkbox, in the "Usage restriction" tab.
	 *
	 * @param mixed $coupon_id Coupon id.
	 * @param mixed $coupon    Coupon.
	 */
	public static function field( $coupon_id = 0, $coupon = null ): void {
		try {
			$coupon = $coupon instanceof WC_Coupon ? $coupon : new WC_Coupon( absint( $coupon_id ) );
			$on     = PBN_Cart::coupon_allowed( $coupon );
			echo '<div class="options_group pbn-coupon">';
			woocommerce_wp_checkbox(
				array(
					'id'          => 'pbn_bundles',
					'label'       => __( 'Πακέτα (Product Bundles)', 'product-bundles' ),
					'description' => __( 'Ισχύει και στα προϊόντα των πακέτων', 'product-bundles' ),
					'value'       => $on ? 'yes' : 'no',
					'cbvalue'     => 'yes',
				)
			);
			echo '<p class="form-field" style="margin-top:0"><span class="description">'
				. esc_html__( 'Χωρίς το σημάδι, το κουπόνι παραλείπει τα προϊόντα των πακέτων (εκτός από κουπόνια 100 %), ώστε να μη δοθεί διπλή έκπτωση. Χρήσιμο για κουπόνια του καταστήματος σε παραγγελίες βιβλιοπωλείων ή χονδρικής.', 'product-bundles' )
				. '</span></p>';
			echo '</div>';
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * @param mixed $post_id Coupon id.
	 * @param mixed $coupon  Coupon.
	 */
	public static function save( $post_id = 0, $coupon = null ): void {
		try {
			if ( ! $coupon instanceof WC_Coupon || ! current_user_can( 'edit_post', absint( $post_id ) ) ) {
				return;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checked woocommerce_meta_nonce before this action.
			$on = isset( $_POST['pbn_bundles'] ) && 'yes' === sanitize_key( wp_unslash( $_POST['pbn_bundles'] ) );
			if ( $on ) {
				$coupon->update_meta_data( PBN_Cart::COUPON_META, 'yes' );
			} else {
				$coupon->delete_meta_data( PBN_Cart::COUPON_META );
			}
			$coupon->save();
		} catch ( \Throwable $e ) {
			return;
		}
	}
}
