<?php
/**
 * The quote in quote e-mails: the store's message, the products with their prices, the totals and the buttons.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/quote-details.php.
 *
 * @var WC_Order $order
 * @var string $message
 * @var string $viewUrl
 * @var string $payUrl
 * @var bool $showButtons
 * @var bool $sent_to_admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tptBase      = (string) get_option( 'woocommerce_email_base_color', '#720eec' );
$tptBaseText  = function_exists( 'wc_light_or_dark' ) ? wc_light_or_dark( $tptBase, '#202020', '#ffffff' ) : '#ffffff';
$tptTaxIncl   = 'incl' === get_option( 'woocommerce_tax_display_cart' );
$tptTextAlign = is_rtl() ? 'right' : 'left';
?>

<?php if ( '' !== $message ) : ?>
	<div style="margin: 0 0 24px; padding: 12px 16px; border-left: 3px solid <?php echo esc_attr( $tptBase ); ?>; background: #f6f7f7; white-space: pre-line;"><?php echo esc_html( $message ); ?></div>
<?php endif; ?>

<div style="margin-bottom: 32px;">
	<table class="td" cellspacing="0" cellpadding="6" border="1" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif;">
		<thead>
		<tr>
			<th class="td" scope="col" style="text-align: <?php echo esc_attr( $tptTextAlign ); ?>;"><?php esc_html_e( 'Product', 'tier-pricing-table' ); ?></th>
			<th class="td" scope="col" style="text-align: <?php echo esc_attr( $tptTextAlign ); ?>;"><?php esc_html_e( 'Quantity', 'tier-pricing-table' ); ?></th>
			<th class="td" scope="col" style="text-align: <?php echo esc_attr( $tptTextAlign ); ?>;"><?php esc_html_e( 'Unit price', 'tier-pricing-table' ); ?></th>
			<th class="td" scope="col" style="text-align: <?php echo esc_attr( $tptTextAlign ); ?>;"><?php esc_html_e( 'Total', 'tier-pricing-table' ); ?></th>
		</tr>
		</thead>
		<tbody>
		<?php foreach ( $order->get_items() as $tptItem ) : ?>
			<?php
			if ( ! $tptItem instanceof WC_Order_Item_Product ) {
				continue;
			}
			$tptProduct = $tptItem->get_product();
			?>
			<tr>
				<td class="td" style="text-align: <?php echo esc_attr( $tptTextAlign ); ?>; vertical-align: middle;">
					<?php echo esc_html( $tptItem->get_name() ); ?>
					<?php if ( $tptProduct && $tptProduct->get_sku() ) : ?>
						<br><small><?php esc_html_e( 'SKU:', 'tier-pricing-table' ); ?> <?php echo esc_html( $tptProduct->get_sku() ); ?></small>
					<?php endif; ?>
					<?php echo wp_kses_post( (string) wc_display_item_meta( $tptItem, array( 'echo' => false ) ) ); ?>
				</td>
				<td class="td" style="text-align: <?php echo esc_attr( $tptTextAlign ); ?>; vertical-align: middle;"><?php echo esc_html( wc_stock_amount( $tptItem->get_quantity() ) ); ?></td>
				<td class="td" style="text-align: <?php echo esc_attr( $tptTextAlign ); ?>; vertical-align: middle;"><?php echo wp_kses_post( wc_price( $order->get_item_subtotal( $tptItem, $tptTaxIncl, true ), array( 'currency' => $order->get_currency() ) ) ); ?></td>
				<td class="td" style="text-align: <?php echo esc_attr( $tptTextAlign ); ?>; vertical-align: middle;"><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $tptItem ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
		<tfoot>
		<?php foreach ( $order->get_order_item_totals() as $tptKey => $tptTotal ) : ?>
			<?php
			if ( 'payment_method' === $tptKey ) {
				continue;
			}
			?>
			<tr>
				<th class="td" scope="row" colspan="3" style="text-align: <?php echo esc_attr( $tptTextAlign ); ?>;"><?php echo wp_kses_post( (string) $tptTotal['label'] ); ?></th>
				<td class="td" style="text-align: <?php echo esc_attr( $tptTextAlign ); ?>;"><?php echo wp_kses_post( (string) $tptTotal['value'] ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tfoot>
	</table>
</div>

<?php if ( $showButtons ) : ?>
	<p style="margin: 0 0 12px;">
		<a href="<?php echo esc_url( $payUrl ); ?>" style="display: inline-block; background: <?php echo esc_attr( $tptBase ); ?>; color: <?php echo esc_attr( $tptBaseText ); ?>; padding: 12px 22px; border-radius: 4px; text-decoration: none; font-weight: 600;"><?php esc_html_e( 'Accept and pay', 'tier-pricing-table' ); ?></a>
	</p>
	<p style="margin: 0 0 32px;">
		<a href="<?php echo esc_url( $viewUrl ); ?>"><?php esc_html_e( 'View, print or decline the quote', 'tier-pricing-table' ); ?></a>
	</p>
<?php endif; ?>
