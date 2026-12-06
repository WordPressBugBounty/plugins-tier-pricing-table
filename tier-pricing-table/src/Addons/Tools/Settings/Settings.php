<?php namespace TierPricingTable\Addons\Tools\Settings;

use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalTieredPricingCPT;
use TierPricingTable\Addons\Tools\API\ToolsEndpoints;
use TierPricingTable\Addons\Tools\PricingTest\PricingTester;
use TierPricingTable\Settings\Settings as MainSettings;

class Settings {

	public function __construct() {

		// the utilities panel at the top of the Advanced tab, above the modules; its "Cache" tab holds the cache
		// switch and the purge button (the cache itself keeps working with this add-on off)
		add_filter( 'tiered_pricing_table/settings/tools_settings', function ( $settings ) {
			return array_merge( array(
				array(
					// #roles: the "Manage roles" links land here, above the Utilities heading; the app also reads the hash as its tab
					'type' => 'tiered-pricing_tools-anchor',
				),
				array(
					'title' => __( 'Utilities', 'tier-pricing-table' ),
					'desc'  => __( 'Manage roles, test what a customer pays, clean up tiered pricing data, and control the cache.', 'tier-pricing-table' ),
					'id'    => MainSettings::SETTINGS_PREFIX . 'tools_utilities',
					'type'  => 'title',
				),
				array(
					'type' => 'tiered-pricing_tools-ui',
				),
				array(
					'type' => 'sectionend',
					'id'   => MainSettings::SETTINGS_PREFIX . 'tools_utilities',
				),
			), $settings );
		} );

		add_action( 'woocommerce_admin_field_tiered-pricing_tools-anchor', function () {
			// printed between two settings tables, so it is not a table row; the scroll margin keeps the heading below the sticky bars
			?>
			<div id="roles" style="scroll-margin-top: 90px;"></div>
			<?php
		} );

		add_action( 'woocommerce_admin_field_tiered-pricing_tools-ui', function () {
			?>
			<tr valign="top">
				<td colspan="2" class="forminp" style="padding: 0;">
					<div id="tiered-pricing__feature__tools"></div>
				</td>
			</tr>
			<?php
		} );

		add_action( 'admin_enqueue_scripts', function () {

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which settings screen is open and the Pricing test link parameters, read-only
			$settingsTab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which settings screen is open and the Pricing test link parameters, read-only
			$section     = isset( $_GET['section'] ) ? sanitize_text_field( wp_unslash( $_GET['section'] ) ) : '';

			if ( MainSettings::SETTINGS_PAGE !== $settingsTab ) {
				return;
			}

			if ( ! in_array( $section, array( 'advanced', 'tools' ), true ) ) { // 'tools' is the pre-7.2.1 link
				return;
			}

			$assetFile = include( plugin_dir_path( __FILE__ ) . '../build/index.asset.php' );

			wp_enqueue_script( 'tiered-pricing/feature/tools',
					plugins_url( 'build/index.js', dirname( __FILE__ . '../' ) ), $assetFile['dependencies'],
					$assetFile['version'], true );

			wp_set_script_translations( 'tiered-pricing/feature/tools', 'tier-pricing-table',
					dirname( __FILE__, 5 ) . '/languages' );

			// a rule to highlight in the Pricing test, from the links on the rules screens
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which settings screen is open and the Pricing test link parameters, read-only
			$testRule = isset( $_GET[ PricingTester::RULE_PARAM ] ) ? absint( $_GET[ PricingTester::RULE_PARAM ] ) : 0;
			$testRule = $testRule && GlobalTieredPricingCPT::SLUG === get_post_type( $testRule ) ? $testRule : 0;

			wp_localize_script( 'tiered-pricing/feature/tools', 'tptToolsConfig', array(
				'ajaxUrl'              => admin_url( 'admin-ajax.php' ),
				'searchProductsNonce'  => wp_create_nonce( 'search-products' ),
				'searchCustomersNonce' => wp_create_nonce( 'search-customers' ),
				'cache'                => ToolsEndpoints::getCacheState(),
				'pricingTest'          => array(
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which settings screen is open and the Pricing test link parameters, read-only
					'mode'         => isset( $_GET[ PricingTester::MODE_PARAM ] ) && 'cart' === sanitize_key( $_GET[ PricingTester::MODE_PARAM ] ) ? 'cart' : 'product',
					'rulesEnabled' => PricingTester::rulesEnabled(),
					'rulesUrl'     => admin_url( 'edit.php?post_type=' . GlobalTieredPricingCPT::SLUG ),
					'newRuleUrl'   => admin_url( 'post-new.php?post_type=' . GlobalTieredPricingCPT::SLUG ),
					'rule'         => $testRule ? array(
						'id'    => $testRule,
						'title' => PricingTester::ruleTitle( $testRule ),
						'url'   => get_edit_post_link( $testRule, 'raw' ),
					) : null,
				),
			) );

			wp_enqueue_style( 'wp-components' );
		} );
	}
}
