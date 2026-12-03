<?php
/**
 * The quote in plain-text quote e-mails.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/plain/quote-details.php.
 *
 * @var WC_Order $order
 * @var string $message
 * @var string $viewUrl
 * @var string $payUrl
 * @var bool $showButtons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( '' !== $message ) {
	echo esc_html( wp_strip_all_tags( $message ) ) . "\n\n";
}

foreach ( $order->get_items() as $tptItem ) {
	if ( ! $tptItem instanceof WC_Order_Item_Product ) {
		continue;
	}

	echo esc_html( wp_strip_all_tags( $tptItem->get_name() ) ) . ' x ' . esc_html( wc_stock_amount( $tptItem->get_quantity() ) ) . ': ' . esc_html( wp_strip_all_tags( $order->get_formatted_line_subtotal( $tptItem ) ) ) . "\n";
}

echo "\n";

foreach ( $order->get_order_item_totals() as $tptKey => $tptTotal ) {
	if ( 'payment_method' === $tptKey ) {
		continue;
	}

	echo esc_html( wp_strip_all_tags( (string) $tptTotal['label'] ) ) . ' ' . esc_html( wp_strip_all_tags( (string) $tptTotal['value'] ) ) . "\n";
}

if ( $showButtons ) {
	echo "\n" . esc_html__( 'Accept and pay:', 'tier-pricing-table' ) . ' ' . esc_url_raw( $payUrl ) . "\n";
	echo esc_html__( 'View, print or decline the quote:', 'tier-pricing-table' ) . ' ' . esc_url_raw( $viewUrl ) . "\n";
}

echo "\n";
