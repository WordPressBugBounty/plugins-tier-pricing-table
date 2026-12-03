<?php
/**
 * Tells the store a customer declined a quote.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/admin-quote-declined.php.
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
		/* translators: 1: customer name, 2: quote number */
		echo esc_html( sprintf( __( '%1$s declined quote #%2$s.', 'tier-pricing-table' ), trim( $order->get_formatted_billing_full_name() ) ?: $order->get_billing_email(), $quoteNumber ) );
	?>
</p>
<?php if ( '' !== $reason ) : ?>
	<p><strong><?php esc_html_e( 'Their reason:', 'tier-pricing-table' ); ?></strong></p>
	<blockquote style="margin: 0 0 24px; padding: 12px 16px; background: #f6f7f7; white-space: pre-line;"><?php echo esc_html( $reason ); ?></blockquote>
<?php else : ?>
	<p><?php esc_html_e( 'They did not give a reason.', 'tier-pricing-table' ); ?></p>
<?php endif; ?>
<p><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php esc_html_e( 'Open the quote', 'tier-pricing-table' ); ?></a></p>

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
