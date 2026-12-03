<?php namespace TierPricingTable\Addons\RequestAQuote\Emails;

use TierPricingTable\Addons\RequestAQuote\Models\QuoteRequest;
use TierPricingTable\Addons\RequestAQuote\Quotes\QuoteSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reminds the store of a quote request nobody has answered yet.
 */
class AdminRequestWaitingEmail extends \WC_Email {

	public function __construct() {
		$this->id             = 'tpt_admin_request_waiting';
		$this->title          = __( 'Quote request waiting', 'tier-pricing-table' );
		$this->description    = __( 'Sent to the store when a quote request has had no quote for a while. Set the number of hours in the Request a Quote settings.', 'tier-pricing-table' );
		$this->template_html  = 'emails/admin-request-waiting.php';
		$this->template_plain = 'emails/plain/admin-request-waiting.php';
		$this->template_base  = dirname( __DIR__ ) . '/views/';
		$this->placeholders   = array(
			'{quote_number}' => '',
			'{hours}'        => '',
		);

		parent::__construct();

		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );

		add_action( 'tiered_pricing_table/request_quote/request_waiting', array( $this, 'trigger' ) );
	}

	/**
	 * @param  mixed  $requestId
	 */
	public function trigger( $requestId ) {
		$request = new QuoteRequest( (int) $requestId );

		if ( ! $request->getId() ) {
			return;
		}

		$this->setup_locale();

		$this->object                          = $request;
		$this->placeholders['{quote_number}'] = (string) $request->getId();
		$this->placeholders['{hours}']        = (string) QuoteSettings::getOwnerReminderHours();

		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		$this->restore_locale();
	}

	/**
	 * WooCommerce's e-mail preview passes a sample order: the subject gets a sample number.
	 *
	 * @param  mixed  $object
	 */
	public function set_object( $object ) {
		parent::set_object( $object );

		if ( ! $object instanceof QuoteRequest ) {
			$this->placeholders['{quote_number}'] = '1234';
		}
	}

	protected function getTemplateArgs( bool $plainText ): array {
		$request = $this->object instanceof QuoteRequest ? $this->object : $this->getSampleRequest();

		return array(
			'request'            => $request,
			'requestNumber'      => $request->getId() ? (string) $request->getId() : '1234',
			'customerName'       => (string) ( $request->getCustomerName() ?: $request->getCustomerEmail() ),
			'receivedOn'         => $request->getId() ? (string) get_the_date( '', $request->getId() ) : date_i18n( (string) get_option( 'date_format' ) ),
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => true,
			'plain_text'         => $plainText,
			'email'              => $this,
			'requestUrl'         => $request->getId() ? admin_url( 'post.php?post=' . $request->getId() . '&action=edit' ) : admin_url( 'edit.php?post_type=tpt-quote-request' ),
		);
	}

	/**
	 * For WooCommerce's e-mail preview, which has no request to show.
	 */
	protected function getSampleRequest(): QuoteRequest {
		$request = new QuoteRequest();
		$request->setCustomerEmail( 'john@example.com' );
		$request->setCustomFields( array(
			'name' => array(
				'label' => __( 'Name', 'tier-pricing-table' ),
				'value' => 'John Doe',
			),
		) );
		$request->setItems( array(
			array(
				'product_id' => 1,
				'name'       => __( 'Sample Product', 'tier-pricing-table' ),
				'quantity'   => 50,
			),
		) );

		return $request;
	}

	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->getTemplateArgs( false ), '', $this->template_base );
	}

	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->getTemplateArgs( true ), '', $this->template_base );
	}

	public function get_default_subject() {
		return __( '[{site_title}] Quote request #{quote_number} is waiting for a reply', 'tier-pricing-table' );
	}

	public function get_default_heading() {
		return __( 'A quote request is waiting', 'tier-pricing-table' );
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
