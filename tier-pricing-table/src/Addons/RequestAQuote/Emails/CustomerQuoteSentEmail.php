<?php namespace TierPricingTable\Addons\RequestAQuote\Emails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Your quote": the quote the store sent, with buttons to accept and pay or decline it.
 */
class CustomerQuoteSentEmail extends AbstractQuoteOrderEmail {

	public function __construct() {
		$this->id             = 'tpt_customer_quote_sent';
		$this->title          = __( 'Quote sent', 'tier-pricing-table' );
		$this->description    = __( 'Sent to the customer with their quote: the products, prices, end date and the buttons to accept and pay or decline it.', 'tier-pricing-table' );
		$this->template_html  = 'emails/customer-quote-sent.php';
		$this->template_plain = 'emails/plain/customer-quote-sent.php';
		$this->customer_email = true;

		parent::__construct();

		add_action( 'tiered_pricing_table/request_quote/quote_sent', array( $this, 'triggerForCustomer' ), 10, 2 );
	}

	public function get_default_subject() {
		return __( '[{site_title}] Your quote #{quote_number} is ready', 'tier-pricing-table' );
	}

	public function get_default_heading() {
		return __( 'Your quote is ready', 'tier-pricing-table' );
	}

	public function get_default_additional_content() {
		return __( 'Questions about the quote? Just reply to this e-mail.', 'tier-pricing-table' );
	}
}
