<?php namespace TierPricingTable\Services;

/*
 * The plugin's table on WooCommerce → Status, also in the report "Get system report" copies.
 *
 * @package TierPricingTable/Services
 */

use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\Services\SystemStatus\StatusReport;

class SystemStatusReportService {

	use ServiceContainerTrait;

	public function __construct() {
		add_action( 'woocommerce_system_status_report', array( $this, 'addReport' ) );
	}

	public function addReport() {
		$this->renderSection( 'Tiered Pricing Table', ( new StatusReport() )->getRows() );
	}

	/**
	 * One table in WooCommerce's layout: label, help, value. The report copy reads the label's export label and the
	 * third cell, and turns the marks into ✔ and ❌.
	 */
	protected function renderSection( string $title, array $rows ) {
		?>
		<table class="wc_status_table widefat tpt-status-report" cellspacing="0">
			<thead>
			<tr>
				<th colspan="3" data-export-label="<?php echo esc_attr( $title ); ?>">
					<h2><?php echo esc_html( $title ); ?></h2>
				</th>
			</tr>
			</thead>
			<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<tr>
					<td data-export-label="<?php echo esc_attr( $row['label'] ); ?>"><?php echo esc_html( $row['label'] ); ?>:</td>
					<td class="help"><?php echo wc_help_tip( $row['help'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_help_tip escapes ?></td>
					<td>
						<?php if ( 'ok' === $row['state'] ) : ?>
							<mark class="yes"><span class="dashicons dashicons-yes"></span> <?php echo esc_html( $row['value'] ); ?></mark>
						<?php elseif ( 'warning' === $row['state'] ) : ?>
							<mark class="error"><span class="dashicons dashicons-warning"></span> <?php echo esc_html( $row['value'] ); ?></mark>
						<?php else : ?>
							<?php echo esc_html( $row['value'] ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
