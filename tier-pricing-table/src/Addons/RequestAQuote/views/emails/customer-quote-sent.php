<?php
/**
 * The "Your quote" e-mail: the quote the store sent, with the buttons to accept and pay or decline it.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/customer-quote-sent.php.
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
	if ( '' !== $validUntil ) {
		/* translators: 1: quote number, 2: date */
		echo esc_html( sprintf( __( 'Here is your quote #%1$s. It is valid until %2$s.', 'tier-pricing-table' ), $quoteNumber, QuoteOrder::formatDate( $validUntil ) ) );
	} else {
		/* translators: %s: quote number */
		echo esc_html( sprintf( __( 'Here is your quote #%s.', 'tier-pricing-table' ), $quoteNumber ) );
	}
	?>
</p>
<p><?php esc_html_e( 'To order at these prices, click "Accept and pay". You can also view the quote online, print it or let us know if it is not right for you.', 'tier-pricing-table' ); ?></p>

<?php
wc_get_template( 'emails/quote-details.php', array(
	'order'       => $order,
	'message'     => $message,
	'viewUrl'     => $viewUrl,
	'payUrl'      => $payUrl,
	'showButtons' => true,
), '', $email->template_base );

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
