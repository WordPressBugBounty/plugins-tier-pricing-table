<?php
/**
 * The "Quote" box on the order screen of a quote.
 *
 * @var WC_Order $order
 * @var string $nonce
 * @var bool $isSent
 * @var int $sentAt
 * @var string $validUntil
 * @var string $today
 * @var string $message
 * @var int $requestId
 * @var string $requestUrl
 * @var string $viewUrl
 * @var bool $canSend
 * @var bool $isQuote
 * @var bool $isExpired
 */

use TierPricingTable\Addons\RequestAQuote\Quotes\OrderAdmin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="tpt-quote-order-box">
	<input type="hidden" name="tpt_quote_box_nonce" value="<?php echo esc_attr( $nonce ); ?>">

	<?php if ( $requestId ) : ?>
		<p style="margin-top: 0;">
			<a href="<?php echo esc_url( $requestUrl ); ?>">
				<?php
					/* translators: %s: request number */
					echo esc_html( sprintf( __( 'Request #%s', 'tier-pricing-table' ), $requestId ) );
				?>
			</a>
			<?php $statusLabel = OrderAdmin::getRequestStatusLabel( $requestId ); ?>
			<?php if ( '' !== $statusLabel ) : ?>
				&middot; <?php echo esc_html( $statusLabel ); ?>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( $isSent ) : ?>
		<p class="description" style="margin-top: 0;">
			<?php
				/* translators: 1: date, 2: time */
				echo esc_html( sprintf( __( 'Sent on %1$s at %2$s.', 'tier-pricing-table' ), wp_date( (string) get_option( 'date_format' ), $sentAt ), wp_date( (string) get_option( 'time_format' ), $sentAt ) ) );
			?>
			<?php if ( $isExpired ) : ?>
				<strong><?php esc_html_e( 'Expired.', 'tier-pricing-table' ); ?></strong>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( $canSend ) : ?>
		<p>
			<label for="tpt_quote_valid_until" style="display: block; font-weight: 600; margin-bottom: 4px;"><?php esc_html_e( 'Valid until', 'tier-pricing-table' ); ?></label>
			<input type="date" id="tpt_quote_valid_until" name="tpt_quote_valid_until" value="<?php echo esc_attr( $validUntil ); ?>" min="<?php echo esc_attr( $today ); ?>" style="width: 100%;">
			<span class="description"><?php esc_html_e( 'Empty: no end date.', 'tier-pricing-table' ); ?></span>
		</p>
		<p>
			<label for="tpt_quote_message" style="display: block; font-weight: 600; margin-bottom: 4px;"><?php esc_html_e( 'Message to the customer', 'tier-pricing-table' ); ?></label>
			<textarea id="tpt_quote_message" name="tpt_quote_message" rows="4" style="width: 100%;" placeholder="<?php esc_attr_e( 'For example: delivery time, payment terms, what the price includes.', 'tier-pricing-table' ); ?>"><?php echo esc_textarea( $message ); ?></textarea>
		</p>
		<p style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 0;">
			<button type="submit" class="button button-primary" name="tpt_send_quote" value="1">
				<?php echo $isSent ? esc_html__( 'Save and send again', 'tier-pricing-table' ) : esc_html__( 'Save and send quote', 'tier-pricing-table' ); ?>
			</button>
			<a href="<?php echo esc_url( $viewUrl ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'tier-pricing-table' ); ?></a>
		</p>
		<?php if ( ! $isQuote ) : ?>
			<p class="description"><?php esc_html_e( 'Sending sets the order status back to Quote.', 'tier-pricing-table' ); ?></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Change products, prices, shipping and fees in the order on the left. The customer gets an e-mail to accept and pay, or decline.', 'tier-pricing-table' ); ?></p>
		<?php endif; ?>
	<?php else : ?>
		<p style="margin-bottom: 0;"><a href="<?php echo esc_url( $viewUrl ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View the quote page', 'tier-pricing-table' ); ?></a></p>
	<?php endif; ?>
</div>
