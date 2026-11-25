<?php namespace TierPricingTable\Integrations\Plugins;

use TierPricingTable\Admin\PluginInstaller\PluginInstaller;

/**
 * U2Code Product Addons — product options / extra fields with per-option pricing.
 *
 * The price handling lives on the Simple Product Addons side (its own Tiered Pricing Table
 * integration folds addon prices into the tier price via `tiered_pricing_table/cart/product_cart_price`
 * and bases percentage options on the tier price actually charged). This class registers the pairing
 * on the Tiered Pricing side: the integrations screen entry, and a bridge so that switching the
 * integration off here also stops the addons-side integration — one toggle governs the pairing.
 */
class U2CodeProductAddons extends PluginIntegrationAbstract {

	public function getPluginFolders(): array {
		return array( 'u2code-product-addons-for-woocommerce', 'u2code-product-addons-for-woocommerce-premium', 'bespoke-product-options', 'simple-product-addons', 'simple-product-addons-for-woocommerce' );
	}

	protected function isPluginLoaded(): bool {
		return defined( 'U2CODE_PA_LOADED' ) || class_exists( '\\U2Code\\ProductAddons\\Plugin' ) || class_exists( '\\BespokeProductOptions\\Plugin' ) || class_exists( '\\SimpleProductAddons\\Plugin' );
	}

	public function __construct() {
		parent::__construct();

		// One toggle governs the whole pairing: when the integration is switched off on the
		// Tiered Pricing side, unregister the addons-side integration as well. The plugin ships
		// in three distributions with their own namespaces and hook prefixes (SimpleProductAddons,
		// the free build; U2Code\ProductAddons, premium; BespokeProductOptions, the WooCommerce.com
		// build); instanceof against a class from an inactive plugin is safe, it simply never matches.
		if ( ! $this->isEnabled() ) {
			$this->whenPluginAvailable( function () {
				$withoutTieredPricing = function ( $integrations ) {
					return array_filter( (array) $integrations, function ( $integration ) {
						return ! ( $integration instanceof \SimpleProductAddons\Integrations\Plugins\TieredPricingTable )
							&& ! ( $integration instanceof \U2Code\ProductAddons\Integrations\Plugins\TieredPricingTable )
							&& ! ( $integration instanceof \BespokeProductOptions\Integrations\Plugins\TieredPricingTable );
					} );
				};

				add_filter( 'simple_product_addons/integrations', $withoutTieredPricing );
				add_filter( 'bespoke_product_options/integrations', $withoutTieredPricing );
			} );
		}
	}

	public function getTitle(): string {
		return 'U2Code Product Addons';
	}

	public function getDescription(): string {
		return PluginInstaller::getText( $this->getPromotedPluginSlug() );
	}

	public function getSlug(): string {
		return 'u2code-product-addons';
	}

	public function isOfficial(): bool {
		return true;
	}

	public function getAuthorURL(): string {
		return 'https://product-addons.com/?utm_source=tiered-pricing-table&utm_medium=plugin&utm_campaign=integrations-page';
	}

	public function getIconURL(): string {
		return $this->getContainer()->getFileManager()->locateAsset( 'admin/integrations/u2code-product-addons-icon.svg' );
	}

	public function getPromotedPluginSlug(): string {
		return 'u2code-product-addons-for-woocommerce';
	}

	public function run() {
		/**
		 * The pairing is registered. Price handling lives on the Simple Product Addons side —
		 * future Tiered Pricing–side glue for this integration belongs here.
		 *
		 * @param U2CodeProductAddons $this
		 */
		do_action( 'tiered_pricing_table/integration/simple_product_addons/run', $this );
	}

	public function getIntegrationCategory(): string {
		return 'product_addons';
	}


}
