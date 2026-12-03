<?php namespace TierPricingTable\Addons\RequestAQuote\Emails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tells the store a customer declined a quote, with their reason.
 */
class AdminQuoteDeclinedEmail extends AbstractQuoteOrderEmail {

	public function __construct() {
		$this->id             = 'tpt_admin_quote_declined';
		$this->title          = __( 'Quote declined', 'tier-pricing-table' );
		$this->description    = __( 'Sent to the store when a customer declines a quote, with the reason they gave.', 'tier-pricing-table' );
		$this->template_html  = 'emails/admin-quote-declined.php';
		$this->template_plain = 'emails/plain/admin-quote-declined.php';

		parent::__construct();

		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );

		add_action( 'tiered_pricing_table/request_quote/quote_declined', array( $this, 'trigger' ), 10, 3 );
	}

	/**
	 * @param  mixed  $orderId
	 * @param  mixed  $requestId
	 * @param  mixed  $reason
	 */
	public function trigger( $orderId, $requestId = 0, $reason = '' ) {
		$this->setup_locale();

		if ( $this->setUp( $orderId ) ) {
			$this->reason = is_string( $reason ) ? $reason : '';
			$this->sendNow();
		}

		$this->restore_locale();
	}

	/**
	 * Replies go to the customer.
	 */
	public function get_headers() {
		$headers = parent::get_headers();

		if ( $this->object instanceof \WC_Order && is_email( $this->object->get_billing_email() ) ) {
			$name     = str_replace( array( "\r", "\n", '"', '<', '>', ',' ), '', $this->object->get_formatted_billing_full_name() );
			$headers .= 'Reply-to: ' . ( '' !== trim( $name ) ? trim( $name ) . ' ' : '' ) . '<' . $this->object->get_billing_email() . ">\r\n";
		}

		return $headers;
	}

	public function get_default_subject() {
		return __( '[{site_title}] {customer_name} declined quote #{quote_number}', 'tier-pricing-table' );
	}

	public function get_default_heading() {
		return __( 'Quote declined', 'tier-pricing-table' );
	}

	public function init_form_fields() {
		parent::init_form_fields();

		$this->form_fields = array_merge( array_slice( $this->form_fields, 0, 1, true ), array(
			'recipient' => array(
				'title'       => __( 'Recipient(s)', 'tier-pricing-table' ),
				'type'        => 'text',
				/* translators: %s: the site's admin e-mail */
				'description' => sprintf( __( 'Enter recipients (comma separated) for this email. Defaults to %s.', 'tier-pricing-table' ), '<code>' . esc_attr( get_option( 'admin_email' ) ) . '</code>' ),
				'placeholder' => '',
				'default'     => '',
				'desc_tip'    => true,
			),
		), array_slice( $this->form_fields, 1, null, true ) );
	}
}
