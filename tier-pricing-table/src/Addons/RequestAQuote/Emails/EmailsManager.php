<?php namespace TierPricingTable\Addons\RequestAQuote\Emails;

class EmailsManager {

	public function __construct() {
		add_filter( 'woocommerce_email_classes', array( $this, 'register_emails' ) );
	}

	/**
	 * Register custom WooCommerce emails.
	 *
	 * @param array $emails
	 * @return array
	 */
	public function register_emails( $emails ) {
		require_once 'AdminQuoteEmail.php';
		require_once 'CustomerQuoteEmail.php';

		$emails['AdminQuoteEmail']    = new AdminQuoteEmail();
		$emails['CustomerQuoteEmail'] = new CustomerQuoteEmail();

		// the quote itself, its reminder and its expiry; the store's notices about declined and waiting requests
		$emails['TPT_Customer_Quote_Sent']     = new CustomerQuoteSentEmail();
		$emails['TPT_Customer_Quote_Reminder'] = new CustomerQuoteReminderEmail();
		$emails['TPT_Customer_Quote_Expired']  = new CustomerQuoteExpiredEmail();
		$emails['TPT_Admin_Quote_Declined']    = new AdminQuoteDeclinedEmail();
		$emails['TPT_Admin_Request_Waiting']   = new AdminRequestWaitingEmail();

		return $emails;
	}
}
