<?php namespace TierPricingTable\Addons\RequestAQuote\Quotes;

use WC_Order;

/**
 * WooCommerce's payment page for a quote: "Accept and pay" instead of "Pay for order", the quote's end date and
 * the store's message above the payment methods, an optional purchase order number, the payment methods chosen
 * for quotes, and no second e-mail check for a guest who came from the quote e-mail.
 */
class OrderPayIntegration {

	const FIELD_PO = 'tpt_po_number';

	public function __construct() {
		add_filter( 'woocommerce_order_email_verification_required', array( $this, 'skipEmailCheck' ), 10, 3 );
		add_filter( 'woocommerce_pay_order_button_text', array( $this, 'filterButtonText' ) );
		add_action( 'woocommerce_pay_order_before_payment', array( $this, 'renderQuotePanel' ) );
		add_action( 'woocommerce_pay_order_before_submit', array( $this, 'renderPoField' ) );
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filterGateways' ) );

		// before WooCommerce handles the payment form (priority 20): checks that stop it, then the acceptance
		add_action( 'wp', array( $this, 'validatePayForm' ), 19 );

		// a quote that can no longer be paid: its own page says why (expired, declined, withdrawn)
		add_action( 'template_redirect', array( $this, 'redirectClosedQuote' ) );
		add_action( 'woocommerce_before_pay_action', array( $this, 'onPay' ) );

		// the purchase order number wherever the order is shown
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'renderAdminPoNumber' ) );
		add_filter( 'woocommerce_email_order_meta_fields', array( $this, 'addPoNumberToEmails' ), 10, 3 );
		add_action( 'woocommerce_order_details_after_customer_details', array( $this, 'renderCustomerPoNumber' ) );
		add_action( 'woocommerce_thankyou', array( $this, 'renderConfirmationPoNumber' ), 20 );
	}

	/**
	 * The quote on the current payment page, if it is one.
	 */
	protected function getPaymentPageQuote(): ?WC_Order {
		global $wp;

		if ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-pay' ) || empty( $wp->query_vars['order-pay'] ) ) {
			return null;
		}

		$order = QuoteOrder::get( absint( $wp->query_vars['order-pay'] ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- compared with the order's own key
		$key = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

		if ( ! $order || ! QuoteOrder::getRequestId( $order ) || ! QuoteOrder::isSent( $order ) || ! hash_equals( (string) $order->get_order_key(), $key ) ) {
			return null;
		}

		return $order;
	}

	/**
	 * A guest who opened the payment page from the quote e-mail has shown they own the address: no need to type it.
	 *
	 * @param  mixed  $required
	 * @param  mixed  $order
	 * @param  mixed  $context
	 */
	public function skipEmailCheck( $required, $order = null, $context = '' ) {
		if ( ! $required || ! $order instanceof WC_Order || ! QuoteOrder::getRequestId( $order ) ) {
			return $required;
		}

		if ( 'order-pay' === $context ) {
			return QuoteLinks::isValidToken( $order, QuoteLinks::getRequestToken() ) ? false : $required;
		}

		// the thank-you page after paying: the session holds the address since the payment form was sent (the
		// block theme's confirmation does not look at the session itself)
		if ( 'order-received' === $context && WC()->session instanceof \WC_Session && '' !== (string) $order->get_billing_email() ) {
			// read the way WooCommerce's own page reads it
			$customer = WC()->session->get( 'customer' );
			$email    = is_array( $customer ) && isset( $customer['email'] ) ? (string) $customer['email'] : '';

			return '' !== $email && 0 === strcasecmp( $email, (string) $order->get_billing_email() ) ? false : $required;
		}

		return $required;
	}

	/**
	 * @param  mixed  $text
	 */
	public function filterButtonText( $text ) {
		$order = $this->getPaymentPageQuote();

		if ( $order && $order->has_status( QuoteOrder::STATUS ) ) {
			return __( 'Accept and pay', 'tier-pricing-table' );
		}

		return $text;
	}

	public function renderQuotePanel() {
		$order = $this->getPaymentPageQuote();

		if ( ! $order ) {
			return;
		}

		QuoteViews::include( 'frontend/quotes/pay-page-panel.php', array(
			'order'      => $order,
			'requestId'  => QuoteOrder::getRequestId( $order ),
			'validUntil' => QuoteOrder::getValidUntil( $order ),
			'message'    => QuoteOrder::getMessage( $order ),
			'viewUrl'    => QuoteLinks::getViewUrl( $order ),
			'isQuote'    => $order->has_status( QuoteOrder::STATUS ),
		) );
	}

	public function renderPoField() {
		$order = $this->getPaymentPageQuote();
		$mode  = QuoteSettings::getPoNumberMode();

		if ( ! $order || QuoteSettings::PO_OFF === $mode ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- shown again after a failed payment
		$value = isset( $_POST[ self::FIELD_PO ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD_PO ] ) ) : QuoteOrder::getPoNumber( $order );

		QuoteViews::include( 'frontend/quotes/po-number-field.php', array(
			'name'     => self::FIELD_PO,
			'value'    => $value,
			'required' => QuoteSettings::PO_REQUIRED === $mode,
		) );
	}

	/**
	 * The payment methods chosen for quotes. When none of them is available, every method stays, so the customer
	 * is never left without a way to pay.
	 *
	 * @param  mixed  $gateways
	 */
	public function filterGateways( $gateways ) {
		$allowed = QuoteSettings::getPaymentMethods();

		if ( ! $allowed || ! is_array( $gateways ) || is_admin() ) {
			return $gateways;
		}

		$order = $this->getPaymentPageQuote();

		if ( ! $order ) {
			return $gateways;
		}

		$kept = array_intersect_key( $gateways, array_flip( $allowed ) );

		return $kept ? $kept : $gateways;
	}

	/**
	 * WooCommerce would only say the order "cannot be paid for"; the quote page tells the customer the quote
	 * expired on a date, or that they declined it.
	 */
	public function redirectClosedQuote() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- a page view; a sent payment form is handled in validatePayForm()
		if ( ! empty( $_POST ) ) {
			return;
		}

		$order = $this->getPaymentPageQuote();

		if ( ! $order ) {
			return;
		}

		$closed  = $order->has_status( 'cancelled' );
		$expired = QuoteOrder::isExpired( $order ) && $order->has_status( array( QuoteOrder::STATUS, 'pending', 'failed' ) );

		if ( $closed || $expired ) {
			wp_safe_redirect( QuoteLinks::getViewUrl( $order ) );
			exit;
		}
	}

	/**
	 * Stops the payment form of a quote before WooCommerce handles it: an expired quote, or a purchase order number
	 * that is required and missing.
	 */
	public function validatePayForm() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checks its nonce right after this
		if ( ! isset( $_POST['woocommerce_pay'] ) ) {
			return;
		}

		$order = $this->getPaymentPageQuote();

		if ( ! $order ) {
			return;
		}

		$error = '';

		if ( QuoteOrder::isExpired( $order ) ) {
			/* translators: %s: date */
			$error = sprintf( __( 'This quote expired on %s and can no longer be accepted. Please contact us for a new one.', 'tier-pricing-table' ), QuoteOrder::formatDate( QuoteOrder::getValidUntil( $order ) ) );
		} elseif ( QuoteSettings::PO_REQUIRED === QuoteSettings::getPoNumberMode() && '' === $this->getPostedPoNumber() ) {
			$error = __( 'Please enter your purchase order number.', 'tier-pricing-table' );
		}

		if ( '' !== $error ) {
			wc_add_notice( $error, 'error' );

			// WooCommerce's handler leaves a form without this field alone
			unset( $_POST['woocommerce_pay'] );
		}
	}

	/**
	 * The customer sends the payment form: the purchase order number is saved, and the quote becomes a normal
	 * pending order (unless the terms box is left unticked, which WooCommerce turns away first).
	 *
	 * @param  mixed  $order
	 */
	public function onPay( $order ) {
		if ( ! $order instanceof WC_Order || ! QuoteOrder::getRequestId( $order ) ) {
			return;
		}

		if ( QuoteSettings::PO_OFF !== QuoteSettings::getPoNumberMode() ) {
			$poNumber = $this->getPostedPoNumber();

			if ( '' !== $poNumber ) {
				$order->update_meta_data( QuoteOrder::META_PO_NUMBER, $poNumber );
				$order->save();
			}
		}

		// a guest who came with the quote link: WooCommerce's thank-you page asks for the e-mail address of orders
		// older than a few minutes unless the visitor's session has it
		if ( ! is_user_logged_in() && QuoteLinks::isValidToken( $order, QuoteLinks::getRequestToken() ) && WC()->customer ) {
			// WooCommerce compares the session's e-mail with the order's billing e-mail
			WC()->customer->set_email( $order->get_billing_email() );
			WC()->customer->set_billing_email( $order->get_billing_email() );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checked its nonce
		if ( ! empty( $_POST['terms-field'] ) && empty( $_POST['terms'] ) ) {
			return;
		}

		if ( $order->has_status( QuoteOrder::STATUS ) && QuoteOrder::isOpen( $order ) ) {
			( new QuoteService() )->accept( $order );
		}
	}

	protected function getPostedPoNumber(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- part of WooCommerce's payment form
		$value = isset( $_POST[ self::FIELD_PO ] ) && is_string( $_POST[ self::FIELD_PO ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD_PO ] ) ) : '';

		return mb_substr( trim( $value ), 0, 100 );
	}

	/**
	 * @param  mixed  $order
	 */
	public function renderAdminPoNumber( $order ) {
		if ( ! $order instanceof WC_Order || '' === QuoteOrder::getPoNumber( $order ) ) {
			return;
		}
		?>
		<p><strong><?php esc_html_e( 'Purchase order number:', 'tier-pricing-table' ); ?></strong> <?php echo esc_html( QuoteOrder::getPoNumber( $order ) ); ?></p>
		<?php
	}

	/**
	 * @param  mixed  $fields
	 * @param  mixed  $sentToAdmin
	 * @param  mixed  $order
	 */
	public function addPoNumberToEmails( $fields, $sentToAdmin = false, $order = null ) {
		$fields = is_array( $fields ) ? $fields : array();

		if ( $order instanceof WC_Order && '' !== QuoteOrder::getPoNumber( $order ) ) {
			$fields['tpt_po_number'] = array(
				'label' => __( 'Purchase order number', 'tier-pricing-table' ),
				'value' => QuoteOrder::getPoNumber( $order ),
			);
		}

		return $fields;
	}

	/**
	 * @param  mixed  $order
	 */
	public function renderCustomerPoNumber( $order ) {
		if ( ! $order instanceof WC_Order || '' === QuoteOrder::getPoNumber( $order ) ) {
			return;
		}
		?>
		<p class="tpt-po-number"><strong><?php esc_html_e( 'Purchase order number:', 'tier-pricing-table' ); ?></strong> <?php echo esc_html( QuoteOrder::getPoNumber( $order ) ); ?></p>
		<?php
	}

	/**
	 * The order confirmation of a block theme has no customer details hook. Its "Additional information" block fires
	 * the thank-you hook, only for someone allowed to see the order, after taking WooCommerce's own order details off
	 * it. The classic page keeps them, and they show the number already.
	 *
	 * @param  mixed  $orderId
	 */
	public function renderConfirmationPoNumber( $orderId ) {
		if ( has_action( 'woocommerce_thankyou', 'woocommerce_order_details_table' ) ) {
			return;
		}

		$this->renderCustomerPoNumber( wc_get_order( absint( $orderId ) ) );
	}
}
