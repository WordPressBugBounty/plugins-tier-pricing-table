<?php

namespace TierPricingTable\Addons\GlobalTieredPricing\CPT;

use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderRulesSettingsSection;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderDiscountForm;
use TierPricingTable\PriceManager;
use Automattic\WooCommerce\Admin\PageController;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Actions\DuplicateAction;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Actions\BulkSuspendAction;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Actions\ReactivateAction;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Actions\SuspendAction;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Columns\Pricing;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Columns\Settings;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Form\Form;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Form\Tabs\BogoOffer;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Addons\GlobalTieredPricing\PricingRule\RuleSettings;
use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\Forms\MinimumOrderQuantityForm;
use TierPricingTable\Forms\RegularPricingForm;
use TierPricingTable\Forms\TieredPricingRulesForm;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Columns\AppliesTo;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Columns\Rule;
use TierPricingTable\Core\AdminNotifier;
use WP_Post;
class GlobalTieredPricingCPT {
    use ServiceContainerTrait;
    const SLUG = 'tpt-global-rule';

    /**
     * Pricing rules
     *
     * @var GlobalPricingRule
     */
    private $pricingRuleInstance;

    /**
     * Table columns
     *
     * @var array
     */
    private $columns;

    protected static $globalRules = null;

    public function __construct() {
        new Form();
        add_action( 'init', array($this, 'register') );
        add_action( 'manage_posts_extra_tablenav', array($this, 'renderBlankState') );
        add_filter( 'woocommerce_navigation_screen_ids', array($this, 'addPageToWooCommerceScreen') );
        add_filter( 'woocommerce_screen_ids', array($this, 'addPageToWooCommerceScreen') );
        add_action( 'save_post_' . self::SLUG, array($this, 'savePricingRule') );
        add_filter( 'manage_edit-' . self::SLUG . '_columns', function ( $columns ) {
            // the Rule column replaces WordPress's title column (title, status, priority, window, overlaps)
            $list = array(
                'cb' => ( isset( $columns['cb'] ) ? $columns['cb'] : '<input type="checkbox" />' ),
            );
            foreach ( $this->getColumns() as $key => $column ) {
                $list[$key] = $column->getName();
            }
            return $list;
        }, 999 );
        add_filter(
            'list_table_primary_column',
            function ( $default, $screen ) {
                return ( 'edit-' . self::SLUG === $screen ? 'rule' : $default );
            },
            10,
            2
        );
        add_filter( 'manage_edit-' . self::SLUG . '_sortable_columns', function ( $columns ) {
            $columns['rule'] = 'title';
            return $columns;
        } );
        add_action( 'admin_head-edit.php', array($this, 'printListStyles') );
        // the row knows its rule type: cart rule and offer rows carry an accent in a list that holds several types
        add_filter(
            'post_class',
            function ( $classes, $class, $postId ) {
                if ( !is_admin() || self::SLUG !== get_post_type( $postId ) ) {
                    return $classes;
                }
                $kind = get_post_meta( $postId, '_tpt_rule_kind', true );
                if ( in_array( $kind, array(GlobalPricingRule::KIND_ORDER, GlobalPricingRule::KIND_BOGO), true ) && self::hasBothRuleKinds() ) {
                    $classes[] = 'tpt-rule--' . $kind;
                }
                return $classes;
            },
            10,
            3
        );
        add_filter( 'manage_' . self::SLUG . '_posts_custom_column', function ( $column ) {
            global $post;
            $globalRule = GlobalPricingRule::build( $post->ID );
            if ( array_key_exists( $column, $this->getColumns() ) ) {
                $this->getColumns()[$column]->render( $globalRule );
                do_action( 'tiered_pricing_table/global_pricing/table/after_tab_render', $column, $globalRule );
            }
            return $column;
        }, 999 );
        add_filter(
            'post_row_actions',
            function ( $actions, WP_Post $post ) {
                if ( self::SLUG !== $post->post_type ) {
                    return $actions;
                }
                unset($actions['inline hide-if-no-js']);
                return $actions;
            },
            10,
            2
        );
        add_filter(
            'disable_months_dropdown',
            function ( $state, $postType ) {
                if ( self::SLUG === $postType ) {
                    return true;
                }
                return $state;
            },
            10,
            2
        );
        // Refresh cache for variable product pricing
        add_action( 'save_post_' . self::SLUG, function () {
            wc_delete_product_transients();
        } );
        $this->initInlineActions();
        new ListOrder();
        new KindFilter();
        new StatusViews();
        new StatusBox();
    }

    public function initInlineActions() {
        new SuspendAction();
        new ReactivateAction();
        new DuplicateAction();
        new BulkSuspendAction();
    }

    public function getColumns() : array {
        if ( is_null( $this->columns ) ) {
            $this->columns = array(
                'rule'     => new Rule(),
                'applies'  => new AppliesTo(),
                'pricing'  => new Pricing(),
                'settings' => new Settings(),
            );
            $this->columns = apply_filters( 'tiered_pricing_table/global_pricing/columns', $this->columns );
        }
        return $this->columns;
    }

    /**
     * Styles for the rules list (badges, chips, column widths).
     */
    /**
     * Whether any rule exists at all (any status, the trash included, as the blank state counts them): the
     * rules list shows its Pricing test button only then.
     */
    public static function hasAnyRules() : bool {
        $counts = (array) wp_count_posts( self::SLUG );
        unset($counts['auto-draft']);
        return array_sum( $counts ) > 0;
    }

    /**
     * Whether any Order rule exists (any status but the trash): the rules list shows its type filter and the
     * Order rules settings button only then.
     */
    public static function hasOrderRules() : bool {
        static $has = null;
        if ( null === $has ) {
            // phpcs:disable WordPress.DB.SlowDBQuery -- one rule id, found by the rule kind
            $found = get_posts( array(
                'post_type'      => self::SLUG,
                'post_status'    => 'any',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_key'       => '_tpt_rule_kind',
                'meta_value'     => GlobalPricingRule::KIND_ORDER,
            ) );
            // phpcs:enable
            $has = (bool) apply_filters( 'tiered_pricing_table/global_pricing/has_order_rules', !empty( $found ) );
        }
        return $has;
    }

    /**
     * Whether any offer (BOGO & gifts) exists (any status but the trash): the rules list shows its type filter then.
     */
    public static function hasBogoRules() : bool {
        static $has = null;
        if ( null === $has ) {
            // phpcs:disable WordPress.DB.SlowDBQuery -- one rule id, found by the rule kind
            $found = get_posts( array(
                'post_type'      => self::SLUG,
                'post_status'    => 'any',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_key'       => '_tpt_rule_kind',
                'meta_value'     => GlobalPricingRule::KIND_BOGO,
            ) );
            // phpcs:enable
            $has = (bool) apply_filters( 'tiered_pricing_table/global_pricing/has_bogo_rules', !empty( $found ) );
        }
        return $has;
    }

    /**
     * Whether any product pricing rule exists (any status but the trash): rules saved before the types
     * existed carry no kind and count as product rules.
     */
    public static function hasProductRules() : bool {
        static $has = null;
        if ( null === $has ) {
            // phpcs:disable WordPress.DB.SlowDBQuery -- one rule id, found by the rule kind
            $found = get_posts( array(
                'post_type'      => self::SLUG,
                'post_status'    => 'any',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_query'     => array(
                    'relation' => 'OR',
                    array(
                        'key'     => '_tpt_rule_kind',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key'   => '_tpt_rule_kind',
                        'value' => GlobalPricingRule::KIND_PRODUCT,
                    ),
                ),
            ) );
            // phpcs:enable
            $has = (bool) apply_filters( 'tiered_pricing_table/global_pricing/has_product_rules', !empty( $found ) );
        }
        return $has;
    }

    /**
     * Whether rules of two or more types exist (product prices, cart rules, offers): only then does the rules list
     * mark each row with its type.
     */
    public static function hasBothRuleKinds() : bool {
        return (int) self::hasProductRules() + (int) self::hasOrderRules() + (int) self::hasBogoRules() >= 2;
    }

    /**
     * The rule type a new rule starts with: the one the "Add" link asked for (?tpt_rule_kind=bogo from the rules
     * list filtered by a type, the getting started page or the docs), or an empty string.
     */
    public static function requestedNewKind() : string {
        global $pagenow;
        if ( 'post-new.php' !== $pagenow ) {
            return '';
        }
        $kind = KindFilter::getRequestedKind();
        // a type whose module is off is not offered for new rules
        if ( '' !== $kind && GlobalPricingRule::isKindEnabled( $kind ) ) {
            return $kind;
        }
        // without product pricing rules, a new rule starts as the first type that is on
        if ( !GlobalPricingRule::isKindEnabled( GlobalPricingRule::KIND_PRODUCT ) ) {
            $enabled = GlobalPricingRule::getEnabledKinds();
            return ( $enabled ? $enabled[0] : '' );
        }
        return '';
    }

    public function printListStyles() {
        $screen = get_current_screen();
        if ( !$screen || self::SLUG !== $screen->post_type ) {
            return;
        }
        ?>
		<?php 
        if ( self::hasOrderRules() && GlobalPricingRule::isKindEnabled( GlobalPricingRule::KIND_ORDER ) ) {
            // the Cart rules settings matter once a cart rule exists
            ?>
		<script>
			jQuery( function ( $ ) {
				// the Order rules settings (a customizer with a live preview), next to "Add Pricing Rule"
				$( '.wrap .page-title-action' ).first().after( <?php 
            echo wp_json_encode( ' <a href="' . esc_url( OrderRulesSettingsSection::url() ) . '" class="page-title-action">' . esc_html__( 'Cart rules settings', 'tier-pricing-table' ) . '</a>' );
            ?> );
			} );
		</script>
		<?php 
        }
        ?>
		<?php 
        if ( in_array( KindFilter::getRequestedKind(), array(GlobalPricingRule::KIND_ORDER, GlobalPricingRule::KIND_BOGO), true ) ) {
            // a list filtered by a type adds a rule of that type
            ?>
		<script>
			jQuery( function ( $ ) {
				$( '.wrap .page-title-action' ).first().attr( 'href', <?php 
            echo wp_json_encode( esc_url_raw( add_query_arg( KindFilter::QUERY_VAR, KindFilter::getRequestedKind(), admin_url( 'post-new.php?post_type=' . self::SLUG ) ) ) );
            ?> );
			} );
		</script>
		<?php 
        }
        ?>
		<style>
			.post-type-<?php 
        echo esc_attr( self::SLUG );
        ?> .wp-list-table .column-rule { width: 26%; }
			.post-type-<?php 
        echo esc_attr( self::SLUG );
        ?> .wp-list-table .column-applies { width: 26%; }
			.post-type-<?php 
        echo esc_attr( self::SLUG );
        ?> .wp-list-table .column-pricing { width: 32%; }
			.post-type-<?php 
        echo esc_attr( self::SLUG );
        ?> .wp-list-table .column-settings { width: 16%; }

			.tpt-rules-list__badge {
				display: table; /* its own line above the title, as wide as its text */
				margin: 0 0 6px;
				padding: 1px 8px;
				border-radius: 999px;
				font-size: 11px;
				font-weight: 600;
				line-height: 1.5;
				text-transform: uppercase;
				letter-spacing: .02em;
				vertical-align: 1px;
				white-space: nowrap;
			}

			.tpt-rules-list__badge--active { background: #edfaef; color: #007017; }
			.tpt-rules-list__badge--suspended,
			.tpt-rules-list__badge--skipped { background: #fcf9e8; color: #996800; }
			.tpt-rules-list__badge--scheduled { background: #f0f6fc; color: #2271b1; }
			.tpt-rules-list__badge--expired,
			.tpt-rules-list__badge--draft { background: #f0f0f1; color: #50575e; }

			.tpt-rules-list__meta {
				margin-top: 4px;
				font-size: 12px;
				color: #646970;
			}

			/* the team's note: one muted line under the title */
			.tpt-rules-list__note {
				margin-top: 4px;
				max-width: 52ch;
				overflow: hidden;
				color: #50575e;
				font-size: 12px;
				font-style: italic;
				white-space: nowrap;
				text-overflow: ellipsis;
			}

			.tpt-rules-list__note .dashicons {
				width: 14px;
				height: 14px;
				margin-right: 2px;
				font-size: 14px;
				color: #8c8f94;
				vertical-align: -2px;
			}

			.post-type-<?php 
        echo esc_attr( self::SLUG );
        ?> .wp-list-table .column-rule .row-actions {
				margin-top: 8px;
			}

			.tpt-rules-list__sep { margin: 0 2px; }
			.tpt-rules-list__muted { color: #646970; }
			.tpt-rules-list__warn { color: #996800; }

			.tpt-rules-list__line {
				display: flex;
				align-items: flex-start;
				gap: 6px;
				margin: 0 0 6px;
				line-height: 1.5;
			}

			.tpt-rules-list__line:last-child { margin-bottom: 0; }

			.tpt-rules-list__line > .dashicons {
				flex: 0 0 auto;
				margin-top: 2px;
				font-size: 16px;
				width: 16px;
				height: 16px;
				color: #8c8f94;
			}

			.tpt-rules-list__line--chips {
				display: block;
			}

			.tpt-rules-list__line--chips .tpt-rules-list__muted {
				display: inline-block;
				margin-right: 2px;
			}

			.tpt-rules-list__chip {
				display: inline-block;
				margin: 0 2px 3px 0;
				padding: 0 7px;
				border: 1px solid #dcdcde;
				border-radius: 3px;
				background: #f6f7f7;
				font-size: 12px;
				line-height: 1.7;
				white-space: nowrap;
			}

			.tpt-rules-list__chip b { color: #0070bc; }
			.tpt-rules-list__chip .amount { color: inherit; }

			.tpt-rules-list__tiers {
				width: 100%;
				max-width: 320px;
				margin: 2px 0 8px;
				border: 1px solid #c3c4c7;
				border-collapse: collapse;
				background: #fff;
				font-size: 12px;
				text-align: left;
			}

			.tpt-rules-list__tiers th,
			.tpt-rules-list__tiers td {
				padding: 3px 8px;
				border-bottom: 1px solid #e2e4e7;
				line-height: 1.6;
			}

			.tpt-rules-list__tiers th {
				background: #f0f0f1;
				font-weight: 600;
			}

			.tpt-rules-list__tiers td:first-child {
				width: 45%;
				border-right: 1px solid #e2e4e7;
			}

			.tpt-rules-list__tiers tr:last-child td { border-bottom: 0; }
			.tpt-rules-list__tiers td.is-tier { color: #0070bc; font-weight: 600; }
			.tpt-rules-list__tiers td.is-tier .amount { color: inherit; }
			.tpt-rules-list__tiers + .tpt-rules-list__line { margin-top: 2px; }

			.tpt-rules-list__tag {
				display: inline-block;
				margin: 0 2px 3px 0;
				padding: 1px 8px;
				border: 1px solid #bae0ff;
				border-radius: 3px;
				background: #e0f0fa;
				color: #0070bc;
				font-size: 12px;
				line-height: 1.6;
			}
			/* the rule type: the first line of the Rule column, an icon and a chip, the priority next to it */
			.tpt-rules-list__kind {
				display: flex;
				align-items: center;
				gap: 5px;
				margin: 0 0 6px;
				font-size: 12px;
				color: #646970;
			}

			.tpt-rules-list__kind > .dashicons {
				font-size: 16px;
				width: 16px;
				height: 16px;
				color: #8c8f94;
			}

			.tpt-rules-list__kind--order > .dashicons { color: #2271b1; }

			.tpt-rules-list__tag--kind {
				margin: 0;
				padding: 0 6px;
				font-size: 11px;
				font-weight: 600;
				line-height: 1.5;
			}

			.tpt-rules-list__kind--product .tpt-rules-list__tag--kind {
				border-color: #dcdcde;
				background: #f0f0f1;
				color: #50575e;
			}

			.tpt-rules-list__kind--bogo > .dashicons { color: #8a2be2; }

			/* offers are purple like their icon and row edge (cart rules keep the blue chip) */
			.tpt-rules-list__kind--bogo .tpt-rules-list__tag--kind {
				border-color: #e2cdf9;
				background: #f4ecfd;
				color: #6b21a8;
			}

			/* cart rule and offer rows keep a thin accent on the left, so the type reads while scrolling a mixed list
			   (#the-list: WordPress clears box-shadow on the last row's cells with an ID selector) */
			.post-type-<?php 
        echo esc_attr( self::SLUG );
        ?> .wp-list-table #the-list tr.tpt-rule--order > .check-column { /* a th or, on newer WordPress, a td */
				box-shadow: inset 3px 0 0 #2271b1;
			}

			.post-type-<?php 
        echo esc_attr( self::SLUG );
        ?> .wp-list-table #the-list tr.tpt-rule--bogo > .check-column {
				box-shadow: inset 3px 0 0 #8a2be2;
			}
		</style>
		<?php 
    }

    public function getPricingRuleInstance() : ?GlobalPricingRule {
        if ( empty( $this->pricingRuleInstance ) ) {
            global $post;
            if ( $post ) {
                $this->pricingRuleInstance = GlobalPricingRule::build( $post->ID );
            } else {
                return null;
            }
        }
        return $this->pricingRuleInstance;
    }

    public function addPageToWooCommerceScreen( $ids ) {
        $ids[] = self::SLUG;
        $ids[] = 'edit-' . self::SLUG;
        return $ids;
    }

    public function savePricingRule( $ruleId ) {
        // Prevent wiping data when duplicating
        if ( isset( $_GET['action'] ) && $_GET['action'] === DuplicateAction::ACTION ) {
            return;
        }
        // Only the rule form saves the rule's fields. Every other save_post caller (trash and restore, bulk
        // actions, translation plugins, wp_update_post from code) must leave the stored rule as it is.
        if ( empty( $_POST[Form::NONCE_FIELD] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[Form::NONCE_FIELD] ) ), Form::NONCE_ACTION ) ) {
            return;
        }
        // Save pricing
        if ( wp_verify_nonce( true, true ) ) {
            // as phpcs comments at Woo are not available, we have to do such trash
            $woo = 'Woo, please add ignoring comments to your phpcs checker';
        }
        $postedData = $_POST;
        $tieredPricingData = TieredPricingRulesForm::getDataFromRequest(
            null,
            null,
            '',
            $postedData,
            $ruleId
        );
        $regularPricingData = RegularPricingForm::getDataFromRequest( null, null, $postedData );
        $minimumOrderQuantityData = MinimumOrderQuantityForm::getDataFromRequest( null, null, $postedData );
        $pricingRule = GlobalPricingRule::build( $ruleId );
        $applyingType = ( isset( $postedData['tpt_applying_type'] ) ? sanitize_text_field( $postedData['tpt_applying_type'] ) : 'individual' );
        $pricingRule->setApplyingType( $applyingType );
        // Rule type and the order-total discount; the percentage type and the matching scope are premium
        // options and are disabled in the free version's form (a rule using them is skipped there)
        $pricingRule->setKind( ( isset( $postedData['tpt_rule_kind'] ) ? sanitize_key( $postedData['tpt_rule_kind'] ) : GlobalPricingRule::KIND_PRODUCT ) );
        $pricingRule->setOrderDiscountType( ( isset( $postedData['tpt_order_discount_type'] ) ? sanitize_key( $postedData['tpt_order_discount_type'] ) : 'fixed' ) );
        $pricingRule->setOrderTiers( OrderDiscountForm::tiersFromRequest( $postedData ) );
        $pricingRule->setOrderLabel( ( isset( $postedData['tpt_order_label'] ) ? sanitize_text_field( wp_unslash( $postedData['tpt_order_label'] ) ) : '' ) );
        $pricingRule->setOrderBasis( ( isset( $postedData['tpt_order_basis'] ) ? sanitize_key( $postedData['tpt_order_basis'] ) : 'amount' ) );
        $pricingRule->setOrderFreeShipping( ( isset( $postedData['tpt_order_free_shipping_enabled'], $postedData['tpt_order_free_shipping'] ) ? sanitize_key( $postedData['tpt_order_free_shipping'] ) : 'none' ) );
        $pricingRule->setOrderFreeShippingFrom( ( isset( $postedData['tpt_order_free_shipping_from'] ) ? wc_format_decimal( sanitize_text_field( wp_unslash( $postedData['tpt_order_free_shipping_from'] ) ) ) : null ) );
        $pricingRule->setOrderShippingBar( isset( $postedData['tpt_order_shipping_bar'] ) );
        $pricingRule->setOrderShippingBarMessage( ( isset( $postedData['tpt_order_shipping_bar_message'] ) ? sanitize_text_field( wp_unslash( $postedData['tpt_order_shipping_bar_message'] ) ) : '' ) );
        $pricingRule->setOrderShippingBarReached( ( isset( $postedData['tpt_order_shipping_bar_reached'] ) ? sanitize_text_field( wp_unslash( $postedData['tpt_order_shipping_bar_reached'] ) ) : '' ) );
        $pricingRule->setOrderMinimumAmount( ( isset( $postedData['tpt_order_minimum_amount'] ) ? wc_format_decimal( sanitize_text_field( wp_unslash( $postedData['tpt_order_minimum_amount'] ) ) ) : null ) );
        $pricingRule->setOrderMinimumQuantity( ( isset( $postedData['tpt_order_minimum_quantity'] ) ? absint( $postedData['tpt_order_minimum_quantity'] ) : null ) );
        // Offer (BOGO & gifts): the premium options are kept as stored when the free plan's form cannot post them
        BogoOffer::saveFromRequest( $pricingRule, $postedData );
        $pricingRule->setTieredPricingType( PriceManager::getAvailablePricingType( $tieredPricingData['type'] ) );
        $pricingRule->setFixedTieredPricingRules( $tieredPricingData['fixed_tiered_pricing_rules'] );
        $pricingRule->setAmountTieredPricingRules( $tieredPricingData['amount_tiered_pricing_rules'] );
        // Tax settings (free)
        $taxStatus = ( isset( $postedData['tpt_tax_status'] ) ? sanitize_text_field( $postedData['tpt_tax_status'] ) : '' );
        $taxClass = ( isset( $postedData['tpt_tax_class'] ) ? sanitize_text_field( $postedData['tpt_tax_class'] ) : '' );
        $pricingRule->setTaxStatus( $taxStatus );
        $pricingRule->setTaxClass( $taxClass );
        // Base pricing: flat regular and sale prices are free, a percentage discount is premium. Without premium a
        // stored percentage setting stays as it is unless "Flat prices" is chosen (its radio is the one posted).
        if ( tpt_fs()->can_use_premium_code() ) {
            $pricingRule->setPricingType( $regularPricingData['pricing_type'] );
            $pricingRule->setRegularPrice( $regularPricingData['regular_price'] );
            $pricingRule->setSalePrice( $regularPricingData['sale_price'] );
            $pricingRule->setDiscount( $regularPricingData['discount'] );
            $pricingRule->setDiscountType( $regularPricingData['discount_type'] );
        } elseif ( 'flat' === RegularPricingForm::getFieldValue(
            'pricing_type',
            null,
            null,
            '',
            $postedData
        ) ) {
            $pricingRule->setPricingType( 'flat' );
            $pricingRule->setRegularPrice( $regularPricingData['regular_price'] );
            $pricingRule->setSalePrice( $regularPricingData['sale_price'] );
        }
        $includedCategoriesIds = ( isset( $postedData['tpt_included_categories'] ) ? array_filter( array_map( 'intval', (array) $postedData['tpt_included_categories'] ) ) : array() );
        $includedTagsIds = ( isset( $postedData['tpt_included_tags'] ) ? array_filter( array_map( 'intval', (array) $postedData['tpt_included_tags'] ) ) : array() );
        $includedBrandsIds = ( isset( $postedData['tpt_included_brands'] ) ? array_filter( array_map( 'intval', (array) $postedData['tpt_included_brands'] ) ) : array() );
        $includedProductsIds = ( isset( $postedData['tpt_included_products'] ) ? array_filter( array_map( 'intval', (array) $postedData['tpt_included_products'] ) ) : array() );
        $includedUsersRole = ( isset( $postedData['tpt_included_user_roles'] ) ? array_filter( (array) $postedData['tpt_included_user_roles'], array(GlobalPricingRule::class, 'isSelectableRole') ) : array() );
        $includedUsers = ( isset( $postedData['tpt_included_users'] ) ? array_filter( array_map( 'intval', (array) $postedData['tpt_included_users'] ) ) : array() );
        $excludedCategoriesIds = ( isset( $postedData['tpt_excluded_categories'] ) ? array_filter( array_map( 'intval', (array) $postedData['tpt_excluded_categories'] ) ) : array() );
        $excludedTagsIds = ( isset( $postedData['tpt_excluded_tags'] ) ? array_filter( array_map( 'intval', (array) $postedData['tpt_excluded_tags'] ) ) : array() );
        $excludedBrandsIds = ( isset( $postedData['tpt_excluded_brands'] ) ? array_filter( array_map( 'intval', (array) $postedData['tpt_excluded_brands'] ) ) : array() );
        $excludedProductsIds = ( isset( $postedData['tpt_excluded_products'] ) ? array_filter( array_map( 'intval', (array) $postedData['tpt_excluded_products'] ) ) : array() );
        $excludedUsersRole = ( isset( $postedData['tpt_excluded_user_roles'] ) ? array_filter( (array) $postedData['tpt_excluded_user_roles'], array(GlobalPricingRule::class, 'isSelectableRole') ) : array() );
        $excludedUsers = ( isset( $postedData['tpt_excluded_users'] ) ? array_filter( array_map( 'intval', (array) $postedData['tpt_excluded_users'] ) ) : array() );
        $pricingRule->setIncludedProductCategories( $includedCategoriesIds );
        $pricingRule->setIncludeSubcategories( isset( $postedData['tpt_include_subcategories'] ) );
        // the checkbox is only posted when ticked
        $pricingRule->setIncludedProductTags( $includedTagsIds );
        $pricingRule->setIncludedProductBrands( $includedBrandsIds );
        $pricingRule->setIncludedProducts( $includedProductsIds );
        $pricingRule->setIncludedAttributes( GlobalPricingRule::sanitizeAttributeTermIds( $postedData['tpt_included_attributes'] ?? array() ) );
        $pricingRule->setIncludedUsersRole( $includedUsersRole );
        $pricingRule->setIncludedUsers( $includedUsers );
        // a role the store no longer has stays on the rule while it stays chosen in the form (it cannot be added)
        $postedRoles = ( isset( $postedData['tpt_included_user_roles'] ) ? array_map( 'sanitize_text_field', array_map( 'wp_unslash', (array) $postedData['tpt_included_user_roles'] ) ) : array() );
        $pricingRule->setDeletedIncludedRoles( array_intersect( $pricingRule->getDeletedIncludedRoles(), $postedRoles ) );
        $pricingRule->setExcludedProductCategories( $excludedCategoriesIds );
        $pricingRule->setExcludedProductTags( $excludedTagsIds );
        $pricingRule->setExcludedProductBrands( $excludedBrandsIds );
        $pricingRule->setExcludedProducts( $excludedProductsIds );
        $pricingRule->setExcludedAttributes( GlobalPricingRule::sanitizeAttributeTermIds( $postedData['tpt_excluded_attributes'] ?? array() ) );
        $pricingRule->setExcludedUsersRole( $excludedUsersRole );
        $pricingRule->setExcludedUsers( $excludedUsers );
        // Status, priority and schedule come from the Rule status box; other save paths keep the stored values
        if ( isset( $postedData[StatusBox::MARKER] ) ) {
            // the Suspend / Reactivate button submits the form with its value; "Update" leaves the state alone
            $suspendAction = ( isset( $postedData['tpt_suspend_action'] ) ? sanitize_key( $postedData['tpt_suspend_action'] ) : '' );
            if ( 'suspend' === $suspendAction ) {
                $pricingRule->setIsSuspended( true );
                $this->getContainer()->getAdminNotifier()->flash( __( 'The rule suspended successfully.', 'tier-pricing-table' ), AdminNotifier::SUCCESS, true );
            } elseif ( 'reactivate' === $suspendAction ) {
                $pricingRule->setIsSuspended( false );
                $this->getContainer()->getAdminNotifier()->flash( __( 'The rule reactivated successfully.', 'tier-pricing-table' ), AdminNotifier::SUCCESS, true );
            }
            $pricingRule->setPriority( ( isset( $postedData['tpt_priority'] ) ? sanitize_text_field( $postedData['tpt_priority'] ) : GlobalPricingRule::DEFAULT_PRIORITY ) );
            $pricingRule->setStartDate( ( isset( $postedData['tpt_start_date'] ) ? sanitize_text_field( $postedData['tpt_start_date'] ) : null ) );
            $pricingRule->setEndDate( ( isset( $postedData['tpt_end_date'] ) ? sanitize_text_field( $postedData['tpt_end_date'] ) : null ) );
            if ( $pricingRule->getStartDate() && $pricingRule->getEndDate() && $pricingRule->getEndDate() < $pricingRule->getStartDate() ) {
                $pricingRule->setEndDate( null );
                $this->getContainer()->getAdminNotifier()->flash( __( 'The end date was before the start date, so it was cleared.', 'tier-pricing-table' ), AdminNotifier::WARNING, true );
            }
        }
        RuleSettings::updateFromPOST( $ruleId );
        do_action( 'tiered_pricing_table/global_pricing/before_updating', $pricingRule, $ruleId );
        $pricingRule->save();
        $this->getContainer()->getCache()->purge();
    }

    public function renderBlankState( $which ) {
        global $post_type;
        if ( self::SLUG === $post_type && 'top' === $which ) {
            if ( self::hasAnyRules() ) {
                return;
            }
            ?>

			<div class="tpt-blank-state">
				<div class="tpt-blank-state__inner">
					<img class="tpt-blank-state__image"
					     src="<?php 
            echo esc_attr( $this->getContainer()->getFileManager()->locateAsset( 'admin/pricing-logo.png' ) );
            ?>"
					     alt="Tiered Pricing Logo">

					<h2 class="tpt-blank-state__title">
						<?php 
            esc_html_e( 'Create your first pricing rule', 'tier-pricing-table' );
            ?>
					</h2>

					<p class="tpt-blank-state__description">
						<?php 
            esc_html_e( 'A pricing rule gives many products one set of tiers, prices or quantity limits at once: by category, tag, brand or customer role. A cart rule works on the cart as a whole instead: an amount off from a subtotal or item count, free shipping, and a minimum order.', 'tier-pricing-table' );
            ?>
					</p>

					<div class="tpt-blank-state__actions">
						<a class="tpt-button-primary button button-primary button-large"
						   href="<?php 
            echo esc_url( admin_url( 'post-new.php?post_type=' . self::SLUG ) );
            ?>">
							<span style="line-height: 1; padding-top: 2px;"><?php 
            esc_html_e( 'Create a pricing rule', 'tier-pricing-table' );
            ?></span>
						</a>
					</div>
				</div>
			</div>

			<style>
				.tpt-blank-state {
					background: #ffffff;
					border: 1px solid #e2e4e7;
					border-radius: 8px;
					box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
					text-align: center;
					margin: 40px auto;
					max-width: 600px;
					font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
					overflow: hidden;
				}

				.tpt-blank-state__inner {
					padding: 50px 40px;
				}

				.tpt-blank-state__image {
					width: 140px;
					height: auto;
					margin: 0 auto 24px;
					display: block;
					filter: drop-shadow(0px 8px 16px rgba(0, 0, 0, 0.08));
				}

				.tpt-blank-state__title {
					font-size: 24px;
					font-weight: 600;
					color: #1d2327;
					margin: 0 0 12px 0;
					line-height: 1.3;
				}

				.tpt-blank-state__description {
					font-size: 15px;
					color: #646970;
					line-height: 1.6;
					margin: 0 0 32px 0;
					max-width: 480px;
					margin-left: auto;
					margin-right: auto;
				}

				.tpt-button-primary {
					display: inline-flex;
					align-items: center;
					justify-content: center;
					padding: 0 24px !important;
					height: 42px !important;
					font-size: 14px !important;
					font-weight: 600 !important;
					border-radius: 4px !important;
					transition: all 0.2s ease;
				}

				.tpt-button-primary:hover {
					transform: translateY(-1px);
					box-shadow: 0 4px 8px rgba(0, 112, 188, 0.2);
				}

				#posts-filter .wp-list-table,
				#posts-filter .tablenav.bottom,
				.tablenav.top .actions,
				.wrap .subsubsub {
					display: none;
				}

				#posts-filter .tablenav.top {
					height: auto;
				}
			</style>
			<?php 
        }
    }

    public function register() {
        if ( class_exists( '\\Automattic\\WooCommerce\\Admin\\PageController' ) ) {
            PageController::get_instance()->connect_page( array(
                'id'        => self::SLUG,
                'title'     => array('Tiered Pricing'),
                'screen_id' => self::SLUG,
            ) );
        }
        register_post_type( self::SLUG, array(
            'labels'             => array(
                'name'               => __( 'Pricing rule', 'tier-pricing-table' ),
                'singular_name'      => __( 'Pricing rule', 'tier-pricing-table' ),
                'add_new'            => __( 'Add Pricing Rule', 'tier-pricing-table' ),
                'add_new_item'       => __( 'Add Pricing Rule', 'tier-pricing-table' ),
                'edit_item'          => __( 'Edit Pricing Rule', 'tier-pricing-table' ),
                'new_item'           => __( 'New Pricing Rule', 'tier-pricing-table' ),
                'view_item'          => __( 'View Pricing Rule', 'tier-pricing-table' ),
                'search_items'       => __( 'Find Pricing Rule', 'tier-pricing-table' ),
                'not_found'          => __( 'No pricing rules ware found', 'tier-pricing-table' ),
                'not_found_in_trash' => __( 'No pricing rule in trash', 'tier-pricing-table' ),
                'parent_item_colon'  => '',
                'menu_name'          => __( 'Pricing rules', 'tier-pricing-table' ),
            ),
            'public'             => false,
            'publicly_queryable' => false,
            'show_ui'            => true,
            'show_in_menu'       => 'woocommerce',
            'query_var'          => false,
            'rewrite'            => false,
            'capability_type'    => 'product',
            'has_archive'        => false,
            'hierarchical'       => false,
            'menu_position'      => null,
            'supports'           => array('title'),
        ) );
    }

    /**
     * Published, not suspended rules in the order the storefront checks them: lowest priority number
     * first, newest first among equal numbers.
     *
     * @param  bool  $withValidPricing  Drop rules that change neither prices nor quantity limits.
     * @param  bool  $onlyWithinSchedule  Drop rules whose start date is still ahead or whose end date has passed.
     *
     * @return GlobalPricingRule[]
     */
    public static function getGlobalRules( bool $withValidPricing = true, bool $onlyWithinSchedule = true ) : array {
        if ( is_null( self::$globalRules ) ) {
            // the ids from an autoloaded list, so a store without rules runs no query for them (GlobalRulesIndex)
            $rulesIds = GlobalRulesIndex::getIds( self::SLUG );
            $rules = array_map( function ( $ruleId ) {
                return GlobalPricingRule::build( $ruleId );
            }, $rulesIds );
            usort( $rules, array(GlobalPricingRule::class, 'compareOrder') );
            self::$globalRules = $rules;
            RulesInForce::clear();
        }
        return RulesInForce::filter( self::$globalRules, $withValidPricing, $onlyWithinSchedule );
    }

}
