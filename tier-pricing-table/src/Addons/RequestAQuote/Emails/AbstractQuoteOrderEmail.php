<?php namespace TierPricingTable\Addons\RequestAQuote\Emails;

use TierPricingTable\Addons\RequestAQuote\Models\QuoteRequest;
use TierPricingTable\Addons\RequestAQuote\Quotes\QuoteLinks;
use TierPricingTable\Addons\RequestAQuote\Quotes\QuoteOrder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An e-mail about a quote (the "Your quote" e-mail, its reminder, its expiry, the store's "declined" notice).
 * The object is the quote's order; the request gives the number the customer knows.
 */
abstract class AbstractQuoteOrderEmail extends \WC_Email {

	/**
	 * @var QuoteRequest|null
	 */
	public $request = null;

	/**
	 * The customer's reason, for the "declined" e-mail.
	 *
	 * @var string
	 */
	public $reason = '';

	public function __construct() {
		$this->template_base = dirname( __DIR__ ) . '/views/';
		$this->placeholders  = array_merge( $this->placeholders, array(
			'{quote_number}'  => '',
			'{valid_until}'   => '',
			'{customer_name}' => '',
			'{order_number}'  => '',
		) );

		parent::__construct();
	}

	/**
	 * Load the quote and fill the placeholders; false when there is nothing to send.
	 *
	 * @param  mixed  $orderId
	 */
	protected function setUp( $orderId ): bool {
		$order = QuoteOrder::get( (int) $orderId );

		if ( ! $order ) {
			return false;
		}

		$this->set_object( $order );

		return true;
	}

	/**
	 * The quote, its request and the placeholders. WooCommerce's e-mail preview calls this with a sample order.
	 *
	 * @param  mixed  $object
	 */
	public function set_object( $object ) {
		parent::set_object( $object );

		if ( ! $object instanceof \WC_Order ) {
			return;
		}

		$requestId     = QuoteOrder::getRequestId( $object );
		$request       = $requestId ? new QuoteRequest( $requestId ) : null;
		$this->request = $request && $request->getId() ? $request : null;
		$validUntil    = QuoteOrder::getValidUntil( $object );

		$this->placeholders['{quote_number}']  = (string) ( $requestId ?: $object->get_order_number() );
		// the preview's sample order has no end date: a month from today
		$this->placeholders['{valid_until}']   = QuoteOrder::formatDate( '' !== $validUntil ? $validUntil : QuoteOrder::getDefaultValidUntil( 30 ) );
		$this->placeholders['{customer_name}'] = trim( $object->get_formatted_billing_full_name() ) ?: $object->get_billing_email();
		$this->placeholders['{order_number}']  = $object->get_order_number();
	}

	protected function getTemplateArgs( bool $plainText ): array {
		$order = $this->object instanceof \WC_Order ? $this->object : null;

		return array(
			'order'              => $order,
			'request'            => $this->request,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => ! $this->is_customer_email(),
			'plain_text'         => $plainText,
			'email'              => $this,
			'quoteNumber'        => $this->placeholders['{quote_number}'],
			// the preview's sample order has no end date: a month from today
			'validUntil'         => $order ? ( QuoteOrder::getValidUntil( $order ) ?: ( QuoteOrder::getRequestId( $order ) ? '' : QuoteOrder::getDefaultValidUntil( 30 ) ) ) : '',
			'message'            => $order ? QuoteOrder::getMessage( $order ) : '',
			'viewUrl'            => $order ? QuoteLinks::getViewUrl( $order ) : '',
			'payUrl'             => $order ? QuoteLinks::getPayUrl( $order ) : '',
			'reason'             => '' !== $this->reason || ( $order && QuoteOrder::getRequestId( $order ) ) ? $this->reason : __( 'Sample reason: we found a better price elsewhere.', 'tier-pricing-table' ),
		);
	}

	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->getTemplateArgs( false ), '', $this->template_base );
	}

	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->getTemplateArgs( true ), '', $this->template_base );
	}

	protected function sendNow() {
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
	}

	/**
	 * Customer e-mails go to the quote's billing address.
	 *
	 * @param  mixed  $orderId
	 * @param  mixed  $requestId
	 */
	public function triggerForCustomer( $orderId, $requestId = 0 ) {
		$this->setup_locale();

		if ( $this->setUp( $orderId ) ) {
			$this->recipient = $this->object->get_billing_email();
			$this->sendNow();
		}

		$this->restore_locale();
	}
}
