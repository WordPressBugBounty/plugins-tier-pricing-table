<?php
/**
 * The products of a quote request, laid out like WooCommerce's order items: thumbnail, name with SKU and options,
 * unit price, quantity and total, the subtotal row and the actions bar. Before a quote exists the quantities and
 * prices can be changed; afterwards they show what the customer asked for.
 *
 * @var array[] $lines  product (WC_Product|null), name, url, image, sku, attributes, quantity, price, total,
 *                      qtyName, priceName
 * @var bool $locked    The request has a quote: its lines are read only.
 * @var float|null $total  The sum of the lines, null while a line has no price.
 * @var string $actions The actions bar (Create quote, or where the quote stands).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tptCurrency = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
?>
<div class="tpt-quote-items<?php echo $locked ? ' is-locked' : ''; ?>" data-tpt-quote-items>
	<div class="tpt-quote-items__scroll">
		<table class="tpt-quote-items__table">
			<thead>
			<tr>
				<th class="tpt-quote-items__item" colspan="2"><?php esc_html_e( 'Item', 'tier-pricing-table' ); ?></th>
				<th class="tpt-quote-items__num"><?php esc_html_e( 'Unit price', 'tier-pricing-table' ); ?></th>
				<th class="tpt-quote-items__num"><?php esc_html_e( 'Qty', 'tier-pricing-table' ); ?></th>
				<th class="tpt-quote-items__num"><?php esc_html_e( 'Total', 'tier-pricing-table' ); ?></th>
			</tr>
			</thead>
			<tbody>
			<?php foreach ( $lines as $tptLine ) : ?>
				<tr data-tpt-quote-line>
					<td class="tpt-quote-items__thumb">
						<div class="tpt-quote-items__image">
							<?php if ( $tptLine['image'] ) : ?>
								<?php echo wp_kses_post( $tptLine['image'] ); ?>
							<?php endif; ?>
						</div>
					</td>
					<td class="tpt-quote-items__name">
						<?php if ( $tptLine['url'] ) : ?>
							<a href="<?php echo esc_url( $tptLine['url'] ); ?>" class="tpt-quote-items__link"><?php echo esc_html( $tptLine['name'] ); ?></a>
						<?php else : ?>
							<span class="tpt-quote-items__link"><?php echo esc_html( $tptLine['name'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $tptLine['sku'] ) : ?>
							<span class="tpt-quote-items__meta"><strong><?php esc_html_e( 'SKU:', 'tier-pricing-table' ); ?></strong> <?php echo esc_html( $tptLine['sku'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $tptLine['attributes'] ) : ?>
							<span class="tpt-quote-items__meta"><?php echo esc_html( $tptLine['attributes'] ); ?></span>
						<?php endif; ?>
						<?php if ( ! $tptLine['product'] ) : ?>
							<span class="tpt-quote-items__meta tpt-quote-items__meta--warning"><?php esc_html_e( 'This product no longer exists.', 'tier-pricing-table' ); ?></span>
						<?php endif; ?>
					</td>
					<td class="tpt-quote-items__num">
						<?php if ( $locked ) : ?>
							<?php echo is_numeric( $tptLine['price'] ) ? wp_kses_post( wc_price( (float) $tptLine['price'] ) ) : '&ndash;'; ?>
						<?php else : ?>
							<span class="tpt-quote-items__price">
								<span class="tpt-quote-items__currency" aria-hidden="true"><?php echo esc_html( $tptCurrency ); ?></span>
								<input type="number" step="any" min="0" name="<?php echo esc_attr( $tptLine['priceName'] ); ?>" data-tpt-quote-price
									   value="<?php echo esc_attr( (string) $tptLine['price'] ); ?>"
									   placeholder="<?php esc_attr_e( 'Price', 'tier-pricing-table' ); ?>"
									   aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Unit price of %s', 'tier-pricing-table' ), $tptLine['name'] ) ); ?>">
							</span>
						<?php endif; ?>
					</td>
					<td class="tpt-quote-items__num tpt-quote-items__qty">
						<?php if ( $locked ) : ?>
							<span class="tpt-quote-items__times">&times;</span> <?php echo esc_html( (string) $tptLine['quantity'] ); ?>
						<?php else : ?>
							<span class="tpt-quote-items__times" aria-hidden="true">&times;</span>
							<input type="number" min="1" step="1" name="<?php echo esc_attr( $tptLine['qtyName'] ); ?>" data-tpt-quote-qty
								   value="<?php echo esc_attr( (string) $tptLine['quantity'] ); ?>"
								   aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Quantity of %s', 'tier-pricing-table' ), $tptLine['name'] ) ); ?>">
						<?php endif; ?>
					</td>
					<td class="tpt-quote-items__num">
						<strong data-tpt-quote-line-total><?php echo null !== $tptLine['total'] ? wp_kses_post( wc_price( $tptLine['total'] ) ) : '&ndash;'; ?></strong>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<div class="tpt-quote-items__totals">
		<table>
			<tr>
				<td class="tpt-quote-items__totals-label"><?php echo $locked ? esc_html__( 'Requested subtotal:', 'tier-pricing-table' ) : esc_html__( 'Items subtotal:', 'tier-pricing-table' ); ?></td>
				<td class="tpt-quote-items__totals-value"><strong data-tpt-quote-total><?php echo null !== $total ? wp_kses_post( wc_price( $total ) ) : '&ndash;'; ?></strong></td>
			</tr>
		</table>
		<p class="tpt-quote-items__totals-note">
			<?php
			if ( $locked ) {
				esc_html_e( 'What the customer asked for. The quote itself is changed in its order.', 'tier-pricing-table' );
			} elseif ( null === $total ) {
				esc_html_e( 'Set a unit price on every line to see the subtotal. Tax and shipping are added in the quote.', 'tier-pricing-table' );
			} else {
				esc_html_e( 'The customer\'s prices when they asked, before tax and shipping.', 'tier-pricing-table' );
			}
			?>
		</p>
	</div>

	<div class="tpt-quote-items__actions">
		<?php echo $actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built ?>
	</div>
</div>
