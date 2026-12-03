<?php
/**
 * The quote above the payment methods on WooCommerce's payment page.
 *
 * This template can be overridden by copying it to yourtheme/tiered-pricing-table/frontend/quotes/pay-page-panel.php.
 *
 * @var WC_Order $order
 * @var int $requestId
 * @var string $validUntil Y-m-d or ''
 * @var string $message
 * @var string $viewUrl
 * @var bool $isQuote Still a quote (not yet accepted)
 */

use TierPricingTable\Addons\RequestAQuote\Quotes\QuoteOrder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="tpt-pay-quote" style="margin: 0 0 1.5em; padding: 1em 1.25em; border: 1px solid rgba(0,0,0,.12); border-radius: 6px;">
	<p style="margin: 0 0 .35em;">
		<strong>
			<?php
				/* translators: %s: quote number */
				echo esc_html( sprintf( __( 'Quote #%s', 'tier-pricing-table' ), $requestId ) );
			?>
		</strong>
		<?php if ( '' !== $validUntil ) : ?>
			&middot;
			<?php
				/* translators: %s: date */
				echo esc_html( sprintf( __( 'valid until %s', 'tier-pricing-table' ), QuoteOrder::formatDate( $validUntil ) ) );
			?>
		<?php endif; ?>
	</p>
	<?php if ( '' !== $message ) : ?>
		<p style="margin: 0 0 .35em; white-space: pre-line;"><?php echo esc_html( $message ); ?></p>
	<?php endif; ?>
	<p style="margin: 0; font-size: .9em;">
		<?php if ( $isQuote ) : ?>
			<?php esc_html_e( 'Choose how to pay, then click "Accept and pay" to place the order at these prices.', 'tier-pricing-table' ); ?>
		<?php endif; ?>
		<a href="<?php echo esc_url( $viewUrl ); ?>"><?php esc_html_e( 'View, print or decline the quote', 'tier-pricing-table' ); ?></a>
	</p>
</div>
