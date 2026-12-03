<?php namespace TierPricingTable\Addons\PluginsRecommendations;

use TierPricingTable\Admin\PluginInstaller\PluginInstaller;
use TierPricingTable\Admin\Tips\Tip;
use TierPricingTable\Settings\Sections\Multicurrency\MulticurrencySection;
use TierPricingTable\TierPricingTablePlugin;

/**
 * A "Multicurrency" link under the product's regular price, the way WooCommerce puts "Schedule" under the sale price.
 * It opens a short window that suggests Multicurrency for WooCommerce, installed and activated with one click. The
 * hint is shown once: after the window opened, the link does not come back (the store's seen tips).
 *
 * Only for users who can install or activate it, while it is not active and no other currency plugin is.
 */
class MulticurrencyHint extends Tip {

	const SLUG = 'multicurrency-hint';

	public function __construct() {
		parent::__construct();

		// after WooCommerce's price fields; the script moves the link under the regular price
		add_action( 'woocommerce_product_options_pricing', array( $this, 'render' ), 20 );

		add_filter( 'tiered_pricing_table/admin/tips/get_tip_by_slug', function ( $tip, $slug ) {
			return self::SLUG === $slug ? $this : $tip;
		}, 10, 2 );
	}

	public function getSlug(): string {
		return self::SLUG;
	}

	/**
	 * The plugin as the installer describes it, or null when the hint is not for this user and store.
	 */
	protected function getPlugin(): ?array {
		if ( $this->isSeen() || ! current_user_can( 'activate_plugins' ) ) {
			return null;
		}

		$section = new MulticurrencySection();

		// a store that converts prices already, with U2Code's plugin or another one, needs no suggestion
		if ( $section->isOwnPluginActive() || $section->getDetectedCompetitors() ) {
			return null;
		}

		$plugin = PluginInstaller::describe( $section->getPromotedPlugin() );

		// one click or nothing: a user who can only be sent to WordPress.org gets no hint
		if ( ! in_array( $plugin['action'], array( 'install', 'activate' ), true ) ) {
			return null;
		}

		return $plugin;
	}

	public function render() {
		$plugin = (bool) apply_filters( 'tiered_pricing_table/admin/multicurrency_hint/show', true ) ? $this->getPlugin() : null;

		if ( ! $plugin ) {
			return;
		}

		$section     = new MulticurrencySection();
		$fileManager = $this->getContainer()->getFileManager();

		PluginInstaller::enqueue();

		wp_enqueue_script( 'tiered-pricing-table-multicurrency-hint', $fileManager->locateJSAsset( 'admin/multicurrency-hint' ),
			array( PluginInstaller::SCRIPT_HANDLE ), TierPricingTablePlugin::VERSION, true );

		$fileManager->includeTemplate( 'admin/tips/multicurrency-hint.php', array(
			'plugin'      => $plugin,
			'features'    => array_values( array_filter( $section->getOwnPluginPills(), function ( $pill ) {
				// the free plugin's features: prices per currency come with its premium version
				return __( 'Per-currency price rules', 'tier-pricing-table' ) !== $pill;
			} ) ),
			'text'        => PluginInstaller::getText( $plugin['slug'] ),
			'learnMore'   => $section->getOwnPluginSiteURL() . '?utm_source=tiered-pricing-table&utm_medium=plugin&utm_campaign=multicurrency-hint',
			'settingsUrl' => $section->getOwnPluginSettingsURL(),
			'seenUrl'     => $this->getMarkAsSeenURL(),
		) );
	}
}
