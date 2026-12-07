<?php
/**
 * Revenue Splitter — «Εκτός ποσοστών»: orders and order lines left out of
 * the split (1.23.0).
 *
 * Asked by Chris on 2026-12-07 (Γλαρόλυκοι, inbox entry
 * glarolykoi-20261207-rsx, Part A). Some sales must not be split: an
 * author buying out copies of their own book, staff or internal sales,
 * gifts that still need an order for shipping. Until 1.22.x the only way
 * was to enter the book as a fee line, so the order had no product line.
 *
 *  - Flag: a whole order (order meta _rs_exclude = 'all') or some of its
 *    product lines (order meta 'lines' + line meta _rs_exclude = '1').
 *    One reason per order (_rs_exclude_reason: author_buyout, internal,
 *    gift_shipped, other), an optional note and, for an author buyout, the
 *    beneficiary (_rs_exclude_ben). Set in the order screen (box «Revenue
 *    Splitter: εκτός ποσοστών») or with the ability
 *    revenue-splitter/order-exclude (dry run, permission, Site Bridge's
 *    audit log). The meta keys start with "_", so REST cannot write them.
 *  - Effect: RS_Reports leaves the flagged lines out of the products, the
 *    channels and every beneficiary's share (so out of balances, monthly
 *    statements and the portal), and lists them in a separate block
 *    «Εκτός ποσοστών» so the totals still reconcile with the WooCommerce
 *    sales. Stock is WooCommerce's, as for any order.
 *  - Author buyout: while the order is paid (processing / completed) every
 *    flagged line becomes one «Αγορά από τον συγγραφέα» movement of the
 *    copies register (RS_Copies), linked to the order and the line (line
 *    meta _rs_copy_mv), «payment separate» (the money is the order's) and
 *    with no stock change of its own («stock handled by the order»). The
 *    sync is idempotent: it runs on every status change, refund, save and
 *    ability call and only adds what is missing or undoes what no longer
 *    holds (cancelled, refunded, flag removed, quantity refunded).
 *  - Log: every change writes an order note and a line of the RS log
 *    (option rs_exclude_log, the latest 500), and fires
 *    rs_order_exclusion_changed.
 *
 * @package RevenueSplitter
 */

defined( 'ABSPATH' ) || exit;

final class RS_Exclude {

	const META        = '_rs_exclude';
	const META_REASON = '_rs_exclude_reason';
	const META_NOTE   = '_rs_exclude_note';
	const META_BEN    = '_rs_exclude_ben';
	const META_MV     = '_rs_copy_mv';
	const LOG         = 'rs_exclude_log';
	const LOG_MAX     = 500;
	const NOTE_MAX    = 300;
	const NONCE       = 'rs_exclude_box';
	const PAID        = array( 'processing', 'completed' );

	/** @var bool True while sync() runs (no loop through the hooks it causes). */
	private static $busy = false;

	public static function init(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 30 );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save_box' ), 50, 1 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status' ), 20, 4 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_refund' ), 20, 2 );
		add_action( 'woocommerce_refund_deleted', array( __CLASS__, 'on_refund_deleted' ), 20, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hide_item_meta' ) );
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'line_badge' ), 10, 2 );
	}

	/** Reason => label. */
	public static function reasons(): array {
		return array(
			'author_buyout' => __( 'Αγορά αντιτύπων από τον συγγραφέα', 'revenue-splitter' ),
			'internal'      => __( 'Εσωτερική πώληση / προσωπικό', 'revenue-splitter' ),
			'gift_shipped'  => __( 'Δώρο που αποστέλλεται', 'revenue-splitter' ),
			'other'         => __( 'Άλλο', 'revenue-splitter' ),
		);
	}

	/* =====================================================================
	 * Reading the flag
	 * =================================================================== */

	/** 'all', 'lines' or '' for an order. */
	public static function mode( WC_Order $order ): string {
		$m = (string) $order->get_meta( self::META );
		return in_array( $m, array( 'all', 'lines' ), true ) ? $m : '';
	}

	/** Whether a product line of the order is left out of the split. */
	public static function is_excluded( WC_Order $order, $item ): bool {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return false;
		}
		$mode = self::mode( $order );
		if ( 'all' === $mode ) {
			return true;
		}
		return 'lines' === $mode && '1' === (string) $item->get_meta( self::META );
	}

	public static function reason( WC_Order $order ): string {
		$r = sanitize_key( (string) $order->get_meta( self::META_REASON ) );
		return isset( self::reasons()[ $r ] ) ? $r : 'other';
	}

	public static function reason_label( string $r ): string {
		$all = self::reasons();
		return $all[ $r ] ?? $all['other'];
	}

	/* =====================================================================
	 * Changing the flag
	 * =================================================================== */

	/** The order, if it is a real order (not a refund), else an error. */
	private static function order( int $id ) {
		$order = $id > 0 ? wc_get_order( $id ) : false;
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund || 'shop_order' !== $order->get_type() ) {
			return new WP_Error( 'rs_ex_order', __( 'Η παραγγελία δεν βρέθηκε.', 'revenue-splitter' ) );
		}
		return $order;
	}

	/** @return WC_Order_Item_Product[] item id => line. */
	private static function lines( WC_Order $order ): array {
		$out = array();
		foreach ( $order->get_items( 'line_item' ) as $id => $item ) {
			if ( $item instanceof WC_Order_Item_Product ) {
				$out[ (int) $id ] = $item;
			}
		}
		return $out;
	}

	/**
	 * Sets or removes the flag. $in: exclude (bool, default true), all
	 * (bool), line_ids (int[]), reason, note, ben. With exclude false and
	 * no line_ids (or all) every flag of the order goes; with line_ids only
	 * those lines. $dry only shows what would change.
	 *
	 * @return array|WP_Error {dry_run, order_id, status, mode_before, mode_after, reason, ben, lines[], movements[], changed}
	 */
	public static function apply( int $order_id, array $in, bool $dry = false ) {
		$order = self::order( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$lines = self::lines( $order );
		if ( empty( $lines ) ) {
			return new WP_Error( 'rs_ex_lines', __( 'Η παραγγελία δεν έχει γραμμές προϊόντων.', 'revenue-splitter' ) );
		}
		$exclude = ! isset( $in['exclude'] ) || (bool) $in['exclude'];
		$all     = ! empty( $in['all'] );
		$ids     = array();
		foreach ( isset( $in['line_ids'] ) && is_array( $in['line_ids'] ) ? $in['line_ids'] : array() as $v ) {
			$v = absint( $v );
			if ( $v <= 0 ) {
				continue;
			}
			if ( ! isset( $lines[ $v ] ) ) {
				/* translators: %d: line id */
				return new WP_Error( 'rs_ex_line', sprintf( __( 'Η γραμμή %d δεν είναι γραμμή προϊόντος αυτής της παραγγελίας.', 'revenue-splitter' ), $v ) );
			}
			$ids[ $v ] = true;
		}

		$before_mode = self::mode( $order );
		$before      = array();
		foreach ( $lines as $id => $item ) {
			$before[ $id ] = self::is_excluded( $order, $item );
		}

		$reason = self::reason( $order );
		$note   = (string) $order->get_meta( self::META_NOTE );
		$ben    = (string) $order->get_meta( self::META_BEN );
		$after  = $before;

		if ( $exclude ) {
			if ( ! $all && empty( $ids ) ) {
				return new WP_Error( 'rs_ex_what', __( 'Διάλεξε ολόκληρη την παραγγελία ή τις γραμμές που μένουν εκτός ποσοστών.', 'revenue-splitter' ) );
			}
			$r = isset( $in['reason'] ) ? sanitize_key( (string) $in['reason'] ) : '';
			if ( ! isset( self::reasons()[ $r ] ) ) {
				return new WP_Error( 'rs_ex_reason', __( 'Διάλεξε αιτία: αγορά από τον συγγραφέα, εσωτερική πώληση, δώρο ή άλλο.', 'revenue-splitter' ) );
			}
			$reason = $r;
			$note   = isset( $in['note'] ) ? mb_substr( trim( sanitize_textarea_field( (string) $in['note'] ) ), 0, self::NOTE_MAX ) : $note;
			$ben    = isset( $in['ben'] ) ? trim( sanitize_text_field( (string) $in['ben'] ) ) : $ben;
			if ( 'author_buyout' !== $reason ) {
				$ben = '';
			}
			if ( '' !== $ben && ! in_array( $ben, RS_Beneficiaries::collect_names(), true ) ) {
				return new WP_Error( 'rs_ex_ben', __( 'Ο δικαιούχος δεν υπάρχει στο Revenue Splitter.', 'revenue-splitter' ) );
			}
			$mode = $all ? 'all' : 'lines';
			foreach ( $lines as $id => $item ) {
				$after[ $id ] = $all || isset( $ids[ $id ] );
			}
		} else {
			foreach ( $lines as $id => $item ) {
				$after[ $id ] = ( $all || empty( $ids ) ) ? false : ( $before[ $id ] && ! isset( $ids[ $id ] ) );
			}
			$mode = in_array( true, $after, true ) ? ( in_array( false, $after, true ) ? 'lines' : $before_mode ) : '';
			if ( 'all' === $mode && in_array( false, $after, true ) ) {
				$mode = 'lines';
			}
		}

		$rows = array();
		foreach ( $lines as $id => $item ) {
			$rows[] = array(
				'line_id'    => $id,
				'product_id' => (int) $item->get_product_id(),
				'title'      => wp_strip_all_tags( (string) $item->get_name() ),
				'qty'        => (int) $item->get_quantity(),
				'gross'      => round( (float) $item->get_total() + (float) $item->get_total_tax(), 2 ),
				'before'     => $before[ $id ],
				'after'      => $after[ $id ],
			);
		}
		$changed = $before_mode !== $mode || $before !== $after
			|| ( '' !== $mode && ( self::reason( $order ) !== $reason || (string) $order->get_meta( self::META_NOTE ) !== $note || (string) $order->get_meta( self::META_BEN ) !== $ben ) )
			|| ( '' !== $mode && '' === (string) $order->get_meta( self::META_REASON ) );

		$out = array(
			'dry_run'     => $dry,
			'order_id'    => $order->get_id(),
			'status'      => $order->get_status(),
			'mode_before' => $before_mode,
			'mode_after'  => $mode,
			'reason'      => '' !== $mode ? $reason : '',
			'ben'         => '' !== $mode ? $ben : '',
			'lines'       => $rows,
			'changed'     => $changed,
		);
		if ( $dry ) {
			$out['movements'] = self::plan( $order, $mode, $after, $reason, $ben );
			return $out;
		}

		if ( $changed ) {
			if ( '' === $mode ) {
				$order->delete_meta_data( self::META );
				$order->delete_meta_data( self::META_REASON );
				$order->delete_meta_data( self::META_NOTE );
				$order->delete_meta_data( self::META_BEN );
			} else {
				$order->update_meta_data( self::META, $mode );
				$order->update_meta_data( self::META_REASON, $reason );
				$order->update_meta_data( self::META_NOTE, $note );
				$order->update_meta_data( self::META_BEN, $ben );
			}
			foreach ( $lines as $id => $item ) {
				if ( 'lines' === $mode && $after[ $id ] ) {
					$item->update_meta_data( self::META, '1' );
				} else {
					$item->delete_meta_data( self::META );
				}
				$item->save();
			}
			$order->save();

			$flagged = array();
			foreach ( $rows as $r ) {
				if ( $r['after'] ) {
					$flagged[] = $r['qty'] . '× ' . $r['title'];
				}
			}
			if ( '' === $mode ) {
				$text = __( 'Revenue Splitter: η παραγγελία μετράει ξανά κανονικά στα ποσοστά.', 'revenue-splitter' );
			} else {
				/* translators: 1: reason, 2: lines, 3: beneficiary or empty */
				$text = sprintf( __( 'Revenue Splitter: εκτός ποσοστών (%1$s): %2$s%3$s.', 'revenue-splitter' ), self::reason_label( $reason ), implode( ', ', $flagged ), '' !== $ben ? ' · ' . $ben : '' );
				if ( '' !== $note ) {
					$text .= ' ' . $note;
				}
			}
			self::log( $order, 'flag', $text );
			do_action( 'rs_invalidate_cache' );
			do_action( 'rs_order_exclusion_changed', $order->get_id(), $mode, $reason );
		}

		$out['movements'] = self::sync( $order );
		return $out;
	}

	/* =====================================================================
	 * Author buyout: copies movements linked to the order
	 * =================================================================== */

	private static function is_paid( WC_Order $order ): bool {
		return in_array( $order->get_status(), self::PAID, true );
	}

	/** Copies of a line still sold (quantity minus refunded quantity). */
	private static function kept_qty( WC_Order $order, int $item_id, WC_Order_Item_Product $item ): int {
		return max( 0, (int) $item->get_quantity() - abs( (int) $order->get_qty_refunded_for_item( $item_id ) ) );
	}

	/** The local date the order was paid (else created). */
	private static function paid_date( WC_Order $order ): string {
		$d = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
		if ( ! $d ) {
			return ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		}
		return $d->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	}

	/**
	 * The movements the order should have now: line id => {qty, unit, ben, pid, date}.
	 *
	 * @param bool[] $flags line id => excluded.
	 */
	private static function wanted( WC_Order $order, string $mode, array $flags, string $reason, string $ben ): array {
		$out = array();
		if ( '' === $mode || 'author_buyout' !== $reason || '' === $ben || ! self::is_paid( $order ) ) {
			return $out;
		}
		foreach ( self::lines( $order ) as $id => $item ) {
			if ( empty( $flags[ $id ] ) ) {
				continue;
			}
			$qty = self::kept_qty( $order, $id, $item );
			$all = (int) $item->get_quantity();
			$pid = (int) $item->get_product_id();
			if ( $qty < 1 || $all < 1 || $pid <= 0 ) {
				continue;
			}
			$unit = round( ( (float) $item->get_total() + (float) $item->get_total_tax() ) / $all, 2 );
			if ( $unit <= 0 ) {
				continue; // A free line is no purchase.
			}
			$out[ $id ] = array(
				'qty'  => $qty,
				'unit' => $unit,
				'ben'  => $ben,
				'pid'  => $pid,
				'date' => self::paid_date( $order ),
			);
		}
		return $out;
	}

	/** Whether an existing movement matches what is wanted. */
	private static function same( ?array $m, array $w ): bool {
		return null !== $m && empty( $m['undone'] )
			&& (int) $m['qty'] === (int) $w['qty']
			&& (int) $m['pid'] === (int) $w['pid']
			&& (string) ( $m['ben'] ?? '' ) === (string) $w['ben']
			&& abs( (float) ( $m['unit'] ?? 0 ) - (float) $w['unit'] ) < 0.005;
	}

	/** What sync() would do with the given flags: a list of {line_id, action, movement, qty}. */
	private static function plan( WC_Order $order, string $mode, array $flags, string $reason, string $ben ): array {
		$want = self::wanted( $order, $mode, $flags, $reason, $ben );
		$out  = array();
		foreach ( self::lines( $order ) as $id => $item ) {
			$mv  = (int) $item->get_meta( self::META_MV );
			$cur = $mv > 0 ? RS_Copies::get( $mv ) : null;
			$on  = null !== $cur && empty( $cur['undone'] );
			$w   = $want[ $id ] ?? null;
			if ( null !== $w && self::same( $cur, $w ) ) {
				$out[] = array( 'line_id' => $id, 'action' => 'keep', 'movement' => $mv, 'qty' => (int) $w['qty'] );
				continue;
			}
			if ( $on ) {
				$out[] = array( 'line_id' => $id, 'action' => 'undo', 'movement' => $mv, 'qty' => (int) $cur['qty'] );
			}
			if ( null !== $w ) {
				$out[] = array( 'line_id' => $id, 'action' => 'add', 'movement' => 0, 'qty' => (int) $w['qty'] );
			}
		}
		return $out;
	}

	/**
	 * Brings the order's linked movements in line with its flag and state.
	 * Safe to call any number of times.
	 *
	 * @return array[] What was done: {line_id, action, movement, qty}.
	 */
	public static function sync( WC_Order $order ): array {
		if ( self::$busy ) {
			return array();
		}
		$lines = self::lines( $order );
		$has   = false;
		foreach ( $lines as $item ) {
			if ( (int) $item->get_meta( self::META_MV ) > 0 ) {
				$has = true;
				break;
			}
		}
		$mode = self::mode( $order );
		if ( '' === $mode && ! $has ) {
			return array();
		}
		self::$busy = true;
		$done       = array();
		try {
			$flags = array();
			foreach ( $lines as $id => $item ) {
				$flags[ $id ] = self::is_excluded( $order, $item );
			}
			$reason = self::reason( $order );
			$ben    = (string) $order->get_meta( self::META_BEN );
			$want   = self::wanted( $order, $mode, $flags, $reason, $ben );
			foreach ( $lines as $id => $item ) {
				$mv  = (int) $item->get_meta( self::META_MV );
				$cur = $mv > 0 ? RS_Copies::get( $mv ) : null;
				$w   = $want[ $id ] ?? null;
				if ( null !== $w && self::same( $cur, $w ) ) {
					continue;
				}
				if ( null !== $cur && empty( $cur['undone'] ) ) {
					$u = RS_Copies::undo( $mv, true );
					if ( ! is_wp_error( $u ) ) {
						$done[] = array( 'line_id' => $id, 'action' => 'undo', 'movement' => $mv, 'qty' => (int) $cur['qty'] );
					}
				}
				if ( null === $w ) {
					if ( $mv > 0 ) {
						$item->delete_meta_data( self::META_MV );
						$item->save();
					}
					continue;
				}
				$res = RS_Copies::add(
					array(
						'date'       => $w['date'],
						'product'    => $w['pid'],
						'qty'        => $w['qty'],
						'type'       => 'author_buy',
						'ben'        => $w['ben'],
						'unit_price' => $w['unit'],
						'payment'    => 'separate',
						/* translators: %d: order number */
						'note'       => sprintf( __( 'Παραγγελία #%s', 'revenue-splitter' ), $order->get_order_number() ),
					),
					false,
					array(
						'order' => $order->get_id(),
						'item'  => $id,
					)
				);
				if ( is_wp_error( $res ) ) {
					self::log( $order, 'error', __( 'Revenue Splitter: η κίνηση αντιτύπων δεν καταχωρήθηκε: ', 'revenue-splitter' ) . $res->get_error_message() );
					continue;
				}
				$new = (int) $res['movement']['id'];
				$item->update_meta_data( self::META_MV, (string) $new );
				$item->save();
				$done[] = array( 'line_id' => $id, 'action' => 'add', 'movement' => $new, 'qty' => (int) $w['qty'] );
			}
			foreach ( $done as $d ) {
				$text = 'add' === $d['action']
					/* translators: 1: movement number, 2: copies */
					? sprintf( __( 'Revenue Splitter: κίνηση αντιτύπων #%1$d (αγορά από τον συγγραφέα, %2$d αντίτυπα). Το απόθεμα το κινεί η παραγγελία.', 'revenue-splitter' ), $d['movement'], $d['qty'] )
					/* translators: 1: movement number, 2: copies */
					: sprintf( __( 'Revenue Splitter: η κίνηση αντιτύπων #%1$d (%2$d αντίτυπα) αναιρέθηκε.', 'revenue-splitter' ), $d['movement'], $d['qty'] );
				self::log( $order, $d['action'], $text );
			}
			if ( $done ) {
				do_action( 'rs_invalidate_cache' );
			}
		} finally {
			self::$busy = false;
		}
		return $done;
	}

	/* =====================================================================
	 * Hooks
	 * =================================================================== */

	public static function on_status( $order_id, $from = '', $to = '', $order = null ): void {
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( $order instanceof WC_Order && 'shop_order' === $order->get_type() ) {
			self::sync( $order );
		}
	}

	public static function on_refund( $order_id, $refund_id = 0 ): void {
		self::on_status( $order_id );
	}

	public static function on_refund_deleted( $refund_id, $order_id = 0 ): void {
		if ( (int) $order_id > 0 ) {
			self::on_status( $order_id );
		}
	}

	public static function hide_item_meta( $keys ): array {
		$keys   = is_array( $keys ) ? $keys : array();
		$keys[] = self::META;
		$keys[] = self::META_MV;
		return $keys;
	}

	/** A small mark under an excluded line in the order screen. */
	public static function line_badge( $item_id, $item ): void {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return;
		}
		$order = $item->get_order();
		if ( ! $order instanceof WC_Order || ! self::is_excluded( $order, $item ) ) {
			return;
		}
		$mv = (int) $item->get_meta( self::META_MV );
		echo '<div class="rs-ex-badge" style="margin-top:4px;color:#8a4b00;font-size:12px;">';
		echo esc_html( __( 'Εκτός ποσοστών', 'revenue-splitter' ) . ' · ' . self::reason_label( self::reason( $order ) ) );
		if ( $mv > 0 ) {
			/* translators: %d: movement number */
			echo ' · ' . esc_html( sprintf( __( 'κίνηση αντιτύπων #%d', 'revenue-splitter' ), $mv ) );
		}
		echo '</div>';
	}

	/* =====================================================================
	 * Log
	 * =================================================================== */

	private static function log( WC_Order $order, string $action, string $text ): void {
		$order->add_order_note( $text, 0, false );
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				't' => gmdate( 'c' ),
				'o' => $order->get_id(),
				'a' => $action,
				'x' => $text,
				'u' => get_current_user_id(),
			)
		);
		update_option( self::LOG, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	/** The latest log lines, optionally of one order. */
	public static function log_rows( int $order_id = 0, int $limit = 50 ): array {
		$log = get_option( self::LOG, array() );
		$out = array();
		foreach ( is_array( $log ) ? $log : array() as $l ) {
			if ( ! is_array( $l ) || ( $order_id > 0 && (int) ( $l['o'] ?? 0 ) !== $order_id ) ) {
				continue;
			}
			$out[] = array(
				'time'     => (string) ( $l['t'] ?? '' ),
				'order_id' => (int) ( $l['o'] ?? 0 ),
				'action'   => (string) ( $l['a'] ?? '' ),
				'text'     => (string) ( $l['x'] ?? '' ),
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/* =====================================================================
	 * Order screen box
	 * =================================================================== */

	public static function meta_box(): void {
		if ( ! current_user_can( RS_Admin_UI::CAP ) ) {
			return;
		}
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'rs-exclude', __( 'Revenue Splitter: εκτός ποσοστών', 'revenue-splitter' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'default' );
		}
	}

	public static function render_box( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order instanceof WP_Post ? $post_or_order->ID : 0 );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$mode   = self::mode( $order );
		$reason = '' !== $mode ? self::reason( $order ) : '';
		$ben    = (string) $order->get_meta( self::META_BEN );
		$note   = (string) $order->get_meta( self::META_NOTE );
		$lines  = self::lines( $order );
		wp_nonce_field( self::NONCE, 'rs_ex_nonce' );
		?>
		<p style="margin-top:0;"><small><?php esc_html_e( 'Γραμμές εκτός ποσοστών δεν πιστώνονται σε κανέναν δικαιούχο. Το απόθεμα κινείται κανονικά από την παραγγελία.', 'revenue-splitter' ); ?></small></p>
		<p>
			<label><input type="radio" name="rs_ex_mode" value="" <?php checked( '', $mode ); ?> /> <?php esc_html_e( 'Κανονικά στα ποσοστά', 'revenue-splitter' ); ?></label><br />
			<label><input type="radio" name="rs_ex_mode" value="all" <?php checked( 'all', $mode ); ?> /> <?php esc_html_e( 'Ολόκληρη η παραγγελία εκτός ποσοστών', 'revenue-splitter' ); ?></label><br />
			<label><input type="radio" name="rs_ex_mode" value="lines" <?php checked( 'lines', $mode ); ?> /> <?php esc_html_e( 'Μόνο οι γραμμές:', 'revenue-splitter' ); ?></label>
		</p>
		<p style="margin-left:18px;">
			<?php foreach ( $lines as $id => $item ) : ?>
				<label><input type="checkbox" name="rs_ex_lines[]" value="<?php echo esc_attr( (string) $id ); ?>" <?php checked( 'lines' === $mode && '1' === (string) $item->get_meta( self::META ) ); ?> /> <?php echo esc_html( (int) $item->get_quantity() . '× ' . wp_strip_all_tags( (string) $item->get_name() ) ); ?></label><br />
			<?php endforeach; ?>
		</p>
		<p>
			<label for="rs-ex-reason"><strong><?php esc_html_e( 'Αιτία', 'revenue-splitter' ); ?></strong></label><br />
			<select id="rs-ex-reason" name="rs_ex_reason" style="width:100%;">
				<option value=""><?php esc_html_e( '— Διάλεξε —', 'revenue-splitter' ); ?></option>
				<?php foreach ( self::reasons() as $k => $label ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $reason, $k ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="rs-ex-ben"><strong><?php esc_html_e( 'Δικαιούχος (αγορά από τον συγγραφέα)', 'revenue-splitter' ); ?></strong></label><br />
			<select id="rs-ex-ben" name="rs_ex_ben" style="width:100%;">
				<option value=""><?php esc_html_e( '— Διάλεξε —', 'revenue-splitter' ); ?></option>
				<?php foreach ( RS_Beneficiaries::collect_names() as $n ) : ?>
					<option value="<?php echo esc_attr( $n ); ?>" <?php selected( $ben, $n ); ?>><?php echo esc_html( $n ); ?></option>
				<?php endforeach; ?>
			</select>
			<small><?php esc_html_e( 'Όταν η παραγγελία πληρωθεί, καταχωρείται αυτόματα κίνηση «Αγορά από τον συγγραφέα» στο μητρώο αντιτύπων, χωρίς δεύτερη αλλαγή αποθέματος.', 'revenue-splitter' ); ?></small>
		</p>
		<p>
			<label for="rs-ex-note"><strong><?php esc_html_e( 'Σημείωση', 'revenue-splitter' ); ?></strong></label><br />
			<input type="text" id="rs-ex-note" name="rs_ex_note" maxlength="<?php echo esc_attr( (string) self::NOTE_MAX ); ?>" value="<?php echo esc_attr( $note ); ?>" style="width:100%;" />
		</p>
		<?php
		$log = self::log_rows( $order->get_id(), 5 );
		if ( $log ) {
			echo '<p><strong>' . esc_html__( 'Ιστορικό', 'revenue-splitter' ) . '</strong></p><ul style="margin:0;">';
			foreach ( $log as $l ) {
				echo '<li><small>' . esc_html( get_date_from_gmt( $l['time'], 'd/m/Y H:i' ) . ' · ' . $l['text'] ) . '</small></li>';
			}
			echo '</ul>';
		}
	}

	public static function save_box( $order_id ): void {
		if ( ! isset( $_POST['rs_ex_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['rs_ex_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( RS_Admin_UI::CAP ) ) {
			return;
		}
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$mode = isset( $_POST['rs_ex_mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['rs_ex_mode'] ) ) : '';
		$ids  = isset( $_POST['rs_ex_lines'] ) && is_array( $_POST['rs_ex_lines'] ) ? array_map( 'absint', wp_unslash( $_POST['rs_ex_lines'] ) ) : array();
		if ( 'all' === $mode || ( 'lines' === $mode && $ids ) ) {
			$res = self::apply(
				(int) $order_id,
				array(
					'exclude'  => true,
					'all'      => 'all' === $mode,
					'line_ids' => 'lines' === $mode ? $ids : array(),
					'reason'   => isset( $_POST['rs_ex_reason'] ) ? sanitize_key( wp_unslash( (string) $_POST['rs_ex_reason'] ) ) : '',
					'ben'      => isset( $_POST['rs_ex_ben'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['rs_ex_ben'] ) ) : '',
					'note'     => isset( $_POST['rs_ex_note'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['rs_ex_note'] ) ) : '',
				)
			);
		} elseif ( '' !== self::mode( $order ) ) {
			$res = self::apply( (int) $order_id, array( 'exclude' => false, 'all' => true ) );
		} else {
			return;
		}
		if ( is_wp_error( $res ) && class_exists( 'WC_Admin_Meta_Boxes' ) ) {
			WC_Admin_Meta_Boxes::add_error( 'Revenue Splitter: ' . $res->get_error_message() );
		}
	}

	/* =====================================================================
	 * Ability revenue-splitter/order-exclude
	 * =================================================================== */

	public static function ability( $in = null ) {
		$in  = is_array( $in ) ? $in : array();
		$res = self::apply( isset( $in['order_id'] ) ? absint( $in['order_id'] ) : 0, $in, ! empty( $in['dry_run'] ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$res['log'] = $res['dry_run'] ? array() : self::log_rows( (int) $res['order_id'], 10 );
		return $res;
	}
}
