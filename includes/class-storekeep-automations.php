<?php
/**
 * Store events that create (and close) tasks.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Storekeep_Automations {

	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'order_status_changed' ), 20, 3 );
		add_action( 'woocommerce_low_stock', array( __CLASS__, 'low_stock' ) );
		add_action( 'woocommerce_no_stock', array( __CLASS__, 'out_of_stock' ) );
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'stock_changed' ) );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'stock_changed' ) );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'order_refunded' ), 20, 2 );
		add_action( 'comment_post', array( __CLASS__, 'review_posted' ), 20, 3 );
	}

	/** Due date N days from today, in the store's timezone. */
	private static function due_in( $days ) {
		return wp_date( 'Y-m-d', time() + absint( $days ) * DAY_IN_SECONDS );
	}

	/** Create a task for a trigger unless one is already open for the same object. */
	private static function make( $trigger, $object_type, $object_id, $title, $description ) {
		$conf = Storekeep_Settings::trigger( $trigger );
		if ( empty( $conf['enabled'] ) || Storekeep_Tasks::find_open( $trigger, $object_type, $object_id ) ) {
			return 0;
		}
		$data = apply_filters(
			'storekeep_auto_task',
			array(
				'title'       => $title,
				'description' => $description,
				'priority'    => $conf['priority'],
				'assignee'    => $conf['assignee'],
				'due_date'    => self::due_in( $conf['due_days'] ),
				'source'      => $trigger,
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'created_by'  => 0,
			),
			$trigger,
			$object_id
		);
		return $data ? (int) Storekeep_Tasks::create( $data ) : 0;
	}

	public static function order_status_changed( $order_id, $from, $to ) {
		$settings = Storekeep_Settings::get();

		if ( 'completed' === $to && ! empty( $settings['auto_close_order'] ) ) {
			Storekeep_Tasks::close_for( 'order', $order_id, array( 'order' ) );
			return;
		}
		if ( ! in_array( $to, (array) $settings['order']['statuses'], true ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			return;
		}

		$lines = array();
		foreach ( $order->get_items() as $item ) {
			$lines[] = sprintf( '%s × %d', $item->get_name(), $item->get_quantity() );
		}
		$customer = trim( $order->get_formatted_billing_full_name() );
		$shipping = $order->get_shipping_method();

		$description = implode( "\n", $lines );
		if ( $shipping ) {
			/* translators: %s: shipping method */
			$description .= "\n\n" . sprintf( __( 'Shipping: %s', 'storekeep' ), $shipping );
		}
		if ( $order->get_customer_note() ) {
			/* translators: %s: note from the customer */
			$description .= "\n" . sprintf( __( 'Customer note: %s', 'storekeep' ), $order->get_customer_note() );
		}

		self::make(
			'order',
			'order',
			$order_id,
			$customer
				/* translators: 1: order number, 2: customer name */
				? sprintf( __( 'Fulfil order #%1$s for %2$s', 'storekeep' ), $order->get_order_number(), $customer )
				/* translators: %s: order number */
				: sprintf( __( 'Fulfil order #%s', 'storekeep' ), $order->get_order_number() ),
			$description
		);
	}

	public static function low_stock( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		self::make(
			'low_stock',
			'product',
			$product->get_id(),
			/* translators: 1: product name, 2: stock left */
			sprintf( __( 'Restock %1$s (%2$d left)', 'storekeep' ), $product->get_name(), (int) $product->get_stock_quantity() ),
			$product->get_sku() ? sprintf( 'SKU: %s', $product->get_sku() ) : ''
		);
	}

	public static function out_of_stock( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		// The urgent task replaces the low-stock one.
		Storekeep_Tasks::close_for( 'product', $product->get_id(), array( 'low_stock' ) );
		self::make(
			'out_of_stock',
			'product',
			$product->get_id(),
			/* translators: %s: product name */
			sprintf( __( 'Out of stock: %s', 'storekeep' ), $product->get_name() ),
			$product->get_sku() ? sprintf( 'SKU: %s', $product->get_sku() ) : ''
		);
	}

	/** Stock went back up above the low-stock level: close the stock tasks. */
	public static function stock_changed( $product ) {
		$settings = Storekeep_Settings::get();
		if ( empty( $settings['auto_close_stock'] ) || ! $product instanceof WC_Product || ! $product->managing_stock() ) {
			return;
		}
		$threshold = wc_get_low_stock_amount( $product );
		if ( (int) $product->get_stock_quantity() > $threshold ) {
			Storekeep_Tasks::close_for( 'product', $product->get_id(), array( 'low_stock', 'out_of_stock' ) );
		}
	}

	public static function order_refunded( $order_id, $refund_id ) {
		$order  = wc_get_order( $order_id );
		$refund = wc_get_order( $refund_id );
		if ( ! $order || ! $refund ) {
			return;
		}
		$amount = html_entity_decode( wp_strip_all_tags( wc_price( $refund->get_amount(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );
		self::make(
			'refund',
			'order',
			$order_id,
			/* translators: 1: amount, 2: order number */
			sprintf( __( 'Check refund of %1$s on order #%2$s', 'storekeep' ), $amount, $order->get_order_number() ),
			$refund->get_reason() ? sprintf( /* translators: %s: refund reason */ __( 'Reason: %s', 'storekeep' ), $refund->get_reason() ) : ''
		);
	}

	public static function review_posted( $comment_id, $approved, $data ) {
		if ( 'spam' === $approved || empty( $data['comment_post_ID'] ) || 'product' !== get_post_type( $data['comment_post_ID'] ) ) {
			return;
		}
		if ( isset( $data['comment_type'] ) && ! in_array( $data['comment_type'], array( 'review', '' ), true ) ) {
			return;
		}
		$rating = (int) get_comment_meta( $comment_id, 'rating', true );
		$conf   = Storekeep_Settings::trigger( 'review' );
		if ( $rating && $rating > (int) $conf['max_rating'] ) {
			return;
		}
		$product = wc_get_product( $data['comment_post_ID'] );
		$name    = $product ? $product->get_name() : get_the_title( $data['comment_post_ID'] );
		self::make(
			'review',
			'review',
			$comment_id,
			$rating
				/* translators: 1: product name, 2: star rating */
				? sprintf( __( 'Reply to review of %1$s (%2$d/5)', 'storekeep' ), $name, $rating )
				/* translators: %s: product name */
				: sprintf( __( 'Reply to review of %s', 'storekeep' ), $name ),
			wp_trim_words( isset( $data['comment_content'] ) ? $data['comment_content'] : '', 60 )
		);
	}
}
