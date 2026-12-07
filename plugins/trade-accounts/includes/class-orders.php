<?php
/**
 * TRA_Orders — wholesale orders entered after the fact (1.12.0).
 *
 * Asked by Chris on 2026-12-07 (Γλαρόλυκοι, inbox entry
 * glarolykoi-20261207-rsx, Part B). Wholesale sales invoiced outside the
 * shop (e.g. invoice TIM0158, one copy to a publisher at −40%, cash) were
 * entered through REST, which can set neither the order's date nor its
 * channel: date_created / date_paid are not writable there, and _tra_trade
 * / _rs_channel are protected meta. So Revenue Splitter showed the sale on
 * the day it was typed in and as «Κατάστημα/Online».
 *
 *  trade-accounts/order-create    a wholesale (or consignment, or retail)
 *                                 order: a trade account or billing data,
 *                                 lines with a discount or a unit price,
 *                                 payment method, invoice number, date,
 *                                 status, channel, optional Revenue
 *                                 Splitter «Εκτός ποσοστών»; dry run
 *  trade-accounts/order-set-meta  corrects an existing order's date,
 *                                 channel and invoice number; the stock is
 *                                 never touched; dry run
 *
 * Channel: wholesale → order meta _tra_trade (the discount %) and
 * _rs_channel «Χονδρική»; consignment → _tra_trade and «Παρακαταθήκες»;
 * retail → neither (Revenue Splitter's default channel). The labels can be
 * changed with the filter tra_order_channel_label.
 *
 * Prices are VAT included, like the shop's. A line's gross is unit_price,
 * or the regular price (VAT included) less discount_pct, or less the
 * account's discount; WooCommerce works out the tax. The stock is reduced
 * by WooCommerce itself (wc_maybe_reduce_stock_levels) when the status is
 * on-hold, processing or completed. No e-mail goes to the customer or the
 * shop while the order is made, unless notify is true. Every change writes
 * an order note; Site Bridge logs the call.
 */

defined( 'ABSPATH' ) || exit;

final class TRA_Orders {

	const REF_META   = '_tra_invoice_ref';
	const RS_CHANNEL = '_rs_channel';
	const MAX_LINES  = 60;
	const MAX_QTY    = 9999;
	const STATUSES   = array( 'pending', 'on-hold', 'processing', 'completed' );

	/** Channel key => Revenue Splitter channel label ('' = the default channel). */
	public static function channel_label( string $channel ): string {
		$labels = array(
			'wholesale'   => 'Χονδρική',
			'consignment' => 'Παρακαταθήκες',
			'retail'      => '',
		);
		$label = $labels[ $channel ] ?? '';
		/**
		 * Filters the Revenue Splitter channel written for a channel key.
		 *
		 * @param string $label   Label, '' = no channel meta (RS default).
		 * @param string $channel wholesale | consignment | retail.
		 */
		return sanitize_text_field( (string) apply_filters( 'tra_order_channel_label', $label, $channel ) );
	}

	/** A local date Y-m-d, or ''. */
	private static function date( $d ): string {
		$d = trim( (string) $d );
		return ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) ? $d : '';
	}

	/** Noon of a local date as a timestamp. */
	private static function noon( string $d ): int {
		return ( new DateTimeImmutable( $d . ' 12:00:00', wp_timezone() ) )->getTimestamp();
	}

	/** Money from "12,50", "12.5" or a number, or null. */
	private static function amount( $v ): ?float {
		if ( is_int( $v ) || is_float( $v ) ) {
			return $v >= 0 ? round( (float) $v, 2 ) : null;
		}
		$v = str_replace( array( ' ', '€' ), '', str_replace( ',', '.', trim( (string) $v ) ) );
		return ( '' !== $v && is_numeric( $v ) && (float) $v >= 0 ) ? round( (float) $v, 2 ) : null;
	}

	/** Net and tax of a VAT-included amount, with the product's base tax rates. */
	private static function split_tax( WC_Product $product, float $gross ): array {
		$net = $gross;
		if ( wc_tax_enabled() && $product->is_taxable() ) {
			$rates = WC_Tax::get_base_tax_rates( $product->get_tax_class( 'edit' ) );
			$net   = $gross - array_sum( WC_Tax::calc_tax( $gross, $rates, true ) );
		}
		return array(
			'net' => $net,
			'tax' => $gross - $net,
		);
	}

	/* =====================================================================
	 * order-create
	 * =================================================================== */

	/**
	 * Checks the input and works out the order. @return array|WP_Error
	 */
	private static function prepare( array $in ) {
		$uid = isset( $in['trade_account_id'] ) ? (int) $in['trade_account_id'] : 0;
		if ( $uid > 0 && ! TRA_Accounts::is_trade( $uid ) ) {
			return new WP_Error( 'tra_not_trade', 'No trade account with this id.' );
		}
		$billing = array();
		$keys    = array( 'first_name', 'last_name', 'company', 'email', 'phone', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' );
		foreach ( isset( $in['billing'] ) && is_array( $in['billing'] ) ? $in['billing'] : array() as $k => $v ) {
			if ( in_array( $k, $keys, true ) ) {
				$v = 'email' === $k ? sanitize_email( (string) $v ) : sanitize_text_field( (string) $v );
				if ( '' !== $v ) {
					$billing[ $k ] = mb_substr( $v, 0, 120 );
				}
			}
		}
		if ( $uid <= 0 && ! isset( $billing['company'] ) && ! isset( $billing['last_name'] ) && ! isset( $billing['first_name'] ) ) {
			return new WP_Error( 'tra_ord_who', 'Give trade_account_id, or billing with at least a company or a name.' );
		}
		$channel = isset( $in['channel'] ) ? sanitize_key( (string) $in['channel'] ) : 'wholesale';
		if ( ! in_array( $channel, array( 'wholesale', 'consignment', 'retail' ), true ) ) {
			return new WP_Error( 'tra_ord_channel', 'channel is wholesale, consignment or retail.' );
		}
		$status = isset( $in['status'] ) ? sanitize_key( (string) $in['status'] ) : 'completed';
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return new WP_Error( 'tra_ord_status', 'status is pending, on-hold, processing or completed.' );
		}
		$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		$date  = isset( $in['date'] ) && '' !== trim( (string) $in['date'] ) ? self::date( $in['date'] ) : $today;
		if ( '' === $date ) {
			return new WP_Error( 'tra_ord_date', 'date is YYYY-MM-DD.' );
		}
		if ( $date > $today ) {
			return new WP_Error( 'tra_ord_date', 'date is in the future.' );
		}
		$ref = isset( $in['invoice_ref'] ) ? mb_substr( trim( sanitize_text_field( (string) $in['invoice_ref'] ) ), 0, 40 ) : '';
		$pm  = isset( $in['payment_method'] ) ? mb_substr( sanitize_key( (string) $in['payment_method'] ), 0, 40 ) : '';
		$pmt = isset( $in['payment_method_title'] ) ? mb_substr( sanitize_text_field( (string) $in['payment_method_title'] ), 0, 80 ) : '';
		if ( '' !== $pm && '' === $pmt ) {
			$gws = function_exists( 'WC' ) && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
			$pmt = isset( $gws[ $pm ] ) ? wp_strip_all_tags( (string) $gws[ $pm ]->get_title() ) : ( 'cash' === $pm ? 'Μετρητά' : $pm );
		}

		$raw = isset( $in['lines'] ) && is_array( $in['lines'] ) ? array_values( $in['lines'] ) : array();
		if ( empty( $raw ) || count( $raw ) > self::MAX_LINES ) {
			return new WP_Error( 'tra_ord_lines', 'lines: 1 to 60.' );
		}
		$acct_disc = $uid > 0 ? TRA_Accounts::discount( $uid ) : 0.0;
		$lines     = array();
		$total     = array(
			'net'   => 0.0,
			'tax'   => 0.0,
			'gross' => 0.0,
			'qty'   => 0,
		);
		$discs     = array();
		foreach ( $raw as $i => $l ) {
			$l       = is_array( $l ) ? $l : array();
			$pid     = isset( $l['product_id'] ) ? absint( $l['product_id'] ) : 0;
			$product = $pid > 0 ? wc_get_product( $pid ) : null;
			if ( ! $product instanceof WC_Product || $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) ) {
				return new WP_Error( 'tra_ord_product', sprintf( 'Line %d: no simple product or variation with this id.', $i + 1 ) );
			}
			$qty = isset( $l['qty'] ) ? (int) $l['qty'] : 0;
			if ( $qty < 1 || $qty > self::MAX_QTY ) {
				return new WP_Error( 'tra_ord_qty', sprintf( 'Line %d: qty is 1 to 9999.', $i + 1 ) );
			}
			$regular = (float) wc_get_price_including_tax( $product, array( 'price' => (float) $product->get_regular_price() ) );
			if ( isset( $l['unit_price'] ) && '' !== (string) $l['unit_price'] ) {
				$unit = self::amount( $l['unit_price'] );
				if ( null === $unit ) {
					return new WP_Error( 'tra_ord_price', sprintf( 'Line %d: unit_price is an amount, VAT included.', $i + 1 ) );
				}
				$disc = $regular > 0 ? max( 0.0, round( ( 1 - $unit / $regular ) * 100, 2 ) ) : 0.0;
			} else {
				$disc = isset( $l['discount_pct'] ) && '' !== (string) $l['discount_pct'] ? (float) str_replace( ',', '.', (string) $l['discount_pct'] ) : $acct_disc;
				if ( $disc < 0 || $disc > 100 ) {
					return new WP_Error( 'tra_ord_disc', sprintf( 'Line %d: discount_pct is 0 to 100.', $i + 1 ) );
				}
				if ( $regular <= 0 ) {
					return new WP_Error( 'tra_ord_price', sprintf( 'Line %d: the product has no regular price; give unit_price.', $i + 1 ) );
				}
				$unit = round( $regular * ( 1 - $disc / 100 ), 2 );
			}
			$gross = round( $unit * $qty, 2 );
			$t     = self::split_tax( $product, $gross );
			$stock = $product->managing_stock() ? (int) $product->get_stock_quantity() : null;
			$lines[] = array(
				'product_id'   => $pid,
				'title'        => wp_strip_all_tags( (string) $product->get_name() ),
				'qty'          => $qty,
				'regular'      => round( $regular, 2 ),
				'discount_pct' => $disc,
				'unit_price'   => $unit,
				'net'          => round( $t['net'], 2 ),
				'tax'          => round( $gross - round( $t['net'], 2 ), 2 ),
				'gross'        => $gross,
				'net_raw'      => $t['net'],
				'stock_before' => $stock,
				'stock_after'  => ( null !== $stock && 'pending' !== $status ) ? $stock - $qty : $stock,
			);
			$total['net']   += round( $t['net'], 2 );
			$total['tax']   += round( $gross - round( $t['net'], 2 ), 2 );
			$total['gross'] += $gross;
			$total['qty']   += $qty;
			$discs[]         = $disc;
		}
		$trade = ( 'retail' === $channel ) ? '' : (string) ( count( array_unique( $discs ) ) === 1 ? $discs[0] : round( array_sum( $discs ) / count( $discs ), 2 ) );

		$rsx = null;
		if ( isset( $in['rs_exclude'] ) && is_array( $in['rs_exclude'] ) ) {
			if ( ! class_exists( 'RS_Exclude' ) ) {
				return new WP_Error( 'tra_ord_rs', 'rs_exclude needs Revenue Splitter 1.23.0 or later.' );
			}
			$rsx = array(
				'exclude' => true,
				'all'     => true,
				'reason'  => isset( $in['rs_exclude']['reason'] ) ? (string) $in['rs_exclude']['reason'] : '',
				'ben'     => isset( $in['rs_exclude']['ben'] ) ? (string) $in['rs_exclude']['ben'] : '',
				'note'    => isset( $in['rs_exclude']['note'] ) ? (string) $in['rs_exclude']['note'] : '',
			);
			if ( ! isset( RS_Exclude::reasons()[ sanitize_key( $rsx['reason'] ) ] ) ) {
				return new WP_Error( 'tra_ord_rs', 'rs_exclude.reason is author_buyout, internal, gift_shipped or other.' );
			}
		}

		return array(
			'account'   => $uid,
			'billing'   => $billing,
			'channel'   => $channel,
			'rs_label'  => self::channel_label( $channel ),
			'trade'     => $trade,
			'status'    => $status,
			'date'      => $date,
			'ref'       => $ref,
			'pm'        => $pm,
			'pmt'       => $pmt,
			'lines'     => $lines,
			'totals'    => array_map(
				static function ( $v ) {
					return is_float( $v ) ? round( $v, 2 ) : $v;
				},
				$total
			),
			'rs_exclude' => $rsx,
			'notify'    => ! empty( $in['notify'] ),
		);
	}

	/** The plan as the ability answers it. */
	private static function public_plan( array $p ): array {
		$lines = array();
		foreach ( $p['lines'] as $l ) {
			unset( $l['net_raw'] );
			$lines[] = $l;
		}
		return array(
			'trade_account_id' => $p['account'],
			'billing'          => $p['billing'],
			'date'             => $p['date'],
			'status'           => $p['status'],
			'channel'          => $p['channel'],
			'rs_channel'       => '' !== $p['rs_label'] ? $p['rs_label'] : '(Revenue Splitter default)',
			'trade_discount'   => $p['trade'],
			'invoice_ref'      => $p['ref'],
			'payment_method'   => $p['pm'],
			'payment_title'    => $p['pmt'],
			'lines'            => $lines,
			'totals'           => $p['totals'],
			'rs_exclude'       => $p['rs_exclude'],
		);
	}

	/** @return array|WP_Error */
	public static function create( array $in, bool $dry = false ) {
		$p = self::prepare( $in );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$out = array(
			'dry_run' => $dry,
			'order'   => self::public_plan( $p ),
		);
		if ( $dry ) {
			return $out;
		}

		$mute = static function () {
			return false;
		};
		$mails = array( 'new_order', 'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order', 'customer_invoice' );
		if ( ! $p['notify'] ) {
			foreach ( $mails as $m ) {
				add_filter( 'woocommerce_email_enabled_' . $m, $mute, 99 );
			}
		}
		try {
			$order = wc_create_order(
				array(
					'customer_id' => $p['account'],
					'created_via' => 'tra-order',
				)
			);
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			if ( $p['account'] > 0 && class_exists( 'WC_Customer' ) ) {
				$customer = new WC_Customer( $p['account'] );
				foreach ( array( 'billing', 'shipping' ) as $type ) {
					$getter = 'get_' . $type;
					foreach ( (array) $customer->$getter() as $k => $v ) {
						$setter = 'set_' . $type . '_' . $k;
						if ( is_callable( array( $order, $setter ) ) ) {
							$order->$setter( $v );
						}
					}
				}
			}
			foreach ( $p['billing'] as $k => $v ) {
				$setter = 'set_billing_' . $k;
				if ( is_callable( array( $order, $setter ) ) ) {
					$order->$setter( $v );
				}
			}
			foreach ( $p['lines'] as $l ) {
				$product = wc_get_product( (int) $l['product_id'] );
				$item_id = $order->add_product(
					$product,
					(int) $l['qty'],
					array(
						'subtotal' => $l['net_raw'],
						'total'    => $l['net_raw'],
					)
				);
				$item = $order->get_item( $item_id );
				if ( $item instanceof WC_Order_Item_Product ) {
					if ( 'retail' !== $p['channel'] ) {
						$item->add_meta_data( '_tra_discount', (string) $l['discount_pct'], true );
					}
					// Revenue Splitter's stamped regular unit price (VAT included,
					// RS_Checkout::stamp_regular_prices), so its report counts the
					// discount exactly instead of estimating it from today's price.
					if ( $l['regular'] > 0 ) {
						$item->add_meta_data( '_rs_reg_unit', (string) $l['regular'], true );
					}
					$item->save();
				}
			}
			if ( '' !== $p['trade'] ) {
				$order->update_meta_data( '_tra_trade', $p['trade'] );
			}
			if ( '' !== $p['rs_label'] ) {
				$order->update_meta_data( self::RS_CHANNEL, $p['rs_label'] );
			}
			if ( '' !== $p['ref'] ) {
				$order->update_meta_data( self::REF_META, $p['ref'] );
			}
			if ( '' !== $p['pm'] ) {
				$order->set_payment_method( $p['pm'] );
				$order->set_payment_method_title( $p['pmt'] );
			}
			$ts = self::noon( $p['date'] );
			$order->set_date_created( $ts );
			if ( in_array( $p['status'], array( 'processing', 'completed' ), true ) ) {
				$order->set_date_paid( $ts );
			}
			if ( 'completed' === $p['status'] ) {
				$order->set_date_completed( $ts );
			}
			$order->calculate_totals( true );
			$order->save();

			$note = sprintf(
				/* translators: 1: date, 2: channel, 3: invoice */
				__( 'Trade Accounts: παραγγελία καταχωρήθηκε εκ των υστέρων (%1$s, κανάλι %2$s%3$s).', 'trade-accounts' ),
				$p['date'],
				$p['channel'],
				'' !== $p['ref'] ? ', ' . __( 'παραστατικό', 'trade-accounts' ) . ' ' . $p['ref'] : ''
			);
			$order->update_status( $p['status'], $note );

			if ( in_array( $p['status'], array( 'on-hold', 'processing', 'completed' ), true ) && function_exists( 'wc_maybe_reduce_stock_levels' ) ) {
				wc_maybe_reduce_stock_levels( $order->get_id() );
			}
			$order = wc_get_order( $order->get_id() );

			if ( null !== $p['rs_exclude'] ) {
				$rs = RS_Exclude::apply( $order->get_id(), $p['rs_exclude'] );
				$out['rs_exclude_result'] = is_wp_error( $rs ) ? array( 'error' => $rs->get_error_message() ) : $rs;
			}
			do_action( 'rs_invalidate_cache' );
			do_action( 'tra_order_created', $order->get_id(), $p );

			$order            = wc_get_order( $order->get_id() );
			$out['order_id']  = $order->get_id();
			$out['number']    = $order->get_order_number();
			$out['total']     = (float) $order->get_total();
			$out['total_tax'] = (float) $order->get_total_tax();
			$out['edit_url']  = $order->get_edit_order_url();
			return $out;
		} catch ( \Throwable $e ) {
			return new WP_Error( 'tra_ord_fail', 'The order was not created: ' . $e->getMessage() );
		} finally {
			if ( ! $p['notify'] ) {
				foreach ( $mails as $m ) {
					remove_filter( 'woocommerce_email_enabled_' . $m, $mute, 99 );
				}
			}
		}
	}

	/* =====================================================================
	 * order-set-meta
	 * =================================================================== */

	/** The state set-meta reads and writes. */
	private static function snapshot( WC_Order $o ): array {
		$fmt = static function ( $d ) {
			return $d ? $d->setTimezone( wp_timezone() )->format( 'Y-m-d H:i' ) : '';
		};
		return array(
			'date_created'   => $fmt( $o->get_date_created() ),
			'date_paid'      => $fmt( $o->get_date_paid() ),
			'date_completed' => $fmt( $o->get_date_completed() ),
			'trade_discount' => (string) $o->get_meta( '_tra_trade' ),
			'rs_channel'     => (string) $o->get_meta( self::RS_CHANNEL ),
			'invoice_ref'    => (string) $o->get_meta( self::REF_META ),
		);
	}

	/** The average discount of the order's lines against the regular price. */
	private static function line_discount( WC_Order $o ): string {
		$reg  = 0.0;
		$paid = 0.0;
		foreach ( $o->get_items( 'line_item' ) as $item ) {
			$product = $item instanceof WC_Order_Item_Product ? $item->get_product() : null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$reg  += (float) wc_get_price_including_tax( $product, array( 'price' => (float) $product->get_regular_price() ) ) * (int) $item->get_quantity();
			$paid += (float) $item->get_total() + (float) $item->get_total_tax();
		}
		// One decimal: the line totals are rounded to the cent, so 40 % can
		// come back as 40.01.
		return $reg > 0 ? (string) max( 0, round( ( 1 - $paid / $reg ) * 100, 1 ) ) : '0';
	}

	/** @return array|WP_Error {dry_run, order_id, before, after, changed} */
	public static function set_meta( array $in, bool $dry = false ) {
		$id    = isset( $in['order_id'] ) ? absint( $in['order_id'] ) : 0;
		$order = $id > 0 ? wc_get_order( $id ) : false;
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return new WP_Error( 'tra_ord_none', 'No order with this id.' );
		}
		$date = '';
		if ( isset( $in['date'] ) && '' !== trim( (string) $in['date'] ) ) {
			$date = self::date( $in['date'] );
			if ( '' === $date ) {
				return new WP_Error( 'tra_ord_date', 'date is YYYY-MM-DD.' );
			}
			if ( $date > ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' ) ) {
				return new WP_Error( 'tra_ord_date', 'date is in the future.' );
			}
		}
		$channel = isset( $in['channel'] ) ? sanitize_key( (string) $in['channel'] ) : '';
		if ( '' !== $channel && ! in_array( $channel, array( 'wholesale', 'consignment', 'retail' ), true ) ) {
			return new WP_Error( 'tra_ord_channel', 'channel is wholesale, consignment or retail.' );
		}
		$has_ref = isset( $in['invoice_ref'] );
		$ref     = $has_ref ? mb_substr( trim( sanitize_text_field( (string) $in['invoice_ref'] ) ), 0, 40 ) : '';
		$disc    = isset( $in['trade_discount'] ) && '' !== (string) $in['trade_discount'] ? (float) str_replace( ',', '.', (string) $in['trade_discount'] ) : null;
		if ( null !== $disc && ( $disc < 0 || $disc > 100 ) ) {
			return new WP_Error( 'tra_ord_disc', 'trade_discount is 0 to 100.' );
		}
		if ( '' === $date && '' === $channel && ! $has_ref && null === $disc ) {
			return new WP_Error( 'tra_ord_nothing', 'Give date, channel, invoice_ref or trade_discount.' );
		}

		$before = self::snapshot( $order );
		$after  = $before;
		if ( '' !== $date ) {
			$ts                    = self::noon( $date );
			$after['date_created'] = $date . ' 12:00';
			if ( '' !== $before['date_paid'] ) {
				$after['date_paid'] = $date . ' 12:00';
			}
			if ( '' !== $before['date_completed'] ) {
				$after['date_completed'] = $date . ' 12:00';
			}
		}
		if ( '' !== $channel ) {
			$after['rs_channel'] = self::channel_label( $channel );
			if ( 'retail' === $channel ) {
				$after['trade_discount'] = '';
			} else {
				$after['trade_discount'] = null !== $disc ? (string) $disc : ( '' !== $before['trade_discount'] ? $before['trade_discount'] : self::line_discount( $order ) );
			}
		} elseif ( null !== $disc ) {
			$after['trade_discount'] = (string) $disc;
		}
		if ( $has_ref ) {
			$after['invoice_ref'] = $ref;
		}
		$out = array(
			'dry_run'  => $dry,
			'order_id' => $order->get_id(),
			'before'   => $before,
			'after'    => $after,
			'changed'  => $before !== $after,
			'stock'    => 'unchanged',
		);
		if ( $dry || $before === $after ) {
			return $out;
		}

		if ( '' !== $date ) {
			$order->set_date_created( $ts );
			if ( '' !== $before['date_paid'] ) {
				$order->set_date_paid( $ts );
			}
			if ( '' !== $before['date_completed'] ) {
				$order->set_date_completed( $ts );
			}
		}
		foreach ( array( 'trade_discount' => '_tra_trade', 'rs_channel' => self::RS_CHANNEL, 'invoice_ref' => self::REF_META ) as $k => $meta ) {
			if ( $after[ $k ] === $before[ $k ] ) {
				continue;
			}
			if ( '' === $after[ $k ] ) {
				$order->delete_meta_data( $meta );
			} else {
				$order->update_meta_data( $meta, $after[ $k ] );
			}
		}
		$changes = array();
		foreach ( $after as $k => $v ) {
			if ( $v !== $before[ $k ] ) {
				$changes[] = $k . ': «' . $before[ $k ] . '» → «' . $v . '»';
			}
		}
		$order->add_order_note( __( 'Trade Accounts: διόρθωση στοιχείων παραγγελίας. ', 'trade-accounts' ) . implode( '; ', $changes ), 0, false );
		$order->save();
		do_action( 'rs_invalidate_cache' );
		do_action( 'tra_order_meta_set', $order->get_id(), $before, $after );
		$out['after'] = self::snapshot( wc_get_order( $order->get_id() ) );
		return $out;
	}

	/* =====================================================================
	 * Abilities
	 * =================================================================== */

	public static function ability_create( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		return self::create( $in, ! empty( $in['dry_run'] ) );
	}

	public static function ability_set_meta( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		return self::set_meta( $in, ! empty( $in['dry_run'] ) );
	}

	public static function ability_defs(): array {
		$date    = array(
			'type'        => 'string',
			'pattern'     => '^\d{4}-\d{2}-\d{2}$',
			'description' => 'Local date YYYY-MM-DD (not in the future).',
		);
		$channel = array(
			'type' => 'string',
			'enum' => array( 'wholesale', 'consignment', 'retail' ),
		);
		$text    = array(
			'type'      => 'string',
			'maxLength' => 120,
		);
		return array(
			'order-create'   => array(
				'label'       => 'Trade Accounts: create a wholesale order',
				'description' => 'Enters a sale invoiced outside the shop as a WooCommerce order with the right date and channel. Customer: trade_account_id (its billing data and discount) or billing (company or name, optional e-mail, phone, address, country). lines: product_id, qty and unit_price (VAT included) or discount_pct off the regular price (default: the account\'s discount, else 0). date (default today) sets date_created and, when paid, date_paid and date_completed. status pending, on-hold, processing or completed (default completed). channel wholesale (default; Revenue Splitter channel «Χονδρική», order meta _tra_trade), consignment («Παρακαταθήκες») or retail (the default channel). invoice_ref (e.g. TIM0158) goes to the order meta and note. payment_method (gateway id, or e.g. cash) and optional payment_method_title. rs_exclude {reason, ben, note} marks the whole order «Εκτός ποσοστών» in Revenue Splitter 1.23.0+. WooCommerce reduces the stock (statuses other than pending). No e-mail is sent unless notify = true. dry_run = true only returns the order it would create (lines with net, VAT, gross, stock before/after).',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'trade_account_id'     => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'billing'              => array(
							'type'                 => 'object',
							'properties'           => array(
								'first_name' => $text,
								'last_name'  => $text,
								'company'    => $text,
								'email'      => $text,
								'phone'      => $text,
								'address_1'  => $text,
								'address_2'  => $text,
								'city'       => $text,
								'state'      => $text,
								'postcode'   => $text,
								'country'    => $text,
							),
							'additionalProperties' => false,
						),
						'lines'                => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => self::MAX_LINES,
							'items'    => array(
								'type'                 => 'object',
								'properties'           => array(
									'product_id'   => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
									'qty'          => array(
										'type'    => 'integer',
										'minimum' => 1,
										'maximum' => self::MAX_QTY,
									),
									'unit_price'   => array( 'type' => array( 'string', 'number' ) ),
									'discount_pct' => array( 'type' => array( 'string', 'number' ) ),
								),
								'required'             => array( 'product_id', 'qty' ),
								'additionalProperties' => false,
							),
						),
						'payment_method'       => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'payment_method_title' => array(
							'type'      => 'string',
							'maxLength' => 80,
						),
						'invoice_ref'          => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'date'                 => $date,
						'status'               => array(
							'type' => 'string',
							'enum' => self::STATUSES,
						),
						'channel'              => $channel,
						'rs_exclude'           => array(
							'type'                 => 'object',
							'properties'           => array(
								'reason' => array(
									'type' => 'string',
									'enum' => array( 'author_buyout', 'internal', 'gift_shipped', 'other' ),
								),
								'ben'    => $text,
								'note'   => array(
									'type'      => 'string',
									'maxLength' => 300,
								),
							),
							'required'             => array( 'reason' ),
							'additionalProperties' => false,
						),
						'notify'               => array( 'type' => 'boolean' ),
						'dry_run'              => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'lines' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, false ),
				'run'         => array( __CLASS__, 'ability_create' ),
			),
			'order-set-meta' => array(
				'label'       => 'Trade Accounts: correct an order\'s date and channel',
				'description' => 'Corrects an existing order: date (sets date_created, and date_paid / date_completed when the order has them, at 12:00 local time), channel (wholesale «Χονδρική» or consignment «Παρακαταθήκες» set Revenue Splitter\'s _rs_channel and _tra_trade, the discount kept, given as trade_discount or worked out from the lines; retail removes both), invoice_ref, trade_discount. Never touches stock, lines or amounts. The old values go into an order note. dry_run = true only shows before and after.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'order_id'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'date'           => $date,
						'channel'        => $channel,
						'invoice_ref'    => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'trade_discount' => array( 'type' => array( 'string', 'number' ) ),
						'dry_run'        => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'order_id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'ability_set_meta' ),
			),
		);
	}
}
