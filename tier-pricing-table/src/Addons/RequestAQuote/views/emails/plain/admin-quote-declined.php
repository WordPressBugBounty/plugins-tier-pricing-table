<?php
/**
 * The "quote declined" e-mail to the store, plain text.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/plain/admin-quote-declined.php.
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

/* translators: 1: customer name, 2: quote number */
echo esc_html( sprintf( __( '%1$s declined quote #%2$s.', 'tier-pricing-table' ), trim( $order->get_formatted_billing_full_name() ) ?: $order->get_billing_email(), $quoteNumber ) ) . "\n\n";

if ( '' !== $reason ) {
	echo esc_html__( 'Their reason:', 'tier-pricing-table' ) . "\n" . esc_html( $reason ) . "\n\n";
} else {
	echo esc_html__( 'They did not give a reason.', 'tier-pricing-table' ) . "\n\n";
}

echo esc_url_raw( $order->get_edit_order_url() ) . "\n\n";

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
