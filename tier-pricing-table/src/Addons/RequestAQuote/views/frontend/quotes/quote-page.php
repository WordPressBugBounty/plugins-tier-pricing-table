<?php
/**
 * The quote page: the quote as a document, with the customer's buttons. A page of its own (no theme), so it looks
 * the same on every store and prints as a clean document.
 *
 * This template can be overridden by copying it to yourtheme/tiered-pricing-table/frontend/quotes/quote-page.php.
 *
 * @var string $state open, accepted, ordered, declined, expired, withdrawn, draft or invalid
 * @var WC_Order|null $order
 * @var int $requestId
 * @var string $validUntil Y-m-d or ''
 * @var string $message
 * @var int $sentAt
 * @var string $reason The customer's reason for declining
 * @var string $payUrl
 * @var string $formUrl
 * @var array $store name, logo, address, email
 * @var string $accent
 * @var bool $storeView A store manager looking at the customer's quote
 */

use TierPricingTable\Addons\RequestAQuote\Quotes\QuoteOrder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tptTitle = $order
	/* translators: %s: quote number */
	? sprintf( __( 'Quote #%s', 'tier-pricing-table' ), $requestId )
	: __( 'Quote not found', 'tier-pricing-table' );

$tptTaxDisplay = get_option( 'woocommerce_tax_display_cart' );
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $tptTitle . ' · ' . $store['name'] ); ?></title>
	<style>
		:root {
			--ink: #1d2327;
			--muted: #5b6168;
			--line: #e3e5e8;
			--paper: #ffffff;
			--ground: #f3f4f6;
			--accent: <?php echo esc_html( $accent ); ?>;
		}
		* { box-sizing: border-box; }
		body { margin: 0; background: var(--ground); color: var(--ink); font: 15px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
		.sheet { max-width: 860px; margin: 32px auto; background: var(--paper); border-radius: 10px; box-shadow: 0 1px 3px rgba(0,0,0,.06), 0 8px 24px rgba(0,0,0,.05); padding: 40px 44px; }
		.top { display: flex; justify-content: space-between; gap: 24px; align-items: flex-start; flex-wrap: wrap; }
		.store-logo { max-height: 56px; max-width: 220px; display: block; margin-bottom: 10px; }
		.store-name { font-weight: 600; font-size: 17px; margin: 0 0 4px; }
		.small { color: var(--muted); font-size: 13px; }
		h1 { font-size: 28px; line-height: 1.2; margin: 0 0 6px; text-align: right; letter-spacing: -.01em; }
		.facts { text-align: right; margin: 0; }
		.facts div { color: var(--muted); font-size: 14px; }
		.facts strong { color: var(--ink); font-weight: 600; }
		.parties { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin: 32px 0 24px; padding: 20px 0; border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); }
		.label { text-transform: uppercase; letter-spacing: .06em; font-size: 11px; color: var(--muted); margin: 0 0 6px; font-weight: 600; }
		.message { background: var(--ground); border-radius: 8px; padding: 14px 16px; margin: 0 0 24px; white-space: pre-line; }
		table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
		th, td { padding: 10px 8px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
		thead th { font-size: 12px; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: .05em; }
		.num { text-align: right; white-space: nowrap; }
		.item-meta { color: var(--muted); font-size: 13px; }
		.item-meta p, .item-meta ul { margin: 2px 0 0; padding: 0; list-style: none; }
		tfoot th { text-align: right; font-weight: 500; color: var(--muted); border-bottom: none; padding: 6px 8px; }
		tfoot td { border-bottom: none; padding: 6px 8px; }
		tfoot tr:last-child th, tfoot tr:last-child td { color: var(--ink); font-weight: 700; font-size: 17px; border-top: 2px solid var(--ink); padding-top: 12px; }
		.banner { border-radius: 8px; padding: 14px 16px; margin: 0 0 24px; border: 1px solid var(--line); }
		.banner--good { background: #edf7ee; border-color: #b8dfbe; }
		.banner--stop { background: #fcf0f0; border-color: #f0c4c4; }
		.banner--note { background: #fff8e5; border-color: #f0dca6; }
		.actions { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-top: 28px; }
		.button { display: inline-block; border: 0; border-radius: 6px; padding: 12px 22px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
		.button--primary { background: var(--accent); color: #fff; }
		.button--quiet { background: transparent; color: var(--ink); border: 1px solid var(--line); }
		.button:focus-visible, summary:focus-visible, textarea:focus-visible { outline: 3px solid var(--accent); outline-offset: 2px; }
		details { margin-top: 20px; }
		summary { cursor: pointer; color: var(--muted); }
		textarea { width: 100%; min-height: 90px; margin: 10px 0; padding: 10px; border: 1px solid #c3c4c7; border-radius: 6px; font: inherit; }
		.foot { margin-top: 36px; color: var(--muted); font-size: 13px; }
		@media (max-width: 640px) {
			.sheet { margin: 0; border-radius: 0; padding: 24px 16px; }
			h1, .facts { text-align: left; }
			.parties { grid-template-columns: 1fr; }
			table { font-size: 13px; }
			th, td { padding: 8px 4px; }
			thead th { font-size: 11px; letter-spacing: .02em; }
			tfoot tr:last-child th, tfoot tr:last-child td { font-size: 15px; }
		}
		@media print {
			body { background: #fff; }
			.sheet { box-shadow: none; margin: 0; padding: 0; max-width: none; }
			.no-print { display: none !important; }
		}
	</style>
</head>
<body>
<main class="sheet">
	<?php if ( ! $order ) : ?>
		<h1 style="text-align: left;"><?php esc_html_e( 'Quote not found', 'tier-pricing-table' ); ?></h1>
		<p><?php esc_html_e( 'This quote link is not valid. Please use the link in your quote e-mail, or sign in to your account to see your quotes.', 'tier-pricing-table' ); ?></p>
		<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( $store['name'] ); ?></a></p>
	<?php else : ?>
		<div class="top">
			<div>
				<?php if ( '' !== $store['logo'] ) : ?>
					<img class="store-logo" src="<?php echo esc_url( $store['logo'] ); ?>" alt="<?php echo esc_attr( $store['name'] ); ?>">
				<?php endif; ?>
				<p class="store-name"><?php echo esc_html( $store['name'] ); ?></p>
				<?php if ( '' !== $store['address'] ) : ?>
					<div class="small"><?php echo wp_kses( $store['address'], array( 'br' => array() ) ); ?></div>
				<?php endif; ?>
				<?php if ( '' !== $store['email'] ) : ?>
					<div class="small"><?php echo esc_html( $store['email'] ); ?></div>
				<?php endif; ?>
			</div>
			<div>
				<h1><?php echo esc_html( $tptTitle ); ?></h1>
				<div class="facts">
					<?php if ( $sentAt ) : ?>
						<div><?php esc_html_e( 'Date', 'tier-pricing-table' ); ?>: <strong><?php echo esc_html( wp_date( (string) get_option( 'date_format' ), $sentAt ) ); ?></strong></div>
					<?php endif; ?>
					<div>
						<?php esc_html_e( 'Valid until', 'tier-pricing-table' ); ?>:
						<strong><?php echo '' !== $validUntil ? esc_html( QuoteOrder::formatDate( $validUntil ) ) : esc_html__( 'no end date', 'tier-pricing-table' ); ?></strong>
					</div>
				</div>
			</div>
		</div>

		<div class="parties">
			<div>
				<p class="label"><?php esc_html_e( 'Prepared for', 'tier-pricing-table' ); ?></p>
				<div><?php echo wp_kses( (string) ( $order->get_formatted_billing_address() ?: $order->get_formatted_billing_full_name() ), array( 'br' => array() ) ); ?></div>
				<div class="small"><?php echo esc_html( $order->get_billing_email() ); ?></div>
			</div>
			<?php if ( $order->has_shipping_address() ) : ?>
				<div>
					<p class="label"><?php esc_html_e( 'Ship to', 'tier-pricing-table' ); ?></p>
					<div><?php echo wp_kses( (string) $order->get_formatted_shipping_address(), array( 'br' => array() ) ); ?></div>
				</div>
			<?php endif; ?>
		</div>

		<?php if ( 'draft' === $state ) : ?>
			<div class="banner banner--note no-print"><?php esc_html_e( 'Preview: this quote has not been sent yet. Only you can see this page.', 'tier-pricing-table' ); ?></div>
		<?php elseif ( $storeView ) : ?>
			<div class="banner banner--note no-print"><?php esc_html_e( 'You are viewing the quote as the store. The customer also sees buttons to accept and pay or decline it.', 'tier-pricing-table' ); ?></div>
		<?php elseif ( 'accepted' === $state ) : ?>
			<div class="banner banner--note no-print"><?php esc_html_e( 'You accepted this quote. The order is waiting for payment.', 'tier-pricing-table' ); ?></div>
		<?php elseif ( 'ordered' === $state ) : ?>
			<div class="banner banner--good">
				<?php
					/* translators: %s: order number */
					echo esc_html( sprintf( __( 'Thank you! This quote is now order #%s.', 'tier-pricing-table' ), $order->get_order_number() ) );
				?>
			</div>
		<?php elseif ( 'declined' === $state ) : ?>
			<div class="banner banner--stop">
				<?php esc_html_e( 'You declined this quote. Thank you for letting us know.', 'tier-pricing-table' ); ?>
				<?php if ( '' !== $reason ) : ?>
					<div class="small" style="margin-top: 6px; white-space: pre-line;"><?php echo esc_html( $reason ); ?></div>
				<?php endif; ?>
			</div>
		<?php elseif ( 'expired' === $state ) : ?>
			<div class="banner banner--stop">
				<?php
					/* translators: %s: date */
					echo esc_html( sprintf( __( 'This quote expired on %s. Please contact us if you would like a new one.', 'tier-pricing-table' ), QuoteOrder::formatDate( $validUntil ) ) );
				?>
			</div>
		<?php elseif ( 'withdrawn' === $state ) : ?>
			<div class="banner banner--stop"><?php esc_html_e( 'This quote is no longer available. Please contact us if you have any questions.', 'tier-pricing-table' ); ?></div>
		<?php endif; ?>

		<?php if ( '' !== $message ) : ?>
			<div class="message"><?php echo esc_html( $message ); ?></div>
		<?php endif; ?>

		<table>
			<thead>
			<tr>
				<th><?php esc_html_e( 'Product', 'tier-pricing-table' ); ?></th>
				<th class="num"><?php esc_html_e( 'Quantity', 'tier-pricing-table' ); ?></th>
				<th class="num"><?php esc_html_e( 'Unit price', 'tier-pricing-table' ); ?></th>
				<th class="num"><?php esc_html_e( 'Total', 'tier-pricing-table' ); ?></th>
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
					<td>
						<?php echo esc_html( $tptItem->get_name() ); ?>
						<?php if ( $tptProduct && $tptProduct->get_sku() ) : ?>
							<div class="item-meta"><?php esc_html_e( 'SKU:', 'tier-pricing-table' ); ?> <?php echo esc_html( $tptProduct->get_sku() ); ?></div>
						<?php endif; ?>
						<div class="item-meta"><?php echo wp_kses_post( (string) wc_display_item_meta( $tptItem, array( 'echo' => false ) ) ); ?></div>
					</td>
					<td class="num"><?php echo esc_html( wc_stock_amount( $tptItem->get_quantity() ) ); ?></td>
					<td class="num"><?php echo wp_kses_post( wc_price( $order->get_item_subtotal( $tptItem, 'incl' === $tptTaxDisplay, true ), array( 'currency' => $order->get_currency() ) ) ); ?></td>
					<td class="num"><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $tptItem ) ); ?></td>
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
					<th colspan="3" class="num"><?php echo wp_kses_post( rtrim( (string) $tptTotal['label'], ':' ) ); ?></th>
					<td class="num"><?php echo wp_kses_post( (string) $tptTotal['value'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tfoot>
		</table>

		<?php if ( '' !== QuoteOrder::getPoNumber( $order ) ) : ?>
			<p class="small" style="margin-top: 16px;"><?php esc_html_e( 'Purchase order number:', 'tier-pricing-table' ); ?> <?php echo esc_html( QuoteOrder::getPoNumber( $order ) ); ?></p>
		<?php endif; ?>

		<div class="actions no-print">
			<?php if ( 'open' === $state && ! $storeView ) : ?>
				<a class="button button--primary" href="<?php echo esc_url( $payUrl ); ?>"><?php esc_html_e( 'Accept and pay', 'tier-pricing-table' ); ?></a>
			<?php elseif ( 'accepted' === $state && ! $storeView ) : ?>
				<a class="button button--primary" href="<?php echo esc_url( $payUrl ); ?>"><?php esc_html_e( 'Pay for this order', 'tier-pricing-table' ); ?></a>
			<?php endif; ?>
			<button type="button" class="button button--quiet" onclick="window.print()"><?php esc_html_e( 'Print or save as PDF', 'tier-pricing-table' ); ?></button>
		</div>

		<?php if ( in_array( $state, array( 'open', 'accepted' ), true ) && ! $storeView ) : ?>
			<details class="no-print">
				<summary><?php esc_html_e( 'Decline this quote', 'tier-pricing-table' ); ?></summary>
				<form method="post" action="<?php echo esc_url( $formUrl ); ?>">
					<input type="hidden" name="tpt_quote_action" value="decline">
					<label for="tpt_quote_reason"><?php esc_html_e( 'Would you tell us why? (optional)', 'tier-pricing-table' ); ?></label>
					<textarea id="tpt_quote_reason" name="tpt_quote_reason" maxlength="1000"></textarea>
					<button type="submit" class="button button--quiet"><?php esc_html_e( 'Decline quote', 'tier-pricing-table' ); ?></button>
				</form>
			</details>
		<?php endif; ?>

		<p class="foot">
			<?php
			if ( '' !== $store['email'] ) {
				/* translators: %s: the store's e-mail address */
				echo esc_html( sprintf( __( 'Questions about this quote? Reply to the quote e-mail or write to %s.', 'tier-pricing-table' ), $store['email'] ) );
			}
			?>
		</p>
	<?php endif; ?>
</main>
</body>
</html>
