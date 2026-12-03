<?php namespace TierPricingTable\Addons\RequestAQuote\Emails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A reminder to a customer who has not answered a quote, a few days before it expires.
 */
class CustomerQuoteReminderEmail extends AbstractQuoteOrderEmail {

	public function __construct() {
		$this->id             = 'tpt_customer_quote_reminder';
		$this->title          = __( 'Quote reminder', 'tier-pricing-table' );
		$this->description    = __( 'Sent to the customer a few days before their quote expires, if they have not answered yet. Set the number of days in the Request a Quote settings.', 'tier-pricing-table' );
		$this->template_html  = 'emails/customer-quote-reminder.php';
		$this->template_plain = 'emails/plain/customer-quote-reminder.php';
		$this->customer_email = true;

		parent::__construct();

		add_action( 'tiered_pricing_table/request_quote/quote_reminder', array( $this, 'triggerForCustomer' ), 10, 2 );
	}

	public function get_default_subject() {
		return __( '[{site_title}] Your quote #{quote_number} is valid until {valid_until}', 'tier-pricing-table' );
	}

	public function get_default_heading() {
		return __( 'A reminder about your quote', 'tier-pricing-table' );
	}

	public function get_default_additional_content() {
		return __( 'Questions about the quote? Just reply to this e-mail.', 'tier-pricing-table' );
	}
}
