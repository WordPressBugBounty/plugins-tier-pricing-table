<?php

namespace TierPricingTable\Addons\NonLoggedInUsers;

use TierPricingTable\Settings\CustomOptions\TPTCheckboxListOption;
use TierPricingTable\Settings\Settings;
use TierPricingTable\TierPricingTablePlugin;
use WC_Product;
use WP_Query;
/**
 * Which products the guest options (hidden prices, login to purchase) apply to: every product, or (premium) the chosen
 * products and the products of the chosen categories. A category covers its child categories; a variation follows its
 * product.
 *
 * And who does not get those prices: visitors who are not logged in, and (premium, "Show prices only for") logged-in
 * customers without one of the chosen roles. Shop managers always get prices.
 */
class GuestScope {
    const ALL = 'all';

    const SELECTED = 'selected';

    /**
     * Whether the options apply, by product ID, for the request.
     *
     * @var array<int, bool>
     */
    protected static $covered = array();

    /**
     * Whether a grouped product has a covered product among those the visitor sees, by product ID, for the request.
     *
     * @var array<int, bool>
     */
    protected static $coveredGroups = array();

    /**
     * The chosen categories with their child categories, for the request.
     *
     * @var int[]|null
     */
    protected static $categories = null;

    /**
     * Whether the visitor goes without the hidden prices, by user ID, for the request.
     *
     * @var array<int, bool>
     */
    protected static $hiddenVisitors = array();

    public static function optionId( string $key ) : string {
        return Settings::SETTINGS_PREFIX . 'non_logged_in_users_' . $key;
    }

    /**
     * The cached answers follow the settings when they change during a request.
     */
    public static function watchOptions() {
        foreach ( array(
            'scope',
            'scope_products',
            'scope_categories',
            'price_roles'
        ) as $key ) {
            add_action( 'add_option_' . self::optionId( $key ), array(self::class, 'reset') );
            add_action( 'update_option_' . self::optionId( $key ), array(self::class, 'reset') );
            add_action( 'delete_option_' . self::optionId( $key ), array(self::class, 'reset') );
        }
    }

    public static function reset() {
        self::$covered = array();
        self::$coveredGroups = array();
        self::$categories = null;
        self::$hiddenVisitors = array();
    }

    /* --- the settings ------------------------------------------------------------------------------ */
    /**
     * Whether the guest options apply to the chosen products and categories only. That is premium: the free version
     * applies them to every product, also when the choice is stored (hiding too much rather than too little).
     */
    public static function isSelected() : bool {
        $premium = false;
        return $premium && self::SELECTED === get_option( self::optionId( 'scope' ), self::ALL );
    }

    /**
     * The roles that get the hidden prices ("Show prices only for"); empty: everyone who is logged in. Premium: the free
     * version shows the prices to everyone who is logged in.
     *
     * @return string[]
     */
    public static function getPriceRoles() : array {
        $premium = false;
        if ( !$premium ) {
            return array();
        }
        return array_values( array_filter( array_map( 'sanitize_key', TPTCheckboxListOption::toArray( get_option( self::optionId( 'price_roles' ), '' ) ) ) ) );
    }

    /**
     * The chosen products.
     *
     * @return int[]
     */
    public static function getProductIds() : array {
        return self::toIds( get_option( self::optionId( 'scope_products' ), '' ) );
    }

    /**
     * The chosen categories, without their child categories.
     *
     * @return int[]
     */
    public static function getCategoryIds() : array {
        return self::toIds( get_option( self::optionId( 'scope_categories' ), '' ) );
    }

    /**
     * The chosen categories with every child category.
     *
     * @return int[]
     */
    public static function getCoveredCategoryIds() : array {
        if ( null !== self::$categories ) {
            return self::$categories;
        }
        $categories = self::getCategoryIds();
        foreach ( $categories as $categoryId ) {
            $children = get_term_children( $categoryId, 'product_cat' );
            if ( is_array( $children ) ) {
                $categories = array_merge( $categories, array_map( 'intval', $children ) );
            }
        }
        self::$categories = array_values( array_unique( $categories ) );
        return self::$categories;
    }

    /* --- the answers --------------------------------------------------------------------------------- */
    /**
     * Whether the guest options apply to a product.
     *
     * @param  WC_Product|int  $product  A product or a variation, or its ID.
     */
    public static function covers( $product ) : bool {
        $productId = self::getMainId( $product );
        if ( $productId > 0 && isset( self::$covered[$productId] ) ) {
            return self::$covered[$productId];
        }
        if ( !self::isSelected() ) {
            $covers = true;
        } elseif ( $productId < 1 ) {
            $covers = false;
        } else {
            $covers = self::decide(
                true,
                $productId,
                self::getProductIds(),
                self::getProductCategoryIds( $productId ),
                self::getCoveredCategoryIds()
            );
        }
        /**
         * Whether the guest options (hidden prices, login to purchase) apply to a product.
         *
         * @param  bool  $covers
         * @param  int  $productId  The product (the product a variation belongs to).
         *
         * @since 8.4.7
         */
        $covers = (bool) apply_filters( 'tiered_pricing_table/guests/applies_to_product', $covers, $productId );
        if ( $productId > 0 ) {
            self::$covered[$productId] = $covers;
        }
        return $covers;
    }

    /**
     * Whether the hidden prices include the product's price: the product is covered, or (chosen products and categories)
     * it is a grouped product with a covered product among the ones the visitor sees. WooCommerce builds a grouped
     * product's price, its price range and its structured data from its products, so it would show their hidden price.
     *
     * @param  WC_Product|int  $product  A product or a variation, or its ID.
     */
    public static function coversPriceOf( $product ) : bool {
        if ( self::covers( $product ) ) {
            return true;
        }
        $productId = ( $product instanceof WC_Product ? $product->get_id() : (int) $product );
        // every product is covered when nothing is chosen (unless a filter says otherwise)
        if ( $productId < 1 || !self::isSelected() ) {
            return false;
        }
        if ( !isset( self::$coveredGroups[$productId] ) ) {
            self::$coveredGroups[$productId] = self::hasCoveredChild( $product );
        }
        return self::$coveredGroups[$productId];
    }

    /**
     * @param  WC_Product|int  $product
     */
    protected static function hasCoveredChild( $product ) : bool {
        if ( !$product instanceof WC_Product ) {
            // the type is cached with the product's terms: only a grouped product is loaded
            if ( 'grouped' !== \WC_Product_Factory::get_product_type( (int) $product ) ) {
                return false;
            }
            $product = wc_get_product( (int) $product );
        }
        if ( !$product instanceof WC_Product || !$product->is_type( 'grouped' ) ) {
            return false;
        }
        // the products the visitor sees ("Who can see" leaves the others out), as WooCommerce prices the group with
        foreach ( $product->get_children() as $childId ) {
            if ( self::covers( (int) $childId ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the current visitor goes without the hidden prices: a visitor who is not logged in, or a logged-in customer
     * without one of the roles of "Show prices only for". Shop managers always get prices.
     */
    public static function isHiddenVisitor() : bool {
        $userId = get_current_user_id();
        if ( !isset( self::$hiddenVisitors[$userId] ) ) {
            $loggedIn = is_user_logged_in();
            self::$hiddenVisitors[$userId] = self::decideVisitor(
                $loggedIn,
                $loggedIn && current_user_can( 'manage_woocommerce' ),
                ( $loggedIn ? array_map( 'strval', TierPricingTablePlugin::getCurrentUserRoles() ) : array() ),
                self::getPriceRoles()
            );
        }
        return self::$hiddenVisitors[$userId];
    }

    /**
     * Whether the current visitor sees the product without its price.
     *
     * @param  WC_Product|int  $product
     */
    public static function hidesPriceFor( $product ) : bool {
        return self::isHidePricesOn() && self::isHiddenVisitor() && self::coversPriceOf( $product );
    }

    /**
     * Whether a logged-in customer may not buy the product: who does not get its price does not buy it either.
     *
     * @param  WC_Product|int  $product
     */
    public static function blocksPurchaseFor( $product ) : bool {
        return is_user_logged_in() && self::hidesPriceFor( $product );
    }

    /**
     * The visitor decision without WordPress: a guest never gets the hidden prices; a logged-in customer does unless
     * roles are chosen and they have none of them; a shop manager always does.
     *
     * @param  bool  $loggedIn
     * @param  bool  $manager  The visitor may manage WooCommerce.
     * @param  string[]  $userRoles
     * @param  string[]  $priceRoles  The roles of "Show prices only for"; empty for everyone who is logged in.
     */
    public static function decideVisitor(
        bool $loggedIn,
        bool $manager,
        array $userRoles,
        array $priceRoles
    ) : bool {
        if ( !$loggedIn ) {
            return true;
        }
        if ( $manager || !$priceRoles ) {
            return false;
        }
        return !array_intersect( $userRoles, $priceRoles );
    }

    /**
     * Whether a visitor who is not logged in has to log in to buy the product.
     *
     * @param  WC_Product|int  $product
     */
    public static function requiresLoginFor( $product ) : bool {
        return !is_user_logged_in() && self::isPreventPurchaseOn() && self::covers( $product );
    }

    public static function isHidePricesOn() : bool {
        return 'yes' === get_option( self::optionId( 'hide_prices' ), 'no' );
    }

    public static function isPreventPurchaseOn() : bool {
        return 'yes' === get_option( self::optionId( 'prevent_purchase' ), 'no' );
    }

    /**
     * The decision itself, without WordPress: every product when nothing is selected, otherwise a chosen product or a
     * product in a covered category.
     *
     * @param  bool  $selected  Only chosen products and categories.
     * @param  int  $productId
     * @param  int[]  $productIds  The chosen products.
     * @param  int[]  $productCategoryIds  The product's categories.
     * @param  int[]  $coveredCategoryIds  The chosen categories with their child categories.
     */
    public static function decide(
        bool $selected,
        int $productId,
        array $productIds,
        array $productCategoryIds,
        array $coveredCategoryIds
    ) : bool {
        if ( !$selected ) {
            return true;
        }
        if ( in_array( $productId, array_map( 'intval', $productIds ), true ) ) {
            return true;
        }
        return (bool) array_intersect( array_map( 'intval', $productCategoryIds ), array_map( 'intval', $coveredCategoryIds ) );
    }

    /* --- product queries ------------------------------------------------------------------------------ */
    /**
     * Leaves the chosen products and the products of the covered categories out of a product query. Used while the
     * Store API works out the price filter range for a visitor who may not see those prices.
     *
     * Only WooCommerce's own filter queries change: it builds them with posts_pre_query short-circuited, to take their
     * SQL for the price range and the counts. Every other query of the request (code that fills a cache, get_posts()
     * with its suppressed filters, the plugin's visibility lists) keeps every product.
     */
    public static function excludeFromQuery( WP_Query $query ) {
        if ( !in_array( 'product', (array) $query->get( 'post_type' ), true ) ) {
            return;
        }
        if ( $query->get( 'suppress_filters' ) || $query->get( 'tpt_visibility' ) || false === has_filter( 'posts_pre_query', '__return_empty_array' ) ) {
            return;
        }
        $productIds = self::getProductIds();
        if ( $productIds ) {
            $postIn = array_filter( array_map( 'intval', (array) $query->get( 'post__in' ) ) );
            // WordPress ignores post__not_in when post__in is set
            if ( $postIn ) {
                $postIn = array_values( array_diff( $postIn, $productIds ) );
                $query->set( 'post__in', ( $postIn ? $postIn : array(0) ) );
            } else {
                $query->set( 'post__not_in', array_merge( array_map( 'intval', (array) $query->get( 'post__not_in' ) ), $productIds ) );
            }
        }
        $categories = self::getCoveredCategoryIds();
        if ( $categories ) {
            $exclude = array(
                'taxonomy'         => 'product_cat',
                'field'            => 'term_id',
                'terms'            => $categories,
                'operator'         => 'NOT IN',
                'include_children' => false,
            );
            $taxQuery = $query->get( 'tax_query' );
            $query->set( 'tax_query', ( empty( $taxQuery ) ? array($exclude) : array(
                'relation' => 'AND',
                $taxQuery,
                $exclude,
            ) ) );
        }
    }

    /* --- helpers ----------------------------------------------------------------------------------- */
    /**
     * The product's ID, or the ID of the product a variation belongs to.
     *
     * @param  WC_Product|int  $product
     */
    protected static function getMainId( $product ) : int {
        if ( $product instanceof WC_Product ) {
            return (int) (( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() ));
        }
        $productId = (int) $product;
        if ( $productId < 1 ) {
            return 0;
        }
        $parentId = (int) wp_get_post_parent_id( $productId );
        return ( $parentId > 0 && 'product_variation' === get_post_type( $productId ) ? $parentId : $productId );
    }

    /**
     * The product's categories.
     *
     * @return int[]
     */
    protected static function getProductCategoryIds( int $productId ) : array {
        return ( function_exists( 'wc_get_product_term_ids' ) ? array_map( 'intval', wc_get_product_term_ids( $productId, 'product_cat' ) ) : array() );
    }

    /**
     * A stored list of IDs as integers.
     *
     * @param  mixed  $value  A stored list (comma-separated IDs).
     *
     * @return int[]
     */
    protected static function toIds( $value ) : array {
        return array_values( array_unique( array_filter( array_map( 'intval', TPTCheckboxListOption::toArray( $value ) ) ) ) );
    }

}
