<?php

namespace TierPricingTable\Integrations\Plugins;

use TierPricingTable\Admin\PluginInstaller\PluginInstaller;
use TierPricingTable\PriceManager;
use TierPricingTable\PricingRule;
use U2Code\Multicurrency\API;
/**
 * U2Code Product Multicurrency for WooCommerce — automatic exchange rates, geolocation,
 * per-currency price rules and a storefront switcher.
 *
 * Its own glue (U2Code Multicurrency 1.0.3) converts the product's fixed tiers as they are read and leaves the cart
 * price composed here alone. This class converts the rest, once: the role, customer and rule tiers that replace the
 * product's tiers, the amounts off, and puts the role, customer and rule prices in before the product price is converted.
 */
class U2CodeMulticurrency extends PluginIntegrationAbstract {
    /**
     * Marks a pricing rule whose fixed tiers are in the store's currency: they came from a role, a customer or a
     * global rule, not from the product (the multicurrency plugin converts those as it reads them).
     */
    const STORE_CURRENCY_TIERS = 'u2code_mc_store_currency_tiers';

    public function getPluginFolders() : array {
        return array('u2code-product-multicurrency-for-woocommerce', 'u2code-product-multicurrency-for-woocommerce-premium', 'u2code-multicurrency-for-woocommerce');
    }

    protected function isPluginLoaded() : bool {
        return defined( 'U2CODE_MC_LOADED' ) || class_exists( '\\U2Code\\Multicurrency\\Plugin' );
    }

    public function getTitle() : string {
        return 'U2Code Multicurrency';
    }

    public function getDescription() : string {
        return PluginInstaller::getText( $this->getPromotedPluginSlug() );
    }

    public function getSlug() : string {
        return 'u2code-multicurrency';
    }

    public function isOfficial() : bool {
        return true;
    }

    public function getPromotedPluginSlug() : string {
        return 'u2code-product-multicurrency-for-woocommerce';
    }

    public function getAuthorURL() : string {
        return 'https://u2code.com/plugins/multicurrency-for-woocommerce/?utm_source=tiered-pricing-table&utm_medium=plugin&utm_campaign=integrations-page';
    }

    public function getIconURL() : string {
        return $this->getContainer()->getFileManager()->locateAsset( 'admin/integrations/u2code-multicurrency-icon.png' );
    }

    public function run() {
        // The multicurrency plugin converts the product price at priority 99, hooked before this plugin's role,
        // customer and rule prices (also at 99): those would replace the converted price unconverted. Put them in first.
        add_filter( 'tiered_pricing_table/services/regular_pricing/priority', function () {
            return 98;
        } );
        // Tiers that replace the product's own come in the store's currency
        add_action(
            'tiered_pricing_table/role_based_pricing/after_adjusting_pricing_rule',
            array($this, 'markShopperTiers'),
            10,
            2
        );
        add_action(
            'tiered_pricing_table/user_based_pricing/after_adjusting_pricing_rule',
            array($this, 'markShopperTiers'),
            10,
            2
        );
        add_filter( 'tiered_pricing_table/global_pricing/after_adjusting_pricing_rule', array($this, 'markGlobalTiers') );
        add_filter( 'tiered_pricing_table/price/pricing_rule', array($this, 'convertPricingRule'), 9999 );
        /**
         * The pairing is registered (the multicurrency plugin can remove the handlers above through $this).
         *
         * @param U2CodeMulticurrency $this
         */
        do_action( 'tiered_pricing_table/integration/u2code_multicurrency/run', $this );
    }

    /**
     * A role's or customer's tiers replaced the product's: always with premium, in the free version when they have
     * tiers of a free type (see the role-based and customer-based PricingService).
     *
     * @param  PricingRule  $pricingRule
     * @param  object  $shopperRule  RoleBasedPricingRule or UserBasedPricingRule
     */
    public function markShopperTiers( $pricingRule, $shopperRule ) {
        if ( !$pricingRule instanceof PricingRule || !is_callable( array($shopperRule, 'getTieredPricingRules') ) ) {
            return;
        }
        // the same check as the PricingService: a licensed store on the free build is not premium there either
        $premium = false;
        $tiers = ( PriceManager::isPricingTypeAvailable( $shopperRule->getTieredPricingType() ) ? $shopperRule->getTieredPricingRules() : array() );
        if ( $premium || !empty( $tiers ) ) {
            $pricingRule->data[self::STORE_CURRENCY_TIERS] = true;
        }
    }

    /**
     * A global rule's tiers replaced the ones before (a rule that leaves them to the product or the role says so).
     *
     * @param  PricingRule  $pricingRule
     *
     * @return PricingRule
     */
    public function markGlobalTiers( $pricingRule ) {
        if ( $pricingRule instanceof PricingRule && !empty( $pricingRule->providerData['decided']['tiers'] ) ) {
            $pricingRule->data[self::STORE_CURRENCY_TIERS] = true;
        }
        return $pricingRule;
    }

    /**
     * Convert what the multicurrency plugin does not: fixed tiers in the store's currency like it converts the
     * product's (with the currency's rounding), amounts off exactly (an amount is not a price to round).
     *
     * @param  PricingRule  $pricingRule
     *
     * @return PricingRule
     */
    public function convertPricingRule( $pricingRule ) {
        if ( !$pricingRule instanceof PricingRule || !$this->isConverting() ) {
            return $pricingRule;
        }
        $manager = API::manager();
        if ( $pricingRule->isAmount() ) {
            $pricingRule->convertRules( function ( $amount ) use($manager) {
                return $manager->convert( (float) $amount, false );
            } );
        } elseif ( $pricingRule->isFixed() && !empty( $pricingRule->data[self::STORE_CURRENCY_TIERS] ) ) {
            $pricingRule->convertRules( function ( $price ) use($manager) {
                return $manager->convert( (float) $price );
            } );
        }
        return $pricingRule;
    }

    /**
     * Whether prices are converted now: a currency other than the store's is active, where the multicurrency
     * plugin converts product prices (its PriceHooks::shouldConvert()), and its glue keeps the cart price composed
     * here as it is (without it, the cart would convert these tiers a second time).
     */
    protected function isConverting() : bool {
        $manager = ( class_exists( API::class ) ? API::manager() : null );
        if ( !$manager || !$manager->isReady() || $manager->isBaseActive() || !has_filter( 'u2code_mc/skip_product_conversion' ) ) {
            return false;
        }
        $should = !(is_admin() && !wp_doing_ajax()) && !wp_doing_cron();
        // the Store API converts, the other REST requests stay in the store's currency
        if ( $should && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            $requestUri = ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
            $should = false !== strpos( $requestUri, '/wc/store/' );
        }
        return (bool) apply_filters( 'u2code_mc/should_convert', $should );
    }

    public function getIntegrationCategory() : string {
        return 'multicurrency';
    }

}
