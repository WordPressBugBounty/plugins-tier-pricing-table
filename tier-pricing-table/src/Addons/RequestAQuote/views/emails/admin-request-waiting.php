<?php
/**
 * Reminds the store of a quote request nobody has answered yet.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/admin-request-waiting.php.
 *
 * @var TierPricingTable\Addons\RequestAQuote\Models\QuoteRequest $request
 * @var string $email_heading
 * @var string $additional_content
 * @var string $requestUrl
 * @var string $requestNumber
 * @var string $customerName
 * @var string $receivedOn
 * @var WC_Email $email
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<p>
	<?php
		/* translators: 1: request number, 2: customer name, 3: date */
		echo esc_html( sprintf( __( 'Quote request #%1$s from %2$s, received on %3$s, has no quote yet.', 'tier-pricing-table' ), $requestNumber, $customerName, $receivedOn ) );
	?>
</p>

<ul>
	<?php foreach ( $request->getItems() as $tptItem ) : ?>
		<li><?php echo esc_html( $tptItem['name'] ); ?> &times; <?php echo esc_html( $tptItem['quantity'] ); ?></li>
	<?php endforeach; ?>
</ul>

<p><a href="<?php echo esc_url( $requestUrl ); ?>"><?php esc_html_e( 'Open the request', 'tier-pricing-table' ); ?></a></p>

<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
