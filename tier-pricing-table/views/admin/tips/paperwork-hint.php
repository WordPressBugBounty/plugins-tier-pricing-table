<?php
	/**
	 * The order screen's Paperwork hint: a line in the General column and the window it opens.
	 *
	 * @var array $plugin From PluginInstaller::describe(): install or activate.
	 * @var string $text
	 * @var string[] $features
	 * @var string $learnMore
	 * @var string $settingsUrl
	 * @var string $seenUrl Marks the hint as seen when the window opens or the line is closed.
	 */

	use TierPricingTable\Admin\PluginInstaller\PluginInstaller;

if ( ! defined( 'WPINC' ) ) {
	die;
}

?>
<p class="form-field form-field-wide tpt-pw-hint-line">
	<span class="tpt-pw-hint-line__text">
		<?php esc_html_e( 'PDF invoices and packing slips for this order:', 'tier-pricing-table' ); ?>
		<a href="#tpt-pw-hint" role="button" aria-haspopup="dialog">Paperwork</a>
		<span class="tpt-pw-hint-line__free">(<?php esc_html_e( 'free', 'tier-pricing-table' ); ?>)</span>
	</span>
	<button type="button" class="tpt-pw-hint-line__close" aria-label="<?php esc_attr_e( 'Hide this suggestion', 'tier-pricing-table' ); ?>">
		<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
	</button>
</p>

<dialog class="tpt-pw-hint" id="tpt-pw-hint" aria-labelledby="tpt-pw-hint-title"
		data-seen-url="<?php echo esc_url( $seenUrl ); ?>"
		data-slug="<?php echo esc_attr( $plugin['slug'] ); ?>">
	<div class="tpt-pw-hint__header">
		<img class="tpt-pw-hint__icon" src="<?php echo esc_url( $plugin['icon'] ); ?>" alt="" width="40" height="40">
		<h2 class="tpt-pw-hint__title" id="tpt-pw-hint-title">Paperwork</h2>
		<span class="tpt-pw-hint__badge"><?php esc_html_e( 'Free', 'tier-pricing-table' ); ?></span>
		<button type="button" class="tpt-pw-hint__close" data-close aria-label="<?php esc_attr_e( 'Close', 'tier-pricing-table' ); ?>">
			<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
		</button>
	</div>

	<div class="tpt-pw-hint__body">
		<p><?php echo esc_html( $text ); ?></p>

		<ul class="tpt-pw-hint__features">
			<?php foreach ( $features as $feature ) : ?>
				<li>
					<span class="dashicons dashicons-yes" aria-hidden="true"></span>
					<?php echo esc_html( $feature ); ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<p class="tpt-pw-hint__next" role="status" hidden>
			<?php esc_html_e( 'Paperwork is active. Reload this order to see its documents, or set them up first.', 'tier-pricing-table' ); ?>
			<a href="<?php echo esc_url( $settingsUrl ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open its settings', 'tier-pricing-table' ); ?></a>
		</p>
	</div>

	<div class="tpt-pw-hint__footer">
		<?php PluginInstaller::renderButton( $plugin, array( 'class' => 'button button-primary' ) ); ?>
		<a class="tpt-pw-hint__more" href="<?php echo esc_url( $learnMore ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more', 'tier-pricing-table' ); ?></a>
		<button type="button" class="button-link tpt-pw-hint__dismiss" data-close><?php esc_html_e( 'Not now', 'tier-pricing-table' ); ?></button>
	</div>
</dialog>

<style>
	.tpt-pw-hint-line { display: flex; gap: 6px; align-items: center; color: #646970; }
	.tpt-pw-hint-line__text { flex: 1; }
	.tpt-pw-hint-line__close { padding: 0; border: 0; background: none; color: #a7aaad; cursor: pointer; line-height: 1; }
	.tpt-pw-hint-line__close:hover, .tpt-pw-hint-line__close:focus { color: #1d2327; }
	.tpt-pw-hint {
		box-sizing: border-box;
		width: min(480px, calc(100vw - 32px));
		padding: 0;
		border: 0;
		border-radius: 8px;
		box-shadow: 0 8px 32px rgba(0, 0, 0, .2);
		color: #1e1e1e;
	}
	.tpt-pw-hint::backdrop { background: rgba(0, 0, 0, .35); }
	.tpt-pw-hint__header { display: flex; gap: 12px; align-items: center; padding: 20px 20px 0; }
	.tpt-pw-hint__icon { flex: 0 0 40px; border-radius: 8px; }
	.tpt-pw-hint .tpt-pw-hint__title { margin: 0; padding: 0; font-size: 16px; font-weight: 600; line-height: 1.4; }
	.tpt-pw-hint__badge { padding: 1px 8px; border-radius: 999px; background: #edfaef; color: #00701a; font-size: 11px; font-weight: 600; line-height: 1.8; }
	.tpt-pw-hint__close { margin-left: auto; padding: 4px; border: 0; background: none; color: #1e1e1e; cursor: pointer; }
	.tpt-pw-hint__close:hover { color: #2271b1; }
	.tpt-pw-hint__body { padding: 12px 20px 4px; font-size: 13px; line-height: 1.6; }
	.tpt-pw-hint__body p { margin: 0 0 12px; }
	.tpt-pw-hint__features { margin: 0 0 12px; padding: 0; list-style: none; }
	.tpt-pw-hint__features li { display: flex; gap: 6px; align-items: center; margin: 0 0 4px; }
	.tpt-pw-hint__features .dashicons { color: #00a32a; }
	.tpt-pw-hint__next { padding: 8px 12px; border-left: 4px solid #00a32a; background: #edfaef; }
	.tpt-pw-hint__next[hidden] { display: none; }
	.tpt-pw-hint__footer { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; padding: 12px 20px 20px; }
	.tpt-pw-hint__footer .tpt-install__state { font-weight: 600; color: #00701a; }
	.tpt-pw-hint__footer .tpt-install__error { flex-basis: 100%; color: #b32d2e; }
	.tpt-pw-hint__dismiss { margin-left: auto !important; }
</style>
