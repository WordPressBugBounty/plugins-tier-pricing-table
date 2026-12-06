<?php

namespace TierPricingTable\Addons;

use TierPricingTable\Addons\AdvancedQuantityOptions\AdvancedQuantityOptionsAddon;
use TierPricingTable\Addons\CartUpsells\CartUpsellsAddon;
use TierPricingTable\Addons\CatalogPrices\CatalogPricesAddon;
use TierPricingTable\Addons\CategoryTiers\CategoryTierAddon;
use TierPricingTable\Addons\Coupons\CouponsAddon;
use TierPricingTable\Addons\CustomColumns\CustomColumnsAddon;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalTieredPricingAddon;
use TierPricingTable\Addons\GlobalTieredPricing\Modules\BogoAddon;
use TierPricingTable\Addons\GlobalTieredPricing\Modules\CartRulesAddon;
use TierPricingTable\Addons\LayoutConfigurator\LayoutConfiguratorAddon;
use TierPricingTable\Addons\ManualOrders\ManualOrdersAddon;
use TierPricingTable\Addons\MinQuantity\MinQuantity;
use TierPricingTable\Addons\NonLoggedInUsers\NonLoggedInUsersAddon;
use TierPricingTable\Addons\PluginsRecommendations\PluginsRecommendationsAddon;
use TierPricingTable\Addons\PricingSummary\PricingSummaryAddon;
use TierPricingTable\Addons\ProductCatalogLoop\ProductCatalogLoop;
use TierPricingTable\Addons\RoleBasedPricing\RoleBasedPricingAddon;
use TierPricingTable\Addons\RoleCustomerPricing\RoleCustomerPricingAddon;
use TierPricingTable\Addons\UserBasedPricing\UserBasedPricingAddon;
use TierPricingTable\Addons\TaxSettings\TaxSettingsAddon;
use TierPricingTable\Addons\TieredPricingCart\TieredPricingCartAddon;
use TierPricingTable\Addons\TierLabels\TierLabelsAddon;
use TierPricingTable\Addons\Tools\ToolsAddon;
use TierPricingTable\Addons\YouSave\YouSaveAddon;
use TierPricingTable\Core\ServiceContainerTrait;
class Addons {
    use ServiceContainerTrait;
    /**
     * Addons constructor.
     */
    /**
     * Every module, on or off, by class (the WooCommerce status report lists them).
     *
     * @var AbstractAddon[]
     */
    protected static $all = array();

    public function __construct() {
        $this->init();
    }

    /**
     * @return AbstractAddon[]
     */
    public static function getAll() : array {
        return self::$all;
    }

    public function init() {
        $addons = array(
            ManualOrdersAddon::class                                         => new ManualOrdersAddon(),
            GlobalTieredPricingAddon::class                                  => new GlobalTieredPricingAddon(),
            CartRulesAddon::class                                            => new CartRulesAddon(),
            BogoAddon::class                                                 => new BogoAddon(),
            CouponsAddon::class                                              => new CouponsAddon(),
            RoleCustomerPricingAddon::class                                  => new RoleCustomerPricingAddon(),
            RoleBasedPricingAddon::class                                     => new RoleBasedPricingAddon(),
            UserBasedPricingAddon::class                                     => new UserBasedPricingAddon(),
            CategoryTierAddon::class                                         => new CategoryTierAddon(),
            AdvancedQuantityOptionsAddon::class                              => new AdvancedQuantityOptionsAddon(),
            PluginsRecommendationsAddon::class                               => new PluginsRecommendationsAddon(),
            CustomColumnsAddon::class                                        => new CustomColumnsAddon(),
            ProductCatalogLoop::class                                        => new ProductCatalogLoop(),
            LayoutConfiguratorAddon::class                                   => new LayoutConfiguratorAddon(),
            TaxSettingsAddon::class                                          => new TaxSettingsAddon(),
            TierLabelsAddon::class                                           => new TierLabelsAddon(),
            ToolsAddon::class                                                => new ToolsAddon(),
            CatalogPricesAddon::class                                        => new CatalogPricesAddon(),
            TieredPricingCartAddon::class                                    => new TieredPricingCartAddon(),
            YouSaveAddon::class                                              => new YouSaveAddon(),
            CartUpsellsAddon::class                                          => new CartUpsellsAddon(),
            PricingSummaryAddon::class                                       => new PricingSummaryAddon(),
            NonLoggedInUsersAddon::class                                     => new NonLoggedInUsersAddon(),
            \TierPricingTable\Addons\ImportExport\ImportExportAddon::class   => new \TierPricingTable\Addons\ImportExport\ImportExportAddon(),
            \TierPricingTable\Addons\RequestAQuote\RequestAQuoteAddon::class => new \TierPricingTable\Addons\RequestAQuote\RequestAQuoteAddon(),
            \TierPricingTable\Addons\QuickOrder\QuickOrderAddon::class       => new \TierPricingTable\Addons\QuickOrder\QuickOrderAddon(),
        );
        $addons = apply_filters( 'tiered_pricing_table/addons/list', $addons );
        self::$all = $addons;
        foreach ( $addons as $addon ) {
            if ( $addon->isEnabled() ) {
                $addon->run();
            }
        }
    }

}
