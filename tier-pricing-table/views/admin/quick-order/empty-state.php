<?php
	/**
	 * The Quick Order tab's empty screen (the saved form is off): the holder the customizer bundle draws the panel
	 * into (QuickOrderEmptyState.js). While the holder shows, everything after it on the tab is hidden: the title, the
	 * switch, the settings and the Save button. Choosing a way to start hides the holder and they come back.
	 */

if ( ! defined( 'WPINC' ) ) {
	die;
}
?>
<div class="tpt-qo-empty-holder" data-tpt-qo-empty>
	<div data-tpt-qo-empty-root>
		<p class="tpt-qo-empty-holder__loading"><?php esc_html_e( 'Loading the quick order form…', 'tier-pricing-table' ); ?></p>
	</div>
</div>
<style>
	.tpt-qo-empty-holder:not([hidden]) ~ * { display: none !important; }
	.tpt-qo-empty-holder__loading { margin: 28px 0; color: #50575e; }
</style>
