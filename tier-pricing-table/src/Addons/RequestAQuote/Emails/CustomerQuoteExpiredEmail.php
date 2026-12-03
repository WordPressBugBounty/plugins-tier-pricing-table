<?php namespace TierPricingTable\Addons\RequestAQuote\Emails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tells the customer their quote expired.
 */
class CustomerQuoteExpiredEmail extends AbstractQuoteOrderEmail {

	public function __construct() {
		$this->id             = 'tpt_customer_quote_expired';
		$this->title          = __( 'Quote expired', 'tier-pricing-table' );
		$this->description    = __( 'Sent to the customer when their quote expires without being accepted.', 'tier-pricing-table' );
		$this->template_html  = 'emails/customer-quote-expired.php';
		$this->template_plain = 'emails/plain/customer-quote-expired.php';
		$this->customer_email = true;

		parent::__construct();

		add_action( 'tiered_pricing_table/request_quote/quote_expired', array( $this, 'triggerForCustomer' ), 10, 2 );
	}

	public function get_default_subject() {
		return __( '[{site_title}] Your quote #{quote_number} has expired', 'tier-pricing-table' );
	}

	public function get_default_heading() {
		return __( 'Your quote has expired', 'tier-pricing-table' );
	}

	public function get_default_additional_content() {
		return __( 'Still interested? Reply to this e-mail and we will send you a new quote.', 'tier-pricing-table' );
	}
}
