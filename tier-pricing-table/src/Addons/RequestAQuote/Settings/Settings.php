<?php namespace TierPricingTable\Addons\RequestAQuote\Settings;

use TierPricingTable\Settings\Settings as MainSettings;

class Settings {

	public function __construct() {

		add_filter( 'tiered_pricing_table/settings/sections', function ( $sections ) {

			$_sections = array();

			foreach ( $sections as $section ) {
				$_sections[] = $section;

				if ( $section->getSlug() === 'general' ) {
					$_sections[] = new RequestAQuoteSettingsSection();
				}
			}

			return $_sections;
		}, 15 );

		add_action( 'woocommerce_admin_field_tiered-pricing_request-a-quote-ui', function () {
			?>
			<style>
				p.submit {
					display: none !important;
				}
			</style>
			<tr valign="top">
				<td colspan="2" class="forminp">
					<div id="tiered-pricing__feature__request-a-quote"></div>
				</td>
			</tr>
			<?php
		} );

		add_action( 'admin_enqueue_scripts', function () {

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which settings screen is open, read-only
			$settingsTab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which settings screen is open, read-only
			$section     = isset( $_GET['section'] ) ? sanitize_text_field( wp_unslash( $_GET['section'] ) ) : '';

			if ( MainSettings::SETTINGS_PAGE !== $settingsTab ) {
				return;
			}

			if ( 'request-a-quote' !== $section ) {
				return;
			}

			$assetFile = include( plugin_dir_path( __FILE__ ) . '../build/index.asset.php' );

			wp_enqueue_script( 'tiered-pricing/feature/request-a-quote',
					plugins_url( 'build/index.js', dirname( __FILE__ . '../' ) ), $assetFile['dependencies'],
					$assetFile['version'], true );

			$isPremium  = tpt_fs()->can_use_premium_code__premium_only() ? 'true' : 'false';
			$upgradeUrl = tpt_fs()->get_upgrade_url();
			$script     = 'window.tptRequestAQuote = ' . wp_json_encode( array(
					'isPremium'  => 'true' === $isPremium,
					'upgradeUrl' => esc_url_raw( $upgradeUrl ),
					// the largest file this server accepts, for the File Upload fields
					'maxUpload'  => size_format( wp_max_upload_size() ),
					// the empty screen's example shows its prices in the store's currency format
					'currency'   => $this->getCurrencyFormat(),
					// the payment methods a quote may be limited to
					'paymentGateways' => $this->getPaymentGateways(),
			) ) . ';';
			wp_add_inline_script( 'tiered-pricing/feature/request-a-quote', $script, 'before' );

			wp_set_script_translations( 'tiered-pricing/feature/request-a-quote', 'tier-pricing-table',
					dirname( __FILE__, 5 ) . '/languages' );

			wp_enqueue_style( 'wp-components' );
		} );
	}

	/**
	 * The enabled payment methods, by id and title.
	 *
	 * @return array<int, array{id: string, title: string}>
	 */
	protected function getPaymentGateways(): array {
		$gateways = array();

		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return $gateways;
		}

		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( 'yes' === $gateway->enabled ) {
				$gateways[] = array(
					'id'    => (string) $id,
					'title' => wp_strip_all_tags( (string) ( $gateway->get_method_title() ?: $gateway->get_title() ) ),
				);
			}
		}

		return $gateways;
	}

	/**
	 * How the store writes prices, for the empty screen's example.
	 *
	 * @return array<string, mixed>
	 */
	protected function getCurrencyFormat(): array {
		return array(
			'symbol'            => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ),
			'position'          => (string) get_option( 'woocommerce_currency_pos', 'left' ),
			'decimals'          => wc_get_price_decimals(),
			'decimalSeparator'  => wc_get_price_decimal_separator(),
			'thousandSeparator' => wc_get_price_thousand_separator(),
		);
	}
}
