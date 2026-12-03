<?php namespace TierPricingTable\Addons\RequestAQuote\Quotes;

use TierPricingTable\Addons\RequestAQuote\CPT\QuoteRequestCPT;
use WC_Order;

/**
 * The order screen of a quote: a "Quote" box with the end date, the message to the customer and the Send button,
 * and "Send quote to customer" in WooCommerce's order actions. Works on both order screens (HPOS and posts).
 */
class OrderAdmin {

	const NONCE = 'tpt_quote_order_box';

	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'addMetaBox' ), 30, 2 );
		add_action( 'woocommerce_process_shop_order_meta', array( $this, 'saveBox' ), 45 );
		add_action( 'woocommerce_process_shop_order_meta', array( $this, 'maybeSend' ), 60 );

		add_filter( 'woocommerce_order_actions', array( $this, 'addOrderAction' ), 10, 2 );
		add_action( 'woocommerce_order_action_tpt_send_quote', array( $this, 'sendFromOrderAction' ) );
	}

	/**
	 * @param  string  $postType
	 * @param  mixed  $postOrOrder
	 */
	public function addMetaBox( $postType, $postOrOrder = null ) {
		$order = $postOrOrder instanceof \WP_Post ? QuoteOrder::get( $postOrOrder->ID ) : QuoteOrder::get( $postOrOrder );

		if ( ! $order || ! QuoteOrder::isQuote( $order ) ) {
			return;
		}

		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';

		add_meta_box( 'tpt-quote-order', __( 'Quote', 'tier-pricing-table' ), array( $this, 'renderBox' ), $screen, 'side', 'high' );
	}

	/**
	 * @param  mixed  $postOrOrder
	 */
	public function renderBox( $postOrOrder ) {
		$order = $postOrOrder instanceof \WP_Post ? QuoteOrder::get( $postOrOrder->ID ) : QuoteOrder::get( $postOrOrder );

		if ( ! $order ) {
			return;
		}

		$isSent     = QuoteOrder::isSent( $order );
		$validUntil = QuoteOrder::getValidUntil( $order );

		if ( ! $isSent && '' === $validUntil ) {
			$validUntil = QuoteOrder::getDefaultValidUntil();
		}

		$requestId = QuoteOrder::getRequestId( $order );
		$canSend   = $order->has_status( array( QuoteOrder::STATUS, 'pending' ) );

		QuoteViews::include( 'admin/quote-order-box.php', array(
			'order'      => $order,
			'nonce'      => wp_create_nonce( self::NONCE ),
			'isSent'     => $isSent,
			'sentAt'     => (int) $order->get_meta( QuoteOrder::META_SENT_AT ),
			'validUntil' => $validUntil,
			'today'      => QuoteOrder::getToday(),
			'message'    => QuoteOrder::getMessage( $order ),
			'requestId'  => $requestId,
			'requestUrl' => $requestId ? admin_url( 'post.php?post=' . $requestId . '&action=edit' ) : '',
			'viewUrl'    => QuoteLinks::getViewUrl( $order ),
			'canSend'    => $canSend,
			'isQuote'    => $order->has_status( QuoteOrder::STATUS ),
			'isExpired'  => QuoteOrder::isExpired( $order ),
		) );
	}

	/**
	 * The box's end date and message, saved with the order.
	 *
	 * @param  int  $orderId
	 */
	public function saveBox( $orderId ) {
		if ( ! $this->isBoxPosted() ) {
			return;
		}

		$order = QuoteOrder::get( $orderId );

		if ( ! $order ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in isBoxPosted()
		$validUntil = isset( $_POST['tpt_quote_valid_until'] ) ? sanitize_text_field( wp_unslash( $_POST['tpt_quote_valid_until'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$message = isset( $_POST['tpt_quote_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['tpt_quote_message'] ) ) : '';

		$validUntil = QuoteOrder::isDate( $validUntil ) ? $validUntil : '';
		$changed    = QuoteOrder::getValidUntil( $order ) !== $validUntil;

		$order->update_meta_data( QuoteOrder::META_VALID_UNTIL, $validUntil );
		$order->update_meta_data( QuoteOrder::META_MESSAGE, $message );

		// a sent quote with a new end date (saved with Update, not sent again): its reminder and expiry move too
		if ( $changed && QuoteOrder::isSent( $order ) && $order->has_status( array( QuoteOrder::STATUS, 'pending' ) ) ) {
			$order->delete_meta_data( QuoteOrder::META_REMINDED_AT );
			$order->save();

			( new QuoteService() )->schedule( $order );

			return;
		}

		$order->save();
	}

	/**
	 * "Save and send quote" in the box: after WooCommerce saved the lines, totals and status.
	 *
	 * @param  int  $orderId
	 */
	public function maybeSend( $orderId ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in isBoxPosted()
		if ( ! $this->isBoxPosted() || empty( $_POST['tpt_send_quote'] ) ) {
			return;
		}

		$this->send( (int) $orderId );
	}

	/**
	 * @param  mixed  $actions
	 * @param  mixed  $order
	 */
	public function addOrderAction( $actions, $order = null ) {
		$actions = is_array( $actions ) ? $actions : array();

		if ( ! $order instanceof WC_Order && isset( $GLOBALS['theorder'] ) ) {
			$order = $GLOBALS['theorder'];
		}

		// quotes that can still be sent, and a new order the store is starting (it can be sent as a quote right away)
		if ( $order instanceof WC_Order && ( ( QuoteOrder::isQuote( $order ) && $order->has_status( array( QuoteOrder::STATUS, 'pending' ) ) ) || $order->has_status( 'auto-draft' ) ) ) {
			$actions['tpt_send_quote'] = QuoteOrder::isSent( $order ) ? __( 'Send quote to customer again', 'tier-pricing-table' ) : __( 'Send quote to customer', 'tier-pricing-table' );
		}

		return $actions;
	}

	/**
	 * @param  mixed  $order
	 */
	public function sendFromOrderAction( $order ) {
		// the box (if shown) already sent it on this save
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $order instanceof WC_Order && ! ( $this->isBoxPosted() && ! empty( $_POST['tpt_send_quote'] ) ) ) {
			$this->send( $order->get_id() );
		}
	}

	protected function send( int $orderId ) {
		// a fresh copy: WooCommerce saved lines, totals and status on this request
		$order = QuoteOrder::get( $orderId );

		if ( ! $order ) {
			return;
		}

		$validUntil = QuoteOrder::getValidUntil( $order );

		// never sent and no date chosen: the store's default
		if ( '' === $validUntil && ! QuoteOrder::isSent( $order ) && ! $this->isBoxPosted() ) {
			$validUntil = QuoteOrder::getDefaultValidUntil();
		}

		$result = ( new QuoteService() )->send( $order, $validUntil, QuoteOrder::getMessage( $order ) );

		if ( is_wp_error( $result ) && class_exists( 'WC_Admin_Meta_Boxes' ) ) {
			\WC_Admin_Meta_Boxes::add_error( $result->get_error_message() );
		}
	}

	protected function isBoxPosted(): bool {
		return isset( $_POST['tpt_quote_box_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tpt_quote_box_nonce'] ) ), self::NONCE ) && current_user_can( 'edit_shop_orders' );
	}

	/**
	 * The request's status names, for the box.
	 */
	public static function getRequestStatusLabel( int $requestId ): string {
		$status = $requestId ? (string) get_post_status( $requestId ) : '';

		return '' !== $status ? QuoteRequestCPT::getStatusLabel( $status ) : '';
	}
}
