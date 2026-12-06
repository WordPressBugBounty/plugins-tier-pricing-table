<?php

namespace TierPricingTable\Addons\TieredPricingCart;

/*
 * Class TieredPricingCartService
 *
 * Service modifies product's price in the cart based on quantity and tiered pricing rules
 *
 * @package TierPricingTable\Addons\TieredPricingCart
 */
use TierPricingTable\Addons\GlobalTieredPricing\Bogo\GiftLines;
use TierPricingTable\CalculationLogic;
use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\PriceManager;
use WC_Product;
use WC_Cart;
class TieredPricingCartService {
    use ServiceContainerTrait;
    protected $originalPrices = [];

    public function __construct() {
        add_action(
            'woocommerce_before_calculate_totals',
            array($this, 'calculateTieredPricingInCart'),
            99999,
            3
        );
        add_action(
            'woocommerce_before_mini_cart_contents',
            array($this, 'triggerMiniCartUpdate'),
            9999,
            3
        );
        add_filter(
            'woocommerce_cart_item_price',
            array($this, 'calculateCartItemPrice'),
            999,
            2
        );
        add_filter(
            'woocommerce_cart_item_subtotal',
            array($this, 'modifyCartItemSubtotal'),
            999,
            3
        );
    }

    /**
     * The "Total savings" row: what the tiered prices took off the cart, before the order total in the
     * cart totals and in the checkout order review.
     */
    public function renderTotalSavings() {
        if ( !CartOptionsSubsection::showTotalSavings() ) {
            return;
        }
        $savings = $this->getTotalSavings();
        if ( $savings <= 0 ) {
            return;
        }
        $label = CartOptionsSubsection::getTotalSavingsLabel();
        ?>
		<tr class="tpt-cart-total-savings">
			<th><?php 
        echo esc_html( $label );
        ?></th>
			<td data-title="<?php 
        echo esc_attr( $label );
        ?>"><?php 
        echo wp_kses_post( wc_price( $savings ) );
        ?></td>
		</tr>
		<?php 
    }

    /**
     * The sum of every line's saving: the original price (regular or sale, per the cart option) against
     * the tiered price, both as displayed (with or without tax) times the quantity.
     */
    public function getTotalSavings() : float {
        $cart = wc()->cart;
        if ( !$cart instanceof WC_Cart ) {
            return 0;
        }
        $considerSalePriceAsDiscount = $this->getContainer()->getSettings()->get( 'consider_sale_price_as_discount_in_cart', 'no' ) === 'yes';
        $total = 0;
        foreach ( $cart->get_cart() as $cartItemKey => $cartItem ) {
            $newPrice = $this->getCartItemPrice( $cartItem, $cartItemKey, $cart );
            if ( false === $newPrice ) {
                continue;
            }
            $product = wc_get_product( $cartItem['data']->get_id() );
            $originalPrice = ( $considerSalePriceAsDiscount ? $product->get_regular_price() : $product->get_price() );
            if ( '' === $originalPrice || null === $originalPrice ) {
                continue;
            }
            $quantity = (int) $cartItem['quantity'];
            if ( $product->is_taxable() ) {
                $withTax = $cart->display_prices_including_tax();
                $original = ( $withTax ? wc_get_price_including_tax( $product, array(
                    'qty'   => $quantity,
                    'price' => $originalPrice,
                ) ) : wc_get_price_excluding_tax( $product, array(
                    'qty'   => $quantity,
                    'price' => $originalPrice,
                ) ) );
                $new = ( $withTax ? wc_get_price_including_tax( $product, array(
                    'qty'   => $quantity,
                    'price' => $newPrice,
                ) ) : wc_get_price_excluding_tax( $product, array(
                    'qty'   => $quantity,
                    'price' => $newPrice,
                ) ) );
            } else {
                $original = (float) $originalPrice * $quantity;
                $new = (float) $newPrice * $quantity;
            }
            $total += max( 0, (float) $original - (float) $new );
        }
        return (float) apply_filters( 'tiered_pricing_table/cart/total_savings', round( $total, wc_get_price_decimals() ), $cart );
    }

    public function modifyCartItemSubtotal( $subtotal, $cartItem, $cartItemKey ) {
        $newPrice = $this->getCartItemPrice( $cartItem, $cartItemKey );
        if ( false === $newPrice ) {
            return $subtotal;
        }
        $recalculateCartItemSubtotal = apply_filters(
            'tiered_pricing_table/cart/recalculate_cart_item_subtotal',
            true,
            $cartItem,
            $cartItemKey,
            $subtotal
        );
        if ( !$recalculateCartItemSubtotal ) {
            return $subtotal;
        }
        $considerSalePriceAsDiscount = $this->getContainer()->getSettings()->get( 'consider_sale_price_as_discount_in_cart', 'no' ) === 'yes';
        $considerSalePriceAsDiscount = apply_filters(
            'tiered_pricing_table/cart/subtotal/consider_sale_price_as_discount',
            $considerSalePriceAsDiscount,
            $cartItem,
            $cartItemKey
        );
        // Reset product instance because prices is already modified in the "woocommerce_before_calculate_totals" hook.
        // We will not be able to get the original price
        $product = wc_get_product( $cartItem['data']->get_id() );
        if ( $product->is_taxable() ) {
            if ( wc()->cart->display_prices_including_tax() ) {
                $originalCartItemPrice = wc_get_price_including_tax( $product, array(
                    'qty'   => $cartItem['quantity'],
                    'price' => ( $considerSalePriceAsDiscount ? $product->get_regular_price() : $product->get_price() ),
                ) );
                $newCartItemPrice = wc_get_price_including_tax( $product, array(
                    'qty'   => $cartItem['quantity'],
                    'price' => $newPrice,
                ) );
                $originalProductSubtotal = wc_price( $originalCartItemPrice );
                $newProductSubtotal = wc_price( $newCartItemPrice );
                if ( !wc_prices_include_tax() && wc()->cart->get_subtotal_tax() > 0 ) {
                    $newProductSubtotal .= ' <small class="tax_label">' . WC()->countries->inc_tax_or_vat() . '</small>';
                }
            } else {
                $originalCartItemPrice = wc_get_price_excluding_tax( $product, array(
                    'qty'   => $cartItem['quantity'],
                    'price' => ( $considerSalePriceAsDiscount ? $product->get_regular_price() : $product->get_price() ),
                ) );
                $newCartItemPrice = wc_get_price_excluding_tax( $product, array(
                    'qty'   => $cartItem['quantity'],
                    'price' => $newPrice,
                ) );
                $originalProductSubtotal = wc_price( $originalCartItemPrice );
                $newProductSubtotal = wc_price( $newCartItemPrice );
                if ( wc_prices_include_tax() && wc()->cart->get_subtotal_tax() > 0 ) {
                    $newProductSubtotal .= ' <small class="tax_label">' . WC()->countries->ex_tax_or_vat() . '</small>';
                }
            }
        } else {
            $_originalItemPrice = ( $considerSalePriceAsDiscount ? $product->get_regular_price() : $product->get_price() );
            $originalCartItemPrice = (float) $_originalItemPrice * (float) $cartItem['quantity'];
            $newCartItemPrice = (float) $newPrice * (float) $cartItem['quantity'];
            $originalProductSubtotal = wc_price( $originalCartItemPrice );
            $newProductSubtotal = wc_price( $newCartItemPrice );
        }
        return $newProductSubtotal;
    }

    public function getCartItemPrice( $cartItem, $cartItemKey, $cart = null ) {
        $cart = ( $cart instanceof WC_Cart ? $cart : wc()->cart );
        if ( !$cart instanceof WC_Cart ) {
            return false;
        }
        $calculateTieredPriceForItem = apply_filters(
            'tiered_pricing_table/cart/need_price_recalculation',
            true,
            $cartItem,
            $cart
        );
        if ( !$calculateTieredPriceForItem ) {
            return false;
        }
        if ( empty( $cartItem['data'] ) || !$cartItem['data'] instanceof WC_Product ) {
            return false;
        }
        // an offer's free line stays at zero: no tiered price, no saving
        if ( GiftLines::isGift( $cartItem ) ) {
            return false;
        }
        $pricingRule = PriceManager::getPricingRule( $cartItem['data']->get_id() );
        $totalQuantity = $this->getTotalProductCount( $cartItem );
        $newPrice = $pricingRule->getTierPrice( $totalQuantity, false, 'cart' );
        return apply_filters(
            'tiered_pricing_table/cart/product_cart_price',
            $newPrice,
            $cartItem,
            $cartItemKey,
            $totalQuantity
        );
    }

    /**
     * Calculate price by quantity rules
     *
     * @param  WC_Cart  $cart
     */
    public function calculateTieredPricingInCart( WC_Cart $cart ) {
        if ( !empty( $cart->get_cart_contents() ) ) {
            foreach ( $cart->get_cart_contents() as $key => $cartItem ) {
                $newPrice = $this->getCartItemPrice( $cartItem, $key, $cart );
                if ( false !== $newPrice ) {
                    if ( !isset( $this->originalPrices[$key] ) ) {
                        // Store the raw price prop ("edit" context) on purpose. The "view" context runs the
                        // "woocommerce_product_get_price" filter, which both RegularPricingService and currency
                        // switchers hook into. Storing an already filtered value and restoring it with
                        // set_price() would apply those filters a second time.
                        $this->originalPrices[$key] = $cartItem['data']->get_price( 'edit' );
                    }
                    $cartItem['data']->set_price( $newPrice );
                    $cartItem['data']->add_meta_data( 'tiered_pricing_cart_price_calculated', 'yes' );
                } else {
                    if ( isset( $this->originalPrices[$key] ) ) {
                        // Fully revert the modification: put the raw price prop back and drop the flag, so the
                        // "woocommerce_product_get_price" filters (role-based pricing, currency conversion)
                        // apply to the restored price exactly once, as they would have without this service.
                        $cartItem['data']->set_price( $this->originalPrices[$key] );
                        $cartItem['data']->delete_meta_data( 'tiered_pricing_cart_price_calculated' );
                        unset($this->originalPrices[$key]);
                    }
                }
                // Update tiered pricing data
                $cart->cart_contents[$key]['tiered_pricing_data'] = array(
                    'total_item_quantity' => $this->getTotalProductCount( $cartItem ),
                );
            }
        }
    }

    /**
     * Calculate price in mini cart
     *
     * @param  string  $price
     * @param  array  $cartItem
     *
     * @return string
     */
    public function calculateCartItemPrice( $price, $cartItem ) {
        $calculateTieredPriceForItem = apply_filters( 'tiered_pricing_table/cart/need_price_recalculation/item', true, $cartItem );
        if ( $cartItem['data'] instanceof WC_Product && $calculateTieredPriceForItem && !GiftLines::isGift( $cartItem ) ) {
            $product = wc_get_product( $cartItem['data']->get_id() );
            $pricingRule = PriceManager::getPricingRule( $cartItem['data']->get_id() );
            $newPrice = $pricingRule->getTierPrice( $this->getTotalProductCount( $cartItem ), true, 'cart' );
            $newPrice = apply_filters( 'tiered_pricing_table/cart/product_cart_price/item', $newPrice, $cartItem );
            if ( false !== $newPrice ) {
                return wc_price( $newPrice );
            }
        }
        return $price;
    }

    public function triggerMiniCartUpdate() {
        $cart = wc()->cart;
        // the mini cart shows the cart's prices again only when one of its products can have tiered pricing
        if ( !$cart || !$this->mayHaveTieredPrices( $cart ) ) {
            return;
        }
        $cart->calculate_totals();
    }

    /**
     * A product in the cart can have tiered prices: it has data of the plugin (tiers, role or customer prices), pricing
     * rules or category tiers exist, or code supplies tiers through the filters.
     */
    protected function mayHaveTieredPrices( \WC_Cart $cart ) : bool {
        if ( PriceManager::storeHasTieredPrices() ) {
            return true;
        }
        foreach ( $cart->get_cart() as $item ) {
            $productId = ( !empty( $item['variation_id'] ) ? (int) $item['variation_id'] : (int) ($item['product_id'] ?? 0) );
            if ( PriceManager::mayHaveTieredPrices( $productId ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get total product count depends on user's settings
     *
     * @param  ?array  $cartItem
     *
     * @return int
     */
    public function getTotalProductCount( ?array $cartItem ) : int {
        if ( CalculationLogic::considerProductVariationAsOneProduct() ) {
            $count = 0;
            foreach ( wc()->cart->cart_contents as $cart_content ) {
                // an offer's free items never count towards the tiers
                if ( $cart_content['product_id'] == $cartItem['product_id'] && !GiftLines::isGift( $cart_content ) ) {
                    $count += $cart_content['quantity'];
                }
            }
        } else {
            $count = $cartItem['quantity'];
        }
        return (int) apply_filters( 'tiered_pricing_table/cart/total_product_count', $count, $cartItem );
    }

}
