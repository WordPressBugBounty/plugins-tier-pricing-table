<?php
/**
 * My Account → Quotes.
 *
 * This template can be overridden by copying it to yourtheme/tiered-pricing-table/frontend/quotes/my-account-quotes.php.
 *
 * @var array[] $rows
 * @var int $page
 * @var int $pages
 * @var callable $pageUrl
 */

use TierPricingTable\Addons\RequestAQuote\Quotes\QuoteOrder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php if ( ! $rows ) : ?>
	<p><?php esc_html_e( 'You have not requested any quotes yet.', 'tier-pricing-table' ); ?></p>
<?php else : ?>
	<table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive my_account_orders account-orders-table tpt-account-quotes">
		<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Quote', 'tier-pricing-table' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Date', 'tier-pricing-table' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Products', 'tier-pricing-table' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Status', 'tier-pricing-table' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Total', 'tier-pricing-table' ); ?></th>
			<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'tier-pricing-table' ); ?></span></th>
		</tr>
		</thead>
		<tbody>
		<?php foreach ( $rows as $row ) : ?>
			<tr class="tpt-account-quote tpt-account-quote--<?php echo esc_attr( $row['state'] ); ?>">
				<th scope="row" data-title="<?php esc_attr_e( 'Quote', 'tier-pricing-table' ); ?>">
					<?php if ( '' !== $row['viewUrl'] ) : ?>
						<a href="<?php echo esc_url( $row['viewUrl'] ); ?>">#<?php echo esc_html( $row['number'] ); ?></a>
					<?php else : ?>
						#<?php echo esc_html( $row['number'] ); ?>
					<?php endif; ?>
				</th>
				<td data-title="<?php esc_attr_e( 'Date', 'tier-pricing-table' ); ?>"><?php echo esc_html( $row['date'] ); ?></td>
				<td data-title="<?php esc_attr_e( 'Products', 'tier-pricing-table' ); ?>"><?php echo esc_html( $row['products'] ); ?></td>
				<td data-title="<?php esc_attr_e( 'Status', 'tier-pricing-table' ); ?>">
					<?php echo esc_html( $row['status'] ); ?>
					<?php if ( '' !== $row['validUntil'] ) : ?>
						<br><small>
							<?php
								/* translators: %s: date */
								echo esc_html( sprintf( __( 'until %s', 'tier-pricing-table' ), QuoteOrder::formatDate( $row['validUntil'] ) ) );
							?>
						</small>
					<?php endif; ?>
				</td>
				<td data-title="<?php esc_attr_e( 'Total', 'tier-pricing-table' ); ?>"><?php echo '' !== $row['total'] ? wp_kses_post( $row['total'] ) : '&ndash;'; ?></td>
				<td data-title="<?php esc_attr_e( 'Actions', 'tier-pricing-table' ); ?>">
					<?php if ( '' !== $row['payUrl'] ) : ?>
						<a class="woocommerce-button button pay" href="<?php echo esc_url( $row['payUrl'] ); ?>"><?php echo esc_html( $row['payLabel'] ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $row['viewUrl'] ) : ?>
						<a class="woocommerce-button button view" href="<?php echo esc_url( $row['viewUrl'] ); ?>"><?php esc_html_e( 'View', 'tier-pricing-table' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $row['orderUrl'] ) : ?>
						<a class="woocommerce-button button" href="<?php echo esc_url( $row['orderUrl'] ); ?>"><?php esc_html_e( 'View order', 'tier-pricing-table' ); ?></a>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( $pages > 1 ) : ?>
		<div class="woocommerce-pagination woocommerce-pagination--without-numbers woocommerce-Pagination">
			<?php if ( $page > 1 ) : ?>
				<a class="woocommerce-button woocommerce-button--previous woocommerce-Button woocommerce-Button--previous button" href="<?php echo esc_url( $pageUrl( $page - 1 ) ); ?>"><?php esc_html_e( 'Previous', 'tier-pricing-table' ); ?></a>
			<?php endif; ?>
			<?php if ( $page < $pages ) : ?>
				<a class="woocommerce-button woocommerce-button--next woocommerce-Button woocommerce-Button--next button" href="<?php echo esc_url( $pageUrl( $page + 1 ) ); ?>"><?php esc_html_e( 'Next', 'tier-pricing-table' ); ?></a>
			<?php endif; ?>
		</div>
	<?php endif; ?>
<?php endif; ?>
