<?php
/**
 * Reminds the store of a quote request nobody has answered yet, plain text.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/plain/admin-request-waiting.php.
 *
 * @var TierPricingTable\Addons\RequestAQuote\Models\QuoteRequest $request
 * @var string $email_heading
 * @var string $additional_content
 * @var string $requestUrl
 * @var string $requestNumber
 * @var string $customerName
 * @var string $receivedOn
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html( wp_strip_all_tags( $email_heading ) );
echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

/* translators: 1: request number, 2: customer name, 3: date */
echo esc_html( sprintf( __( 'Quote request #%1$s from %2$s, received on %3$s, has no quote yet.', 'tier-pricing-table' ), $requestNumber, $customerName, $receivedOn ) ) . "\n\n";

foreach ( $request->getItems() as $tptItem ) {
	echo esc_html( $tptItem['name'] ) . ' x ' . esc_html( $tptItem['quantity'] ) . "\n";
}

echo "\n" . esc_url_raw( $requestUrl ) . "\n\n";

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) );
	echo "\n\n----------------------------------------\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
