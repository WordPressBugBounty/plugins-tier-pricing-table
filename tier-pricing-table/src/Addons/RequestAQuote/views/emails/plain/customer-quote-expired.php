<?php
/**
 * The quote expiry e-mail, plain text.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/plain/customer-quote-expired.php.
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

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html( wp_strip_all_tags( $email_heading ) );
echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

/* translators: 1: quote number, 2: date */
echo esc_html( sprintf( __( 'Your quote #%1$s expired on %2$s, so it can no longer be accepted. For your records, this is what it included:', 'tier-pricing-table' ), $quoteNumber, QuoteOrder::formatDate( $validUntil ) ) ) . "\n\n";

wc_get_template( 'emails/plain/quote-details.php', array(
	'order'       => $order,
	'message'     => $message,
	'viewUrl'     => $viewUrl,
	'payUrl'      => $payUrl,
	'showButtons' => false,
), '', $email->template_base );

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) );
	echo "\n\n----------------------------------------\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
