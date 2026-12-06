<?php namespace TierPricingTable\Addons\QuickOrder;

use TierPricingTable\Addons\GlobalTieredPricing\Bogo\GiftLines;
use TierPricingTable\Addons\NonLoggedInUsers\GuestScope;
use TierPricingTable\CalculationLogic;
use TierPricingTable\PriceManager;
use TierPricingTable\PricingRule;
use TierPricingTable\TierPricingTablePlugin;
use WC_Data_Store;
use WC_Product;

/**
 * What the quick order form may show and order, priced the way the cart prices it.
 *
 * Every product the form lists goes through the same checks as the shop: published, visible to this customer
 * (catalog visibility by role), purchasable, inside the categories the form is limited to. Prices are the
 * display prices of this customer: role and customer prices included, tiers computed by the same pricing rule
 * the cart uses, with the quantity limits of that rule.
 */
class QuickOrderService {

	const SEARCH_LIMIT     = 20;
	const SHEET_PAGE_SIZE  = 20;
	const VARIATIONS_LIMIT = 150;

	// a SKU shared by many variations lists a few of them, then the product itself
	const SEARCH_VARIATIONS_PER_PRODUCT = 5;

	/**
	 * Out-of-stock results, after the ones that can be ordered (an exact SKU is not counted: it always shows).
	 */
	const SEARCH_OUT_OF_STOCK_LIMIT = 5;

	/**
	 * Quantities already in the cart by count key (see getCountKey()).
	 *
	 * @var array<string, int>|null
	 */
	protected $cartQuantities;

	/**
	 * The form's categories with their child categories.
	 *
	 * @var int[]|null
	 */
	protected $scopeCategories;

	/**
	 * The minimums that count several lines together (order rules, variable products in any mix).
	 *
	 * @var QuickOrderMinimums|null
	 */
	protected $minimums;

	/* --- access ---------------------------------------------------------------------------------- */

	public function canUse(): bool {

		if ( ! QuickOrderSettingsSection::isEnabled() ) {
			return false;
		}

		// The form shows prices: a visitor who may not see any price (a guest, or a customer without a role of "Show
		// prices only for") may not use it either (only some hidden: the form leaves those products out, see isListable())
		if ( GuestScope::isHidePricesOn() && ! GuestScope::isSelected() && GuestScope::isHiddenVisitor() ) {
			return false;
		}

		switch ( QuickOrderSettingsSection::getAudience() ) {
			case QuickOrderSettingsSection::AUDIENCE_LOGGED_IN:
				$allowed = is_user_logged_in();
				break;
			case QuickOrderSettingsSection::AUDIENCE_ROLES:
				$allowed = (bool) array_intersect( TierPricingTablePlugin::getCurrentUserRoles(), QuickOrderSettingsSection::getRoles() );
				break;
			default:
				$allowed = true;
		}

		// Store managers can always open the form, to check it.
		$allowed = $allowed || current_user_can( 'manage_woocommerce' );

		return (bool) apply_filters( 'tiered_pricing_table/quick_order/can_use', $allowed );
	}

	/* --- what the form lists --------------------------------------------------------------------- */

	/**
	 * Products and variations whose name or SKU matches the term.
	 */
	public function search( string $term ): array {
		$term = trim( wp_strip_all_tags( $term ) );

		if ( strlen( $term ) < 2 ) {
			return array();
		}

		// a form for chosen products searches only them (and their variations), so they are never pushed out by others
		$include = null;

		if ( QuickOrderSettingsSection::PRODUCT_SCOPE_PRODUCTS === $this->getProductScope() ) {
			$include = $this->getScopeProductIdsWithVariations();

			if ( ! $include ) {
				return array();
			}
		}

		$ids = WC_Data_Store::load( 'product' )->search_products( $term, '', true, false, self::SEARCH_LIMIT * 3, $include );

		// what matched: a product, or a variation found by its own SKU (not by its product's name or SKU), which
		// is a result of its own that opens with that variation chosen
		$matches = array();
		$order   = 0;

		foreach ( array_filter( array_map( 'intval', $ids ) ) as $id ) {
			$product   = wc_get_product( $id );
			$variation = null;

			if ( ! $product ) {
				continue;
			}

			if ( $product->is_type( TierPricingTablePlugin::getSupportedVariationProductTypes() ) ) {
				$variation = $product;
				$product   = wc_get_product( $product->get_parent_id() );

				if ( ! $product ) {
					continue;
				}
			}

			$ownSku  = $variation && $this->matchesSku( $variation, $term ) && ! $this->matchesSku( $product, $term );
			$matched = $ownSku ? $variation : $product;
			$key     = $product->get_id() . ( $ownSku ? '-' . $variation->get_id() : '' );
			$score   = $this->getSearchScore( $matched, $product, $term );

			if ( isset( $matches[ $key ] ) ) {
				$matches[ $key ]['score'] = min( $matches[ $key ]['score'], $score );
				continue;
			}

			$matches[ $key ] = array(
				'product'   => $product,
				'variation' => $ownSku ? $variation->get_id() : 0,
				'score'     => $score,
				'order'     => $order ++,
			);
		}

		// WooCommerce's search returns the product of every matching variation too: a product listed through its
		// variations, that matches neither by name nor by SKU itself, is not listed again
		$listedVariations = array();

		foreach ( $matches as $match ) {
			if ( $match['variation'] ) {
				$listedVariations[ $match['product']->get_id() ] = true;
			}
		}

		$matches = array_filter( $matches, function ( $match ) use ( $listedVariations ) {
			return $match['variation'] || $match['score'] < 3 || empty( $listedVariations[ $match['product']->get_id() ] );
		} );

		// Exact SKU first (typing a SKU and pressing Enter adds that product), then names or SKUs that start with
		// the term, then the ones that contain it, then matches in the description. Ties keep the store's order.
		uasort( $matches, function ( $a, $b ) {
			return array( $a['score'], $a['order'] ) <=> array( $b['score'], $b['order'] );
		} );

		// Out-of-stock results (a store that shows them) come after the ones that can be ordered, a few at most, so they
		// never push those out; an exact SKU keeps its place first (Enter on it adds nothing, it says "Out of stock").
		$entries     = array();
		$products    = array();
		$variations  = array();
		$orderable   = 0;
		$outOfStock  = 0;
		$position    = 0;

		foreach ( $matches as $match ) {
			if ( $orderable >= self::SEARCH_LIMIT ) {
				break;
			}

			$productId = $match['product']->get_id();

			if ( ! array_key_exists( $productId, $products ) ) {
				$products[ $productId ] = $this->getEntry( $match['product'] );
			}

			$entry       = $products[ $productId ];
			$variationId = $match['variation'];

			if ( ! $entry ) {
				continue;
			}

			// a variation the form cannot order, or one too many of the same product: the product itself, once
			if ( $variationId ) {
				$variations[ $productId ] = $variations[ $productId ] ?? 0;

				if ( 'variable' !== $entry['type'] || ! $this->findEntryVariation( $entry, $variationId ) || $variations[ $productId ] >= self::SEARCH_VARIATIONS_PER_PRODUCT ) {
					$variationId = 0;
				} else {
					$variations[ $productId ] ++;
				}
			}

			$key = $productId . ( $variationId ? '-' . $variationId : '' );

			if ( isset( $entries[ $key ] ) ) {
				continue;
			}

			if ( $variationId ) {
				$entry['selected'] = $variationId;
			}

			$available = $this->isEntryAvailable( $entry );
			$exact     = 0 === $match['score'];

			if ( ! $available && ! $exact ) {
				if ( $outOfStock >= self::SEARCH_OUT_OF_STOCK_LIMIT ) {
					continue;
				}

				$outOfStock ++;
			} elseif ( $available ) {
				$orderable ++;
			}

			$entries[ $key ] = array(
				'entry' => $entry,
				'rank'  => array( $exact ? 0 : 1, $available ? 0 : 1, $position ++ ),
			);
		}

		uasort( $entries, function ( $a, $b ) {
			return $a['rank'] <=> $b['rank'];
		} );

		return array_slice( array_values( array_column( $entries, 'entry' ) ), 0, self::SEARCH_LIMIT );
	}

	/**
	 * Whether a result can be added: a product in stock, the variation it names in stock, or a variable product with an
	 * option in stock (entries without the flag predate it and can).
	 */
	protected function isEntryAvailable( array $entry ): bool {
		$available = function ( $item ) {
			return is_array( $item ) && false !== ( $item['available'] ?? true );
		};

		if ( 'variable' !== ( $entry['type'] ?? '' ) ) {
			return $available( $entry );
		}

		if ( ! empty( $entry['selected'] ) ) {
			return $available( $this->findEntryVariation( $entry, (int) $entry['selected'] ) );
		}

		return (bool) array_filter( $entry['variations'] ?? array(), $available );
	}

	protected function findEntryVariation( array $entry, int $variationId ): ?array {
		foreach ( $entry['variations'] ?? array() as $item ) {
			if ( (int) $item['id'] === $variationId ) {
				return $item;
			}
		}

		return null;
	}

	protected function matchesSku( WC_Product $product, string $term ): bool {
		$sku = (string) $product->get_sku();

		return '' !== $sku && false !== stripos( $sku, $term );
	}

	protected function getSearchScore( WC_Product $matched, WC_Product $product, string $term ): int {
		if ( 0 === strcasecmp( (string) $matched->get_sku(), $term ) ) {
			return 0;
		}

		$name = $product->get_name();

		if ( 0 === stripos( $name, $term ) || 0 === stripos( (string) $matched->get_sku(), $term ) ) {
			return 1;
		}

		if ( false !== stripos( $name, $term ) || $this->matchesSku( $matched, $term ) ) {
			return 2;
		}

		return 3;
	}

	/**
	 * Entries for exact SKUs (a pasted list) or ids (a saved order), keyed by the SKU or id they were asked for.
	 *
	 * @param  string[]  $skus
	 * @param  int[]  $ids
	 */
	public function lookup( array $skus, array $ids ): array {
		$found = array();

		foreach ( array_slice( array_unique( array_filter( array_map( 'trim', $skus ) ) ), 0, 500 ) as $sku ) {
			$productId = wc_get_product_id_by_sku( $sku );
			$entry     = $productId ? $this->getEntryFor( $productId ) : null;

			if ( $entry ) {
				$found[ 'sku:' . strtolower( $sku ) ] = $entry;
			}
		}

		foreach ( array_slice( array_unique( array_filter( array_map( 'intval', $ids ) ) ), 0, 200 ) as $id ) {
			$entry = $this->getEntryFor( $id );

			if ( $entry ) {
				$found[ 'id:' . $id ] = $entry;
			}
		}

		return $found;
	}

	/**
	 * One page of the order sheet: every product the form covers, in the shop's order.
	 */
	/**
	 * One page of the order sheet: as many products as the page size, read on past the ones the form does not list
	 * (out of stock, no price, not for sale) so the page is full while products are left. "next" is where the next
	 * page starts in the product list; without it, a page number counts whole pages.
	 */
	public function sheet( int $page, ?int $offset = null ): array {
		$size    = $this->getSheetPageSize();
		$offset  = null !== $offset ? max( 0, $offset ) : max( 0, $page - 1 ) * $size;
		$batch   = $size + 1;
		$entries = array();
		$listed  = array();
		$hasMore = false;

		// a few reads at most: a store whose products are mostly unlistable gets a shorter page and "Load more"
		for ( $read = 0; $read < 10; $read ++ ) {
			$ids = $this->findProducts( apply_filters( 'tiered_pricing_table/quick_order/sheet_query', $this->getSheetQuery( $batch, $offset ) ) );

			foreach ( $ids as $id ) {
				// the page is full and a product is left: the next page starts with it
				if ( count( $entries ) >= $size ) {
					$hasMore = true;
					break 2;
				}

				$offset ++;

				$entry = $this->getEntryFor( (int) $id );

				if ( ! $entry ) {
					continue;
				}

				// A filtered query may still return variations, which map to their product: list it once.
				$entryId = (int) ( $entry['id'] ?? 0 );

				if ( $entryId && isset( $listed[ $entryId ] ) ) {
					continue;
				}

				$listed[ $entryId ] = true;
				$entries[]          = $entry;
			}

			// the products ran out
			if ( count( $ids ) < $batch ) {
				$hasMore = false;
				break;
			}

			$hasMore = true; // more may follow: read on, or after the last read let "Load more" go on
		}

		return array(
			'entries' => $entries,
			'hasMore' => $hasMore,
			'next'    => $offset,
		);
	}

	/**
	 * The order sheet's product query: the products the form covers, in the shop's order. Variations are offered
	 * through their product, so it asks for products only, each one once.
	 */
	protected function getSheetQuery( int $limit, int $offset ): array {
		$types = array_diff(
			array_merge( TierPricingTablePlugin::getSupportedSimpleProductTypes(), TierPricingTablePlugin::getSupportedVariableProductTypes() ),
			TierPricingTablePlugin::getSupportedVariationProductTypes()
		);

		$args = array(
			'status'     => 'publish',
			'visibility' => 'catalog',
			'type'       => array_values( $types ),
			'limit'      => $limit,
			'offset'     => $offset,
			// by name (also the tie-break for the shop order); SKU and price orders are added in findProducts()
			'orderby'    => 'default' === $this->getSheetOrder() ? array( 'menu_order' => 'ASC', 'title' => 'ASC' ) : array( 'title' => 'ASC' ),
			'return'     => 'ids',
		);

		$scope = $this->getProductScope();

		if ( QuickOrderSettingsSection::PRODUCT_SCOPE_PRODUCTS === $scope ) {
			// no product chosen yet: an empty sheet, never every product; a chosen variation is listed through its
			// product (the sheet asks for products only)
			$args['include'] = $this->getChosenProductIds() ?: array( 0 );
		} elseif ( QuickOrderSettingsSection::PRODUCT_SCOPE_CATEGORIES === $scope ) {
			$slugs = $this->getScopeCategorySlugs();

			if ( $slugs ) {
				$args['category'] = $slugs;
			}
		}

		return $args;
	}

	/**
	 * The first few entries of the order sheet (the settings preview's sample lines).
	 *
	 * @return array[]
	 */
	public function getSampleEntries( int $count ): array {
		$ids = $this->findProducts( apply_filters( 'tiered_pricing_table/quick_order/sheet_query', $this->getSheetQuery( max( 1, $count ), 0 ) ) );

		return array_values( array_filter( array_map( function ( $id ) {
			return $this->getEntryFor( (int) $id );
		}, (array) $ids ) ) );
	}

	/**
	 * The product ids of a sheet query, in the sheet's order. The SKU and price orders come from WooCommerce:
	 * its product query is told to sort by the SKU, and its own catalog price sorting (the product lookup table)
	 * is added for this one query.
	 *
	 * @return int[]
	 */
	protected function findProducts( array $args ): array {
		$order = $this->getSheetOrder();
		$query = 'price' === $order && function_exists( 'WC' ) && WC()->query ? WC()->query : null;

		$bySku = function ( $wpQueryArgs ) {
			// products without a SKU stay in the list, first
			$wpQueryArgs['meta_query'][] = array(
				'relation'   => 'OR',
				'tpt_qo_sku' => array(
					'key'     => '_sku',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => '_sku',
					'compare' => 'NOT EXISTS',
				),
			);
			$wpQueryArgs['orderby']      = array( 'tpt_qo_sku' => 'ASC', 'title' => 'ASC' );

			return $wpQueryArgs;
		};

		if ( 'sku' === $order ) {
			add_filter( 'woocommerce_product_data_store_cpt_get_products_query', $bySku );
		}

		if ( $query ) {
			$query->get_catalog_ordering_args( 'price', 'ASC' );
		}

		$ids = wc_get_products( $args );

		if ( $query ) {
			$query->remove_ordering_args();
		}

		if ( 'sku' === $order ) {
			remove_filter( 'woocommerce_product_data_store_cpt_get_products_query', $bySku );
		}

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Which products the form covers (all, categories, chosen products).
	 */
	protected function getProductScope(): string {
		return QuickOrderSettingsSection::getProductScope();
	}

	protected function getSheetPageSize(): int {
		return QuickOrderSettingsSection::getSheetPageSize();
	}

	protected function getSheetOrder(): string {
		return QuickOrderSettingsSection::getSheetOrder();
	}

	public function getEntryFor( int $productId ): ?array {
		$product = wc_get_product( $productId );

		if ( ! $product ) {
			return null;
		}

		// A variation is offered through its product, with that variation chosen.
		if ( $product->is_type( TierPricingTablePlugin::getSupportedVariationProductTypes() ) ) {
			// a variation the form does not cover (not chosen while others of its product are) is not offered
			if ( ! $this->isVariationInScope( $product->get_id(), $product->get_parent_id() ) ) {
				return null;
			}

			$parent = wc_get_product( $product->get_parent_id() );
			$entry  = $parent ? $this->getEntry( $parent ) : null;

			if ( $entry && 'variable' === $entry['type'] ) {
				$entry['selected'] = $product->get_id();
			}

			return $entry;
		}

		return $this->getEntry( $product );
	}

	/**
	 * A product as the form offers it: a simple product is one orderable item; a variable product carries its
	 * orderable variations.
	 */
	public function getEntry( WC_Product $product ): ?array {

		if ( ! $this->isListable( $product ) ) {
			return null;
		}

		if ( $product->is_type( TierPricingTablePlugin::getSupportedVariableProductTypes() ) ) {
			$variations = array();

			// the variations the form covers (all of them, or the chosen ones), before the limit
			$children = array_values( array_filter( array_map( 'intval', $product->get_children() ), function ( $variationId ) use ( $product ) {
				return $this->isVariationInScope( $variationId, $product->get_id() );
			} ) );

			foreach ( array_slice( $children, 0, self::VARIATIONS_LIMIT ) as $variationId ) {
				$variation = wc_get_product( $variationId );
				$item      = $variation ? $this->getItem( $variation ) : null;

				if ( $item ) {
					$variations[] = $item;
				}
			}

			if ( empty( $variations ) ) {
				return null;
			}

			return array(
				'type'       => 'variable',
				'id'         => $product->get_id(),
				'name'       => $product->get_name(),
				'sku'        => (string) $product->get_sku(),
				'url'        => $product->get_permalink(),
				'image'      => $this->getImage( $product ),
				'priceHtml'  => $product->get_price_html(),
				'variations' => $variations,
				'selected'   => null,
			);
		}

		if ( ! $product->is_type( TierPricingTablePlugin::getSupportedSimpleProductTypes() ) ) {
			return null;
		}

		$item = $this->getItem( $product );

		if ( ! $item ) {
			return null;
		}

		$item['type']      = 'simple';
		$item['priceHtml'] = $product->get_price_html();

		return $item;
	}

	/**
	 * One orderable product or variation: its display prices for this customer at every tier, and its limits. An
	 * out-of-stock one the store shows is an item too, marked not available (listed greyed out, never ordered).
	 */
	public function getItem( WC_Product $product ): ?array {

		$available = $this->isOrderable( $product );

		if ( ! $available && ! $this->isShownOutOfStock( $product ) ) {
			return null;
		}

		$id          = $product->get_id();
		$isVariation = $product->is_type( TierPricingTablePlugin::getSupportedVariationProductTypes() );
		$pricingRule = PriceManager::getPricingRule( $id );

		$basePrice    = (float) wc_get_price_to_display( $product );
		$regularPrice = (float) wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) );

		$tiers = array();

		foreach ( array_keys( $pricingRule->getRules() ) as $quantity ) {
			$tierPrice = $pricingRule->getTierPrice( (int) $quantity, true, 'shop' );

			if ( false !== $tierPrice && is_numeric( $tierPrice ) && (int) $quantity > 1 ) {
				$tiers[] = array( (int) $quantity, (float) $tierPrice );
			}
		}

		usort( $tiers, function ( $a, $b ) {
			return $a[0] <=> $b[0];
		} );

		list( $min, $max, $step ) = $this->getQuantityLimits( $product, $pricingRule );

		$countKey = $this->getCountKey( $product, $pricingRule );

		$item = array(
			'id'         => $id,
			'parentId'   => $isVariation ? $product->get_parent_id() : 0,
			'name'       => $isVariation ? get_the_title( $product->get_parent_id() ) : $product->get_name(),
			'attributes' => $isVariation ? wp_strip_all_tags( wc_get_formatted_variation( $product, true, false, false ) ) : '',
			'sku'        => (string) $product->get_sku(),
			'url'        => $product->get_permalink(),
			'image'      => $this->getImage( $product ),
			'stock'      => wp_strip_all_tags( wc_get_stock_html( $product ) ),
			'available'  => $available,
			'min'        => $min,
			'max'        => $max,
			'step'       => $step,
			'prices'     => array(
				'regular' => $regularPrice > $basePrice ? $regularPrice : $basePrice,
				'base'    => $basePrice,
				'tiers'   => $tiers,
			),
			'countKey'   => $countKey,
			'inCart'     => $this->getCartQuantity( $countKey ),
			'minimums'   => $this->getMinimums()->forItem( $product, $pricingRule ),
		);

		// the product cards of the grid show a larger image
		if ( QuickOrderSettingsSection::isGridLayout() ) {
			$item['imageLarge'] = $this->getImage( $product, 'woocommerce_thumbnail' );
		}

		return apply_filters( 'tiered_pricing_table/quick_order/item', $item, $product );
	}

	/* --- adding to the cart ---------------------------------------------------------------------- */

	/**
	 * Adds each line through the same validation as an add to cart button, so every rule of the store applies
	 * (minimums, steps, maximums, stock, visibility). Lines that fail keep their WooCommerce message.
	 *
	 * @param  array<int, array{id: int, qty: int}>  $lines
	 */
	public function addToCart( array $lines ): array {
		$added  = array();
		$failed = array();

		// Notices from the store's own pages stay; the ones these adds raise are read per line.
		$earlierNotices = function_exists( 'wc_get_notices' ) ? wc_get_notices() : array();
		wc_clear_notices();

		foreach ( array_slice( $lines, 0, 500 ) as $line ) {
			$id       = absint( $line['id'] ?? 0 );
			$quantity = (int) ( $line['qty'] ?? 0 );

			if ( ! $id || $quantity < 1 ) {
				continue;
			}

			$message = $this->addLine( $id, $quantity );

			if ( null === $message ) {
				$added[] = array( 'id' => $id, 'qty' => $quantity );
			} else {
				$failed[] = array( 'id' => $id, 'qty' => $quantity, 'message' => $message );
			}

			wc_clear_notices();
		}

		if ( $earlierNotices ) {
			wc_set_notices( $earlierNotices );
		}

		// what the cart holds now towards the minimums of the lines left in the form
		$parentIds = array();

		foreach ( $added as $line ) {
			$product = wc_get_product( $line['id'] );

			if ( $product && $product->get_parent_id() ) {
				$parentIds[] = (int) $product->get_parent_id();
			}
		}

		return array(
			'added'     => $added,
			'failed'    => $failed,
			'cartCount' => WC()->cart ? WC()->cart->get_cart_contents_count() : 0,
			'minimums'  => (object) $this->getMinimums()->getCartTotals( $parentIds ),
		);
	}

	public function getMinimums(): QuickOrderMinimums {
		if ( ! $this->minimums ) {
			$this->minimums = new QuickOrderMinimums();
		}

		return $this->minimums;
	}

	/**
	 * Adds one line to the cart.
	 *
	 * @return string|null null when the line is in the cart, the reason it is not otherwise
	 */
	protected function addLine( int $id, int $quantity ): ?string {
		$product = wc_get_product( $id );

		if ( ! $product || ! $this->isOrderable( $product ) ) {
			return __( 'This product is not available.', 'tier-pricing-table' );
		}

		$productId   = $id;
		$variationId = 0;
		$attributes  = array();

		if ( $product->is_type( TierPricingTablePlugin::getSupportedVariationProductTypes() ) ) {
			$productId   = $product->get_parent_id();
			$variationId = $id;
			$attributes  = $product->get_variation_attributes();

			// "Any size" variations need the customer's choice: that happens on the product page.
			if ( in_array( '', array_map( 'strval', $attributes ), true ) ) {
				return __( 'Choose the options of this product on its page.', 'tier-pricing-table' );
			}
		}

		$passed = apply_filters( 'woocommerce_add_to_cart_validation', true, $productId, $quantity, $variationId, $attributes );

		if ( $passed && false !== WC()->cart->add_to_cart( $productId, $quantity, $variationId, $attributes ) ) {
			return null;
		}

		$errors = array_map( function ( $notice ) {
			return html_entity_decode( wp_strip_all_tags( is_array( $notice ) ? ( $notice['notice'] ?? '' ) : (string) $notice ), ENT_QUOTES, 'UTF-8' );
		}, wc_get_notices( 'error' ) );

		$errors = array_values( array_filter( array_map( 'trim', $errors ) ) );

		return $errors ? implode( ' ', $errors ) : __( 'This product could not be added to the cart.', 'tier-pricing-table' );
	}

	/* --- checks ----------------------------------------------------------------------------------- */

	/**
	 * A product (or a variable product) the form may list: published, visible to this customer, in scope.
	 */
	public function isListable( WC_Product $product ): bool {

		if ( 'publish' !== $product->get_status() || ! $product->is_visible() ) {
			return false;
		}

		$supported = array_merge( TierPricingTablePlugin::getSupportedSimpleProductTypes(), TierPricingTablePlugin::getSupportedVariableProductTypes() );

		if ( ! $product->is_type( $supported ) ) {
			return false;
		}

		// a product whose price is hidden from guests
		if ( GuestScope::hidesPriceFor( $product ) ) {
			return false;
		}

		return $this->isInScope( $product->get_id() );
	}

	/**
	 * An item the form may price and add: a listable simple product, or an enabled variation of a listable one.
	 */
	public function isOrderable( WC_Product $product ): bool {
		return $this->isOfferable( $product ) && $product->is_in_stock();
	}

	/**
	 * An item out of stock that the form still lists (greyed out), because the store shows out-of-stock products.
	 */
	public function isShownOutOfStock( WC_Product $product ): bool {
		return QuickOrderSettingsSection::showsOutOfStock() && ! $product->is_in_stock() && $this->isOfferable( $product );
	}

	/**
	 * Everything an orderable item needs but stock: listable (a variation: of a listable product, visible and in the
	 * form's scope), for sale and with a price.
	 */
	protected function isOfferable( WC_Product $product ): bool {

		if ( $product->is_type( TierPricingTablePlugin::getSupportedVariationProductTypes() ) ) {
			$parent = wc_get_product( $product->get_parent_id() );

			if ( ! $parent || ! $this->isListable( $parent ) || ! $product->variation_is_visible() || ! $this->isVariationInScope( $product->get_id(), $parent->get_id() ) ) {
				return false;
			}
		} elseif ( ! $this->isListable( $product ) ) {
			return false;
		}

		return $product->is_purchasable() && '' !== (string) $product->get_price();
	}

	public function isInScope( int $productId ): bool {
		$scope = $this->getProductScope();

		// chosen products: only those, and the products of chosen variations (none chosen: none)
		if ( QuickOrderSettingsSection::PRODUCT_SCOPE_PRODUCTS === $scope ) {
			return in_array( $productId, $this->getChosenProductIds(), true );
		}

		$categories = $this->getScopeCategories();

		if ( empty( $categories ) ) {
			return true;
		}

		return (bool) array_intersect( wc_get_product_term_ids( $productId, 'product_cat' ), $categories );
	}

	/**
	 * What a form for chosen products searches: the chosen products with all their variations, and the chosen
	 * variations with their products (a variation is found by its own SKU, a product by its name).
	 *
	 * @return int[]
	 */
	protected function getScopeProductIdsWithVariations(): array {
		$chosen = $this->getChosen();

		if ( ! $chosen['products'] && ! $chosen['variations'] ) {
			return array();
		}

		// every variation of the chosen products in one query (not one product load per chosen product)
		$variations = $chosen['products'] ? get_posts( array(
			'post_type'        => 'product_variation',
			'post_status'      => array( 'publish', 'private' ),
			'post_parent__in'  => $chosen['products'],
			'fields'           => 'ids',
			'posts_per_page'   => -1,
			'no_found_rows'    => true,
		) ) : array();

		return array_values( array_unique( array_merge(
			$this->getChosenProductIds(),
			array_map( 'intval', $variations ),
			array_merge( array(), ...array_values( $chosen['variations'] ) )
		) ) );
	}

	/**
	 * The products a form for chosen products lists: the chosen products and the products of chosen variations.
	 *
	 * @return int[]
	 */
	protected function getChosenProductIds(): array {
		$chosen = $this->getChosen();

		return array_values( array_unique( array_merge( $chosen['products'], array_keys( $chosen['variations'] ) ) ) );
	}

	/**
	 * Whether the form covers a variation: every variation of a product it covers, unless it is a form for chosen
	 * products where only some variations of that product were chosen (and not the product itself).
	 */
	public function isVariationInScope( int $variationId, int $parentId ): bool {
		if ( QuickOrderSettingsSection::PRODUCT_SCOPE_PRODUCTS !== $this->getProductScope() ) {
			return true;
		}

		$chosen = $this->getChosen();

		if ( in_array( $parentId, $chosen['products'], true ) ) {
			return true;
		}

		return in_array( $variationId, $chosen['variations'][ $parentId ] ?? array(), true );
	}

	/**
	 * The chosen list split into products and variations (by product), read once per list: forms with other lists
	 * (several forms on one page) get their own.
	 *
	 * @return array{products: int[], variations: array<int, int[]>}
	 */
	protected function getChosen(): array {
		static $known = array();

		$ids = QuickOrderSettingsSection::getProducts();
		$key = implode( ',', $ids );

		if ( isset( $known[ $key ] ) ) {
			return $known[ $key ];
		}

		$chosen = array( 'products' => $ids, 'variations' => array() );

		if ( $ids ) {
			// the variations among the chosen ids, with their products, in one query
			$parents = get_posts( array(
				'post_type'        => 'product_variation',
				'post_status'      => array( 'publish', 'private' ),
				'post__in'         => $ids,
				'fields'           => 'id=>parent',
				'posts_per_page'   => -1,
				'no_found_rows'    => true,
			) );

			// WordPress answers "id=>parent" as a map of ids to parent ids
			foreach ( (array) $parents as $postId => $parent ) {
				$variationId = (int) ( is_object( $parent ) ? $parent->ID : $postId );
				$parentId    = (int) ( is_object( $parent ) ? $parent->post_parent : $parent );

				if ( $variationId && $parentId ) {
					$chosen['variations'][ $parentId ][] = $variationId;
				}
			}

			$variationIds       = array_merge( array(), ...array_values( $chosen['variations'] ) );
			$chosen['products'] = array_values( array_diff( $ids, $variationIds ) );
		}

		return $known[ $key ] = $chosen;
	}

	/**
	 * The form's categories with every child category.
	 *
	 * @return int[]
	 */
	public function getScopeCategories(): array {
		if ( null !== $this->scopeCategories ) {
			return $this->scopeCategories;
		}

		// the categories count only while the form is limited to categories
		$categories = QuickOrderSettingsSection::PRODUCT_SCOPE_CATEGORIES === $this->getProductScope() ? QuickOrderSettingsSection::getCategories() : array();

		foreach ( $categories as $categoryId ) {
			$children = get_term_children( $categoryId, 'product_cat' );

			if ( is_array( $children ) ) {
				$categories = array_merge( $categories, array_map( 'intval', $children ) );
			}
		}

		$this->scopeCategories = array_values( array_unique( $categories ) );

		return $this->scopeCategories;
	}

	protected function getScopeCategorySlugs(): array {
		$slugs = array();

		foreach ( $this->getScopeCategories() as $categoryId ) {
			$term = get_term( $categoryId, 'product_cat' );

			if ( $term && ! is_wp_error( $term ) ) {
				$slugs[] = $term->slug;
			}
		}

		return $slugs;
	}

	/* --- pricing helpers --------------------------------------------------------------------------- */

	/**
	 * Minimum, maximum (null for none) and step, from the pricing rule (product, variation, role or global rule)
	 * and from WooCommerce (stock, sold individually).
	 */
	protected function getQuantityLimits( WC_Product $product, PricingRule $pricingRule ): array {
		$step = max( 1, (int) ( $pricingRule->data['group_of_quantity'] ?? 1 ) );
		$min  = max( 1, (int) $pricingRule->getMinimum(), $step );
		$max  = (int) ( $pricingRule->data['maximum_quantity'] ?? 0 );

		$wooMax = $product->get_max_purchase_quantity();

		if ( $wooMax > 0 ) {
			$max = $max > 0 ? min( $max, $wooMax ) : $wooMax;
		}

		if ( $product->is_sold_individually() ) {
			$min  = 1;
			$step = 1;
			$max  = 1;
		}

		return array( $min, $max > 0 ? max( $max, $min ) : null, $step );
	}

	/**
	 * Lines with the same key count together towards a tier, as in the cart: variations of one product when the
	 * store sums variations, every product of a "mix and match" global rule, otherwise each item alone.
	 */
	protected function getCountKey( WC_Product $product, PricingRule $pricingRule ): string {

		if ( 'global-rules' === $pricingRule->provider && 'cross' === ( $pricingRule->providerData['applying_type'] ?? '' ) && ! empty( $pricingRule->providerData['rule_id'] ) ) {
			return 'rule-' . $pricingRule->providerData['rule_id'];
		}

		if ( $product->get_parent_id() && CalculationLogic::considerProductVariationAsOneProduct() ) {
			return 'product-' . $product->get_parent_id();
		}

		return 'item-' . $product->get_id();
	}

	protected function getCartQuantity( string $countKey ): int {

		if ( null === $this->cartQuantities ) {
			$this->cartQuantities = array();

			if ( function_exists( 'WC' ) && WC()->cart ) {
				foreach ( WC()->cart->get_cart_contents() as $cartItem ) {
					if ( empty( $cartItem['data'] ) || ! $cartItem['data'] instanceof WC_Product || GiftLines::isGift( $cartItem ) ) {
						continue;
					}

					$key = $this->getCountKey( $cartItem['data'], PriceManager::getPricingRule( $cartItem['data']->get_id() ) );

					$this->cartQuantities[ $key ] = ( $this->cartQuantities[ $key ] ?? 0 ) + (int) $cartItem['quantity'];
				}
			}
		}

		return $this->cartQuantities[ $countKey ] ?? 0;
	}

	protected function getImage( WC_Product $product, string $size = 'woocommerce_gallery_thumbnail' ): string {
		$imageId = $product->get_image_id();

		if ( ! $imageId && $product->get_parent_id() ) {
			$parent  = wc_get_product( $product->get_parent_id() );
			$imageId = $parent ? $parent->get_image_id() : 0;
		}

		$url = $imageId ? wp_get_attachment_image_url( $imageId, $size ) : '';

		return $url ? $url : wc_placeholder_img_src( $size );
	}
}
