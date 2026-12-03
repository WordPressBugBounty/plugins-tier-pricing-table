<?php namespace TierPricingTable\Addons\RequestAQuote\Quotes;

use TierPricingTable\Addons\RequestAQuote\CPT\QuoteRequestCPT;
use TierPricingTable\Addons\RequestAQuote\Models\QuoteRequest;
use WC_Order;
use WP_Error;

/**
 * The life of a quote: made from a request as a WooCommerce order in the Quote status, sent to the customer,
 * then accepted (paid on WooCommerce's payment page), declined or expired. Every step is kept in the request's
 * history, and the request's status follows the order.
 */
class QuoteService {

	const GROUP               = 'tiered-pricing-quotes';
	const HOOK_EXPIRE         = 'tiered_pricing_table/quotes/expire';
	const HOOK_REMIND         = 'tiered_pricing_table/quotes/remind';
	const HOOK_OWNER_REMINDER = 'tiered_pricing_table/quotes/owner_reminder';

	/**
	 * Set while this class changes an order's status, so the status listener does not handle the change twice.
	 *
	 * @var bool
	 */
	protected static $changingStatus = false;

	/**
	 * Hooks that must work without a licence and before any quote form exists: quotes already sent still expire,
	 * and their orders still follow their requests.
	 */
	public static function registerHooks() {
		$service = new self();

		add_action( self::HOOK_EXPIRE, array( $service, 'expire' ) );
		add_action( self::HOOK_REMIND, array( $service, 'remind' ) );
		add_action( self::HOOK_OWNER_REMINDER, array( $service, 'remindOwner' ) );

		add_action( 'woocommerce_order_status_changed', array( $service, 'onOrderStatusChanged' ), 10, 4 );

		// a deleted quote order: the request is open again
		add_action( 'woocommerce_before_trash_order', array( $service, 'onOrderRemoved' ) );
		add_action( 'woocommerce_before_delete_order', array( $service, 'onOrderRemoved' ) );
		add_action( 'wp_trash_post', array( $service, 'onPostRemoved' ) );
		add_action( 'before_delete_post', array( $service, 'onPostRemoved' ) );
	}

	/**
	 * Make the quote: a WooCommerce order in the Quote status with the request's products at the stored prices.
	 * A request that already has an order gets that order back.
	 *
	 * @param  QuoteRequest  $request
	 *
	 * @return WC_Order|WP_Error
	 */
	public function createQuoteOrder( QuoteRequest $request ) {
		$existing = $request->getOrderId() ? QuoteOrder::get( $request->getOrderId() ) : null;

		if ( $existing ) {
			return $existing;
		}

		// products without a price (typical for quote-only products) need one first
		$lines = array();

		foreach ( $request->getItems() as $item ) {
			$product = wc_get_product( $item['product_id'] );

			if ( ! $product ) {
				return new WP_Error( 'product_missing', __( 'A product in this request no longer exists, so no quote can be made from it.', 'tier-pricing-table' ) );
			}

			if ( ! is_numeric( $item['price'] ) || (float) $item['price'] < 0 ) {
				return new WP_Error( 'price_required', __( 'Enter a unit price for every product, then click Create quote again. Your other changes are saved.', 'tier-pricing-table' ) );
			}

			$lines[] = array( $product, max( 1, (int) $item['quantity'] ), (float) $item['price'] );
		}

		if ( ! $lines ) {
			return new WP_Error( 'product_missing', __( 'A product in this request no longer exists, so no quote can be made from it.', 'tier-pricing-table' ) );
		}

		self::$changingStatus = true;

		try {
			$order = wc_create_order( apply_filters( 'tiered_pricing_table/request_quote/quote_order_args', array(
				'customer_id' => $this->getAccountId( $request ),
				'created_via' => 'tpt-quote-request',
				'status'      => QuoteOrder::STATUS,
			), $request ) );

			if ( is_wp_error( $order ) ) {
				return $order;
			}

			foreach ( $lines as list( $product, $quantity, $price ) ) {
				$order->add_product( $product, $quantity, array(
					'subtotal' => $this->getLineTotal( $product, $quantity, $price ),
					'total'    => $this->getLineTotal( $product, $quantity, $price ),
				) );
			}

			// the customer's details first: taxes are worked out for their address
			$this->fillCustomer( $order, $request );
			$order->calculate_totals();

			$notes = '';

			foreach ( $request->getSubmittedFields( true ) as $field ) {
				$notes .= $field['label'] . ': ' . $field['value'] . ( $field['url'] ? ' (' . $field['url'] . ')' : '' ) . "\n";
			}

			$order->update_meta_data( QuoteOrder::META_REQUEST, (int) $request->getId() );
			$order->update_meta_data( 'quote_request_notes', $notes );
			$order->save();

			$order->add_order_note( sprintf(
				/* translators: %s: link to the quote request */
				__( 'Quote made from request %s.', 'tier-pricing-table' ),
				'<a href="' . esc_url( admin_url( 'post.php?post=' . (int) $request->getId() . '&action=edit' ) ) . '">#' . (int) $request->getId() . '</a>'
			) . ( '' !== $notes ? "\n\n" . trim( $notes ) : '' ) );
		} finally {
			self::$changingStatus = false;
		}

		$request->setConvertedOrderId( $order->get_id() );
		/* translators: %s: order number */
		$request->addHistory( 'quote_created', sprintf( __( 'Quote prepared as order #%s.', 'tier-pricing-table' ), $order->get_order_number() ) );
		$request->save();

		do_action( 'tiered_pricing_table/request_quote/quote_created', $order->get_id(), $request->getId() );

		return $order;
	}

	/**
	 * Send the quote to the customer: the order goes to (or stays in) the Quote status with its end date and
	 * message, the customer gets the "Your quote" e-mail, and the reminder and the expiry are scheduled.
	 *
	 * @param  WC_Order  $order
	 * @param  string  $validUntil  Y-m-d, or '' for no end date.
	 * @param  string  $message  Shown to the customer above the quote.
	 *
	 * @return true|WP_Error
	 */
	public function send( WC_Order $order, string $validUntil, string $message ) {
		if ( ! is_email( $order->get_billing_email() ) ) {
			return new WP_Error( 'no_email', __( 'The quote was not sent: the order has no billing e-mail address. Add one, then send it again.', 'tier-pricing-table' ) );
		}

		if ( ! $order->has_status( array( QuoteOrder::STATUS, 'pending', 'draft', 'checkout-draft' ) ) ) {
			return new WP_Error( 'status', sprintf(
				/* translators: %s: order status */
				__( 'The quote was not sent: an order in the "%s" status cannot become a quote again.', 'tier-pricing-table' ),
				wc_get_order_status_name( $order->get_status() )
			) );
		}

		if ( '' !== $validUntil && ( ! QuoteOrder::isDate( $validUntil ) || $validUntil < QuoteOrder::getToday() ) ) {
			return new WP_Error( 'date', __( 'The quote was not sent: choose a "Valid until" date from today on, or leave it empty for no end date.', 'tier-pricing-table' ) );
		}

		if ( $order->get_total() <= 0 && ! $order->get_items() ) {
			return new WP_Error( 'empty', __( 'The quote was not sent: it has no products.', 'tier-pricing-table' ) );
		}

		$request = $this->getRequest( $order ) ?? $this->createRequestFromOrder( $order );

		$order->update_meta_data( QuoteOrder::META_REQUEST, $request->getId() );
		$order->update_meta_data( QuoteOrder::META_VALID_UNTIL, $validUntil );
		$order->update_meta_data( QuoteOrder::META_MESSAGE, sanitize_textarea_field( $message ) );
		$order->update_meta_data( QuoteOrder::META_SENT_AT, time() );
		$order->delete_meta_data( QuoteOrder::META_REMINDED_AT );

		$this->setOrderStatus( $order, QuoteOrder::STATUS, '' );
		$order->save();

		$this->schedule( $order );

		$note = '' !== $validUntil
			/* translators: 1: e-mail address, 2: date */
			? sprintf( __( 'Quote sent to %1$s, valid until %2$s.', 'tier-pricing-table' ), $order->get_billing_email(), QuoteOrder::formatDate( $validUntil ) )
			/* translators: %s: e-mail address */
			: sprintf( __( 'Quote sent to %s, with no end date.', 'tier-pricing-table' ), $order->get_billing_email() );

		$order->add_order_note( $note, 0, true );

		$request->setStatus( QuoteRequestCPT::STATUS_SENT );
		$request->setConvertedOrderId( $order->get_id() );
		$request->addHistory( 'quote_sent', $note );
		$request->save();

		// WooCommerce attaches the e-mails when its mailer starts: start it before the e-mail's action runs
		WC()->mailer();

		/**
		 * A quote was sent: the "Your quote" e-mail goes out on this action.
		 *
		 * @param  int  $orderId
		 * @param  int  $requestId
		 */
		do_action( 'tiered_pricing_table/request_quote/quote_sent', $order->get_id(), $request->getId() );

		return true;
	}

	/**
	 * The customer accepted the quote on the payment page: from here on the order is a normal pending order, so
	 * every payment method and WooCommerce's order e-mails handle it as usual.
	 */
	public function accept( WC_Order $order ) {
		if ( ! $order->has_status( QuoteOrder::STATUS ) ) {
			return;
		}

		$this->setOrderStatus( $order, 'pending', __( 'Quote accepted by the customer.', 'tier-pricing-table' ) );
		$order->save();

		$this->unschedule( self::HOOK_REMIND, $order->get_id() );

		$request = $this->getRequest( $order );

		if ( $request && ! in_array( $request->getStatus(), array( QuoteRequestCPT::STATUS_ACCEPTED, QuoteRequestCPT::STATUS_ORDERED ), true ) ) {
			$request->setStatus( QuoteRequestCPT::STATUS_ACCEPTED );
			$request->addHistory( 'accepted', __( 'The customer accepted the quote and went on to pay.', 'tier-pricing-table' ), 'customer' );
			$request->save();
		}

		do_action( 'tiered_pricing_table/request_quote/quote_accepted', $order->get_id(), $request ? $request->getId() : 0 );
	}

	/**
	 * The customer declined: the order is cancelled and the store is told why.
	 *
	 * @return true|WP_Error
	 */
	public function decline( WC_Order $order, string $reason ) {
		if ( ! $order->has_status( array( QuoteOrder::STATUS, 'pending' ) ) || ! QuoteOrder::isSent( $order ) ) {
			return new WP_Error( 'status', __( 'This quote can no longer be declined.', 'tier-pricing-table' ) );
		}

		$reason = trim( sanitize_textarea_field( mb_substr( $reason, 0, 1000 ) ) );
		$note   = '' !== $reason
			/* translators: %s: the customer's reason */
			? sprintf( __( 'The customer declined the quote: "%s"', 'tier-pricing-table' ), $reason )
			: __( 'The customer declined the quote without giving a reason.', 'tier-pricing-table' );

		$this->setOrderStatus( $order, 'cancelled', $note );
		$order->update_meta_data( '_tpt_quote_decline_reason', $reason );
		$order->save();

		$this->unscheduleAll( $order->get_id() );

		$request = $this->getRequest( $order );

		if ( $request ) {
			$request->setStatus( QuoteRequestCPT::STATUS_DECLINED );
			$request->updateMetaData( '_decline_reason', $reason );
			$request->addHistory( 'declined', $note, 'customer' );
			$request->save();
		}

		WC()->mailer();

		/**
		 * The customer declined a quote: the store's "Quote declined" e-mail goes out on this action.
		 *
		 * @param  int  $orderId
		 * @param  int  $requestId
		 * @param  string  $reason
		 */
		do_action( 'tiered_pricing_table/request_quote/quote_declined', $order->get_id(), $request ? $request->getId() : 0, $reason );

		return true;
	}

	/**
	 * Scheduled for the end date: a quote nobody accepted (or accepted but never paid) is cancelled. Checked again
	 * here, because the date may have changed since and scheduled jobs can run late.
	 *
	 * @param  int  $orderId
	 */
	public function expire( $orderId ) {
		$order = QuoteOrder::get( (int) $orderId );

		if ( ! $order || ! QuoteOrder::getRequestId( $order ) || ! $order->has_status( array( QuoteOrder::STATUS, 'pending' ) ) ) {
			return;
		}

		if ( ! QuoteOrder::isExpired( $order ) ) {
			// the end date moved: the later date has its own job
			return;
		}

		$this->setOrderStatus( $order, 'cancelled', __( 'Quote expired.', 'tier-pricing-table' ) );
		$order->save();

		$this->unscheduleAll( $order->get_id() );

		$request = $this->getRequest( $order );

		if ( $request ) {
			$request->setStatus( QuoteRequestCPT::STATUS_EXPIRED );
			/* translators: %s: date */
			$request->addHistory( 'expired', sprintf( __( 'The quote expired (valid until %s).', 'tier-pricing-table' ), QuoteOrder::formatDate( QuoteOrder::getValidUntil( $order ) ) ), 'system' );
			$request->save();
		}

		WC()->mailer();

		do_action( 'tiered_pricing_table/request_quote/quote_expired', $order->get_id(), $request ? $request->getId() : 0 );
	}

	/**
	 * Scheduled a few days before the end date: a reminder to a customer who has not answered yet.
	 *
	 * @param  int  $orderId
	 */
	public function remind( $orderId ) {
		$order = QuoteOrder::get( (int) $orderId );

		if ( ! $order || ! QuoteOrder::isOpen( $order ) || '' === QuoteOrder::getValidUntil( $order ) || $order->get_meta( QuoteOrder::META_REMINDED_AT ) ) {
			return;
		}

		$order->update_meta_data( QuoteOrder::META_REMINDED_AT, time() );
		$order->save();

		$request = $this->getRequest( $order );

		if ( $request ) {
			$request->addHistory( 'reminder_sent', __( 'Reminder sent to the customer.', 'tier-pricing-table' ), 'system' );
			$request->save();
		}

		WC()->mailer();

		do_action( 'tiered_pricing_table/request_quote/quote_reminder', $order->get_id(), $request ? $request->getId() : 0 );
	}

	/**
	 * Scheduled when a request comes in: if it is still unanswered, the store gets a reminder.
	 *
	 * @param  int  $requestId
	 */
	public function remindOwner( $requestId ) {
		$request = new QuoteRequest( (int) $requestId );

		if ( ! $request->getId() || $request->getOrderId() ) {
			return;
		}

		if ( ! in_array( $request->getStatus(), array( QuoteRequestCPT::STATUS_UNREAD, QuoteRequestCPT::STATUS_READ ), true ) ) {
			return;
		}

		$request->addHistory( 'owner_reminder', __( 'Reminder sent to the store: no quote yet.', 'tier-pricing-table' ), 'system' );
		$request->save();

		WC()->mailer();

		do_action( 'tiered_pricing_table/request_quote/request_waiting', $request->getId() );
	}

	/**
	 * Start the store's reminder for a new request.
	 *
	 * @param  int  $requestId
	 */
	public function onRequestSubmitted( $requestId ) {
		$request = new QuoteRequest( (int) $requestId );

		if ( ! $request->getId() ) {
			return;
		}

		$request->addHistory( 'received', __( 'Request received.', 'tier-pricing-table' ), 'customer' );
		$request->save();

		$hours = QuoteSettings::getOwnerReminderHours();

		if ( $hours > 0 && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + $hours * HOUR_IN_SECONDS, self::HOOK_OWNER_REMINDER, array( (int) $requestId ), self::GROUP );
		}
	}

	/**
	 * The request follows its order: accepted, ordered, or (when the store cancels the quote) rejected.
	 *
	 * @param  int  $orderId
	 * @param  string  $from
	 * @param  string  $to
	 * @param  WC_Order|null  $order
	 */
	public function onOrderStatusChanged( $orderId, $from, $to, $order = null ) {
		if ( self::$changingStatus ) {
			return;
		}

		$order = $order instanceof WC_Order ? $order : QuoteOrder::get( $orderId );

		if ( ! $order || ! QuoteOrder::getRequestId( $order ) ) {
			return;
		}

		$request = $this->getRequest( $order );

		if ( ! $request ) {
			return;
		}

		if ( in_array( $to, array( 'processing', 'completed', 'on-hold' ), true ) ) {
			$this->unscheduleAll( $order->get_id() );

			if ( QuoteRequestCPT::STATUS_ORDERED !== $request->getStatus() ) {
				$request->setStatus( QuoteRequestCPT::STATUS_ORDERED );
				/* translators: 1: order number, 2: order status */
				$request->addHistory( 'ordered', sprintf( __( 'Order #%1$s is %2$s.', 'tier-pricing-table' ), $order->get_order_number(), wc_get_order_status_name( $to ) ), 'system' );
				$request->save();
			}

			return;
		}

		if ( QuoteOrder::STATUS === $from && 'pending' === $to && QuoteOrder::isSent( $order ) ) {
			// changed by hand in the order editor: treat it like an acceptance
			$this->unschedule( self::HOOK_REMIND, $order->get_id() );

			if ( QuoteRequestCPT::STATUS_SENT === $request->getStatus() ) {
				$request->setStatus( QuoteRequestCPT::STATUS_ACCEPTED );
				$request->addHistory( 'status_changed', __( 'Quote order set to Pending payment.', 'tier-pricing-table' ) );
				$request->save();
			}

			return;
		}

		if ( 'cancelled' === $to && in_array( $from, array( QuoteOrder::STATUS, 'pending' ), true ) ) {
			// the store withdrew the quote
			$this->unscheduleAll( $order->get_id() );

			if ( in_array( $request->getStatus(), array( QuoteRequestCPT::STATUS_SENT, QuoteRequestCPT::STATUS_ACCEPTED ), true ) ) {
				$request->setStatus( QuoteRequestCPT::STATUS_REJECTED );
				/* translators: %s: order number */
				$request->addHistory( 'rejected', sprintf( __( 'Quote order #%s cancelled.', 'tier-pricing-table' ), $order->get_order_number() ) );
				$request->save();
			}
		}
	}

	/**
	 * The store rejected a request that has an open quote: the quote order is cancelled too, so the customer can no
	 * longer pay it.
	 */
	public function withdraw( QuoteRequest $request ) {
		$order = $request->getOrderId() ? QuoteOrder::get( $request->getOrderId() ) : null;

		if ( ! $order || ! $order->has_status( array( QuoteOrder::STATUS, 'pending' ) ) ) {
			return;
		}

		$this->setOrderStatus( $order, 'cancelled', __( 'Quote withdrawn: the request was rejected.', 'tier-pricing-table' ) );
		$order->save();

		$this->unscheduleAll( $order->get_id() );
	}

	/**
	 * A quote order in the bin or deleted: its jobs stop, and its request no longer points at it.
	 *
	 * @param  int  $orderId
	 */
	public function onOrderRemoved( $orderId ) {
		$order = QuoteOrder::get( (int) $orderId );

		if ( ! $order || ! QuoteOrder::getRequestId( $order ) ) {
			return;
		}

		$this->unscheduleAll( $order->get_id() );

		$request = $this->getRequest( $order );

		if ( ! $request || $request->getOrderId() !== $order->get_id() ) {
			return;
		}

		$request->setConvertedOrderId( 0 );

		if ( in_array( $request->getStatus(), array( QuoteRequestCPT::STATUS_SENT, QuoteRequestCPT::STATUS_ACCEPTED ), true ) ) {
			$request->setStatus( QuoteRequestCPT::STATUS_READ );
		}

		/* translators: %s: order number */
		$request->addHistory( 'quote_removed', sprintf( __( 'Order #%s was deleted.', 'tier-pricing-table' ), $order->get_order_number() ) );
		$request->save();
	}

	/**
	 * Orders stored as posts, and requests: a request in the bin takes its open quote with it.
	 *
	 * @param  int  $postId
	 */
	public function onPostRemoved( $postId ) {
		$type = get_post_type( $postId );

		if ( 'shop_order' === $type ) {
			$this->onOrderRemoved( $postId );

			return;
		}

		if ( QuoteRequestCPT::POST_TYPE === $type ) {
			$this->withdraw( new QuoteRequest( (int) $postId ) );
		}
	}

	/**
	 * The request of a quote order, if it still exists.
	 */
	public function getRequest( WC_Order $order ): ?QuoteRequest {
		$requestId = QuoteOrder::getRequestId( $order );

		if ( ! $requestId ) {
			return null;
		}

		$request = new QuoteRequest( $requestId );

		return $request->getId() ? $request : null;
	}

	/**
	 * A quote the store started on the order screen gets a request too, so it has a history and shows in the
	 * customer's account like every other quote.
	 */
	protected function createRequestFromOrder( WC_Order $order ): QuoteRequest {
		$items = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}

			$quantity = max( 1, (int) $item->get_quantity() );
			$product  = $item->get_product();

			$items[] = array(
				'product_id' => $item->get_variation_id() ?: $item->get_product_id(),
				'name'       => $item->get_name(),
				'sku'        => $product ? $product->get_sku() : '',
				'quantity'   => $quantity,
				'price'      => wc_format_decimal( (float) $item->get_subtotal() / $quantity ),
			);
		}

		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		$request = new QuoteRequest();
		$request->setTitle( __( 'Quote Request', 'tier-pricing-table' ) );
		$request->setStatus( QuoteRequestCPT::STATUS_READ );
		$request->setUserId( $order->get_customer_id() );
		$request->setCustomerEmail( $order->get_billing_email() );
		$request->setCustomFields( array(
			'name'  => array(
				'label' => __( 'Name', 'tier-pricing-table' ),
				'value' => $name,
				'type'  => 'text',
			),
			'email' => array(
				'label' => __( 'Email', 'tier-pricing-table' ),
				'value' => $order->get_billing_email(),
				'type'  => 'email',
			),
		) );

		if ( $items ) {
			$request->setItems( $items );
		}

		$request->setConvertedOrderId( $order->get_id() );
		/* translators: %s: order number */
		$request->addHistory( 'quote_created', sprintf( __( 'Quote started on the order screen (order #%s).', 'tier-pricing-table' ), $order->get_order_number() ) );
		$request->save();

		foreach ( QuoteRequest::getItemProductIds( $items ) as $productId ) {
			add_post_meta( $request->getId(), QuoteRequest::ITEM_PRODUCT_META, $productId );
		}

		return $request;
	}

	/**
	 * The quote's jobs: the reminder before the end date and the expiry itself. Sending again replaces them.
	 */
	public function schedule( WC_Order $order ) {
		$this->unscheduleAll( $order->get_id() );

		$validUntil = QuoteOrder::getValidUntil( $order );

		if ( '' === $validUntil || ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		$expiresAt = QuoteOrder::getExpiryTimestamp( $validUntil );

		as_schedule_single_action( $expiresAt, self::HOOK_EXPIRE, array( $order->get_id() ), self::GROUP );

		$days = QuoteSettings::getReminderDays();

		if ( $days > 0 ) {
			// on the morning of the day, store time
			$remindAt = $expiresAt - $days * DAY_IN_SECONDS + 9 * HOUR_IN_SECONDS;

			if ( $remindAt > time() + HOUR_IN_SECONDS ) {
				as_schedule_single_action( $remindAt, self::HOOK_REMIND, array( $order->get_id() ), self::GROUP );
			}
		}
	}

	protected function unscheduleAll( int $orderId ) {
		$this->unschedule( self::HOOK_EXPIRE, $orderId );
		$this->unschedule( self::HOOK_REMIND, $orderId );
	}

	protected function unschedule( string $hook, int $orderId ) {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, array( $orderId ), self::GROUP );
		}
	}

	/**
	 * Change the order's status without the status listener reacting to it.
	 */
	protected function setOrderStatus( WC_Order $order, string $status, string $note ) {
		if ( $order->has_status( $status ) ) {
			return;
		}

		self::$changingStatus = true;

		try {
			$order->update_status( $status, $note );
		} finally {
			self::$changingStatus = false;
		}
	}

	/**
	 * The unit price as WooCommerce stores order lines: without tax. Stores that enter prices with tax have the
	 * tax taken out first, so it is not added twice.
	 */
	protected function getLineTotal( \WC_Product $product, int $quantity, float $price ): float {
		if ( wc_prices_include_tax() && $product->is_taxable() ) {
			return (float) wc_get_price_excluding_tax( $product, array(
				'qty'   => $quantity,
				'price' => $price,
			) );
		}

		return $price * $quantity;
	}

	/**
	 * The customer account the request was sent from, if it still exists.
	 */
	protected function getAccountId( QuoteRequest $request ): int {
		$userId = $request->getUserId();

		return $userId && get_userdata( $userId ) ? $userId : 0;
	}

	/**
	 * The order gets the customer's details: their account's saved addresses when they were logged in, and the
	 * name and e-mail from the request.
	 */
	protected function fillCustomer( WC_Order $order, QuoteRequest $request ) {
		$userId = $this->getAccountId( $request );

		if ( $userId ) {
			try {
				$customer = new \WC_Customer( $userId );

				$order->set_address( $customer->get_billing(), 'billing' );
				$order->set_address( $customer->get_shipping(), 'shipping' );
			} catch ( \Exception $e ) {
				// an account WooCommerce cannot load: the request's own details below still apply
				unset( $e );
			}
		}

		$name = trim( wp_strip_all_tags( (string) $request->getCustomerName() ) );

		if ( '' !== $name && '' === $order->get_billing_first_name() && '' === $order->get_billing_last_name() ) {
			$parts = preg_split( '/\s+/', $name, 2 );

			$order->set_billing_first_name( $parts[0] );
			$order->set_billing_last_name( $parts[1] ?? '' );
		}

		// the address the customer asked to be answered at
		$email = sanitize_email( (string) $request->getCustomerEmail() );

		if ( is_email( $email ) ) {
			$order->set_billing_email( $email );
		} elseif ( $userId && '' === $order->get_billing_email() ) {
			$user = get_userdata( $userId );

			if ( $user && is_email( $user->user_email ) ) {
				$order->set_billing_email( $user->user_email );
			}
		}
	}
}
