<?php
/**
 * Events: hidden events stay out of REST and listings, linked ids keep
 * their type, cash on delivery waits for «completed», ticket limits.
 */
class EVT_EventsTest extends Nox_TestCase {

	public function set_up() {
		parent::set_up();
		EVT_Settings::save( array( 'mode' => 'test' ) );
		wp_set_current_user( 0 );
	}

	private function event(): int {
		return (int) self::factory()->post->create(
			array(
				'post_type'   => EVT_CPT::PT,
				'post_status' => 'publish',
				'post_title'  => 'Launch',
			)
		);
	}

	public function test_rest_routes_answer_404_to_visitors_in_test_mode() {
		$this->event();
		$res = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/' . EVT_CPT::PT ) );
		$this->assertSame( 404, $res->get_status() );
		$res = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/' . EVT_CPT::TAX ) );
		$this->assertSame( 404, $res->get_status() );
	}

	public function test_rest_routes_stay_open_for_editors_and_in_live_mode() {
		$this->event();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/' . EVT_CPT::PT ) )->get_status() );
		wp_set_current_user( 0 );
		EVT_Settings::save( array( 'mode' => 'live' ) );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/' . EVT_CPT::PT ) )->get_status() );
	}

	public function test_main_query_with_array_post_type_hides_events() {
		$this->event();
		$q = new WP_Query();
		$GLOBALS['wp_the_query'] = $q; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the main query of the test.
		$posts = $q->query( array( 'post_type' => array( EVT_CPT::PT ) ) );
		$this->assertSame( array(), $posts );
	}

	public function test_excerpt_adds_nothing_for_hidden_events() {
		$id = $this->event();
		update_post_meta( $id, '_evt_start', time() + DAY_IN_SECONDS );
		update_post_meta( $id, '_evt_end', time() + DAY_IN_SECONDS + HOUR_IN_SECONDS );
		$this->assertSame( 'Text', EVT_Front::excerpt( 'Text', get_post( $id ) ) );
	}

	public function test_linked_ids_keep_their_kind() {
		$product = $this->product( 10 );
		$coupon  = (int) self::factory()->post->create(
			array(
				'post_type'   => 'shop_coupon',
				'post_status' => 'publish',
				'post_title'  => 'SECRET100',
			)
		);
		$this->assertTrue( EVT_CPT::linkable( (int) $product->get_id(), 'product' ) );
		$this->assertFalse( EVT_CPT::linkable( $coupon, 'product' ), 'a coupon is never a related product' );
		$this->assertFalse( EVT_CPT::linkable( $coupon, 'creator' ) );
		$this->assertFalse( EVT_CPT::linkable( (int) $product->get_id(), 'creator' ) );
	}

	public function test_cash_on_delivery_waits_for_completed() {
		$order = wc_create_order();
		$order->set_payment_method( 'cod' );
		$order->set_status( 'processing' );
		$order->save();
		$this->assertFalse( EVT_Tickets::paid( $order ) );
		$order->set_status( 'completed' );
		$order->save();
		$this->assertTrue( EVT_Tickets::paid( $order ) );

		$card = wc_create_order();
		$card->set_payment_method( 'vivawallet' );
		$card->set_status( 'processing' );
		$card->save();
		$this->assertTrue( EVT_Tickets::paid( $card ) );
		$card->set_status( 'on-hold' );
		$this->assertFalse( EVT_Tickets::paid( $card ) );
	}

	public function test_per_order_limit_has_a_ceiling() {
		$this->assertSame( 20, EVT_Tickets::max_per_order() );
		add_filter(
			'evt_max_per_order',
			static function () {
				return 100000;
			}
		);
		$this->assertSame( EVT_Tickets::MAX_CODES, EVT_Tickets::max_per_order() );
	}
}
