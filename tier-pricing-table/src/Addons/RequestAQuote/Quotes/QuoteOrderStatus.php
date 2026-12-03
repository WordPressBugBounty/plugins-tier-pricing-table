<?php namespace TierPricingTable\Addons\RequestAQuote\Quotes;

use WC_Order;

/**
 * The "Quote" order status, and how WooCommerce treats orders in it: the customer can pay a sent quote, the order
 * stays out of sales reports and the customer's order list, and it reserves no stock.
 *
 * Registered whenever the module runs (also without a licence or quote forms), so orders already in the status
 * never end up in an unknown one.
 */
class QuoteOrderStatus {

	public static function register() {
		$self = new self();

		if ( did_action( 'init' ) ) {
			$self->registerStatus();
		} else {
			add_action( 'init', array( $self, 'registerStatus' ), 9 );
		}
		add_filter( 'wc_order_statuses', array( $self, 'addToOrderStatuses' ) );

		// the store changes a quote's products, prices, shipping and fees in the order editor
		add_filter( 'wc_order_is_editable', array( $self, 'makeQuotesEditable' ), 10, 2 );

		add_filter( 'woocommerce_valid_order_statuses_for_payment', array( $self, 'filterPayableStatuses' ), 10, 2 );

		// a payment that reaches the order while it is still a quote (a payment method with its own payment flow)
		add_filter( 'woocommerce_valid_order_statuses_for_payment_complete', array( $self, 'filterPaymentCompleteStatuses' ), 10, 2 );
		add_filter( 'woocommerce_email_actions', array( $self, 'addEmailActions' ) );
		add_action( 'woocommerce_email', array( $self, 'attachOrderEmails' ) );

		// quotes are not sales
		add_filter( 'woocommerce_analytics_excluded_order_statuses', array( $self, 'excludeFromAnalytics' ) );
		add_filter( 'woocommerce_reports_order_statuses', array( $self, 'excludeFromLegacyReports' ) );

		// the customer finds quotes under My Account → Quotes, not among their orders
		add_filter( 'woocommerce_my_account_my_orders_query', array( $self, 'excludeFromAccountOrders' ) );

		add_action( 'admin_head', array( $self, 'printAdminStyle' ) );
	}

	public function registerStatus() {
		register_post_status( 'wc-' . QuoteOrder::STATUS, array(
			'label'                     => _x( 'Quote', 'order status', 'tier-pricing-table' ),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: number of orders */
			'label_count'               => _n_noop( 'Quote <span class="count">(%s)</span>', 'Quotes <span class="count">(%s)</span>', 'tier-pricing-table' ),
		) );
	}

	/**
	 * "Quote" comes right after "Pending payment".
	 *
	 * @param  mixed  $statuses
	 */
	public function addToOrderStatuses( $statuses ) {
		$statuses = is_array( $statuses ) ? $statuses : array();
		$result   = array();

		foreach ( $statuses as $key => $label ) {
			$result[ $key ] = $label;

			if ( 'wc-pending' === $key ) {
				$result[ 'wc-' . QuoteOrder::STATUS ] = _x( 'Quote', 'order status', 'tier-pricing-table' );
			}
		}

		if ( ! isset( $result[ 'wc-' . QuoteOrder::STATUS ] ) ) {
			$result[ 'wc-' . QuoteOrder::STATUS ] = _x( 'Quote', 'order status', 'tier-pricing-table' );
		}

		return $result;
	}

	/**
	 * @param  mixed  $editable
	 * @param  mixed  $order
	 */
	public function makeQuotesEditable( $editable, $order = null ) {
		return $order instanceof WC_Order && $order->has_status( QuoteOrder::STATUS ) ? true : $editable;
	}

	/**
	 * A sent quote can be paid until its end date; a quote that was accepted but not paid cannot be paid after it.
	 *
	 * @param  mixed  $statuses
	 * @param  mixed  $order
	 */
	public function filterPayableStatuses( $statuses, $order = null ) {
		$statuses = is_array( $statuses ) ? $statuses : array();

		if ( ! $order instanceof WC_Order || ! QuoteOrder::getRequestId( $order ) ) {
			return $statuses;
		}

		if ( QuoteOrder::isExpired( $order ) ) {
			// only on the payment page: a payment that is already under way still completes
			return $this->isPaymentPage() ? array_values( array_diff( $statuses, array( 'pending', 'failed', QuoteOrder::STATUS ) ) ) : $statuses;
		}

		if ( QuoteOrder::isSent( $order ) && ! in_array( QuoteOrder::STATUS, $statuses, true ) ) {
			$statuses[] = QuoteOrder::STATUS;
		}

		return $statuses;
	}

	/**
	 * @param  mixed  $statuses
	 * @param  mixed  $order
	 */
	public function filterPaymentCompleteStatuses( $statuses, $order = null ) {
		$statuses = is_array( $statuses ) ? $statuses : array();

		if ( $order instanceof WC_Order && QuoteOrder::getRequestId( $order ) && ! in_array( QuoteOrder::STATUS, $statuses, true ) ) {
			$statuses[] = QuoteOrder::STATUS;
		}

		return $statuses;
	}

	/**
	 * WooCommerce sends its order e-mails on status changes it knows (pending to processing, ...). A quote paid
	 * while still in the Quote status gets the same e-mails.
	 *
	 * @param  mixed  $actions
	 */
	public function addEmailActions( $actions ) {
		$actions = is_array( $actions ) ? $actions : array();

		foreach ( array( 'processing', 'completed', 'on-hold' ) as $to ) {
			$actions[] = 'woocommerce_order_status_' . QuoteOrder::STATUS . '_to_' . $to;
		}

		return $actions;
	}

	/**
	 * @param  \WC_Emails  $mailer
	 */
	public function attachOrderEmails( $mailer ) {
		$emails = isset( $mailer->emails ) && is_array( $mailer->emails ) ? $mailer->emails : array();
		$prefix = 'woocommerce_order_status_' . QuoteOrder::STATUS . '_to_';

		$map = array(
			'processing' => array( 'WC_Email_New_Order', 'WC_Email_Customer_Processing_Order' ),
			'on-hold'    => array( 'WC_Email_New_Order', 'WC_Email_Customer_On_Hold_Order' ),
			// the customer's "Completed order" e-mail already follows every change to Completed
			'completed'  => array( 'WC_Email_New_Order' ),
		);

		foreach ( $map as $to => $classes ) {
			foreach ( $classes as $class ) {
				if ( isset( $emails[ $class ] ) && is_callable( array( $emails[ $class ], 'trigger' ) ) ) {
					add_action( $prefix . $to . '_notification', array( $emails[ $class ], 'trigger' ), 10, 2 );
				}
			}
		}
	}

	/**
	 * @param  mixed  $statuses
	 */
	public function excludeFromAnalytics( $statuses ) {
		$statuses   = is_array( $statuses ) ? $statuses : array();
		$statuses[] = QuoteOrder::STATUS;

		return array_values( array_unique( $statuses ) );
	}

	/**
	 * @param  mixed  $statuses
	 */
	public function excludeFromLegacyReports( $statuses ) {
		return is_array( $statuses ) ? array_values( array_diff( $statuses, array( QuoteOrder::STATUS ) ) ) : $statuses;
	}

	/**
	 * @param  mixed  $args
	 */
	public function excludeFromAccountOrders( $args ) {
		$args = is_array( $args ) ? $args : array();

		$statuses = isset( $args['status'] ) ? (array) $args['status'] : array_keys( wc_get_order_statuses() );

		$args['status'] = array_values( array_diff( $statuses, array( 'wc-' . QuoteOrder::STATUS, QuoteOrder::STATUS ) ) );

		return $args;
	}

	/**
	 * The status badge in the orders list.
	 */
	public function printAdminStyle() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! in_array( $screen->id, array( 'edit-shop_order', 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}
		?>
		<style>
			.order-status.status-tpt-quote { background: #e4e1f6; color: #3f3590; }
		</style>
		<?php
	}

	/**
	 * WooCommerce's payment page, or its payment form being sent.
	 */
	protected function isPaymentPage(): bool {
		return did_action( 'parse_request' ) && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' );
	}
}
