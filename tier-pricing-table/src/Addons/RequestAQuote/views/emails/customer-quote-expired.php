<?php
/**
 * Tells the customer their quote expired.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/customer-quote-expired.php.
 *
 * @var WC_Order $order
 * @var string $email_heading
 * @var string $additional_content
 * @var string $quoteNumber
 * @var string $validUntil
 * @var string $message
 * @var string $viewUrl
 * @var string $payUrl
 * @var string $reason
 * @var WC_Email $email
 */

use TierPricingTable\Addons\RequestAQuote\Quotes\QuoteOrder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<p>
	<?php
		/* translators: 1: quote number, 2: date */
		echo esc_html( sprintf( __( 'Your quote #%1$s expired on %2$s, so it can no longer be accepted. For your records, this is what it included:', 'tier-pricing-table' ), $quoteNumber, QuoteOrder::formatDate( $validUntil ) ) );
	?>
</p>

<?php
wc_get_template( 'emails/quote-details.php', array(
	'order'       => $order,
	'message'     => $message,
	'viewUrl'     => $viewUrl,
	'payUrl'      => $payUrl,
	'showButtons' => false,
), '', $email->template_base );

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
