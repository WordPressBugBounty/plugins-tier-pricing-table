<?php namespace TierPricingTable\Addons\NonLoggedInUsers\Visibility;

use TierPricingTable\TierPricingTablePlugin;
use WC_Product;
use WP_Query;

/**
 * Applies the visibility rules on the storefront: hidden products leave every product list, related
 * and upsell lists, menus and the sitemap, cannot be bought, and their pages redirect or 404; hidden
 * categories leave category lists, menus and their archives. Shop managers always see everything.
 */
class ProductVisibilityService {

	/** @var int[]|null */
	protected $hiddenProducts = null;

	/** @var int[]|null */
	protected $hiddenCategories = null;

	/** @var array<int, array>|null */
	protected $groupedPrices = null;

	protected bool $collecting = false;

	public function __construct() {
		add_action( 'save_post_product', array( VisibilityMeta::class, 'bumpVersion' ) );
		add_action( 'woocommerce_update_product', array( VisibilityMeta::class, 'bumpVersion' ) );
		add_action( 'set_object_terms', array( $this, 'onTermsSet' ), 10, 4 );
		add_action( 'delete_product_cat', array( VisibilityMeta::class, 'bumpVersion' ) );

		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		add_action( 'pre_get_posts', array( $this, 'filterQuery' ) );
		add_filter( 'woocommerce_rest_product_object_query', array( $this, 'filterRestQuery' ), 10, 2 );
		add_filter( 'woocommerce_related_products', array( $this, 'filterIds' ) );
		// WooCommerce sets post__in from this list on shop pages, and WordPress then ignores post__not_in
		add_filter( 'loop_shop_post_in', array( $this, 'filterPostIn' ) );
		add_filter( 'woocommerce_product_get_upsell_ids', array( $this, 'filterIds' ) );
		add_filter( 'woocommerce_product_get_cross_sell_ids', array( $this, 'filterIds' ) );
		add_filter( 'woocommerce_product_is_visible', array( $this, 'filterIsVisible' ), 10, 2 );
		add_filter( 'tiered_pricing_table/product/can_view', array( $this, 'filterCanView' ), 10, 3 );
		add_filter( 'woocommerce_is_purchasable', array( $this, 'filterIsPurchasable' ), 10, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validateAddToCart' ), 10, 2 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'checkCartItems' ) );
		add_filter( 'terms_clauses', array( $this, 'filterTermsClauses' ), 10, 3 );
		add_filter( 'rest_pre_dispatch', array( $this, 'guardStoreApi' ), 10, 3 );
		// after WordPress picked the route: the slug the Store API looks up, and a product added to the cart
		add_filter( 'rest_request_before_callbacks', array( $this, 'guardStoreApiRequest' ), 10, 3 );
		add_filter( 'woocommerce_get_breadcrumb', array( $this, 'filterBreadcrumb' ) );
		add_filter( 'term_links-product_cat', array( $this, 'filterTermLinks' ) );
		add_action( 'woocommerce_product_meta_start', array( $this, 'bufferProductMeta' ) );
		add_action( 'woocommerce_product_meta_end', array( $this, 'flushProductMeta' ) );
		add_filter( 'wp_get_nav_menu_items', array( $this, 'filterMenuItems' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'filterSitemapQuery' ), 10, 2 );
		add_action( 'template_redirect', array( $this, 'guardSingleViews' ), 5 );

		// WordPress's own ways to a product: oEmbed, the redirect from /?p=<id> or a guessed address, reviews and the
		// comments feed, and WooCommerce's variation request
		add_filter( 'oembed_request_post_id', array( $this, 'filterOembedPostId' ) );
		add_filter( 'redirect_canonical', array( $this, 'filterCanonicalRedirect' ) );
		add_filter( 'comments_clauses', array( $this, 'filterCommentsClauses' ) );
		add_filter( 'comment_feed_where', array( $this, 'filterCommentFeedWhere' ) );
		add_filter( 'woocommerce_available_variation', array( $this, 'filterAvailableVariation' ), 10, 2 );

		// a grouped product lists only the products the visitor may see: its rows, its price range and its products in
		// the Store API (WooCommerce only checks that a product of the group is published). Stored data and the
		// product editor read the group's products unfiltered ("edit").
		add_filter( 'woocommerce_product_get_children', array( $this, 'filterGroupedChildren' ), 10, 2 );
		// ... and its price in the price filters, the price sort and the price filter's range: WooCommerce reads one range
		// per grouped product, over all its products, from its lookup table. The visitor gets the range of the products
		// they see; the stored range stays for those who see them all.
		add_filter( 'posts_clauses', array( $this, 'filterGroupedPriceClauses' ), 9999, 2 );
		// the group's own price (the Store API's prices) is the lowest stored one, of all its products too
		add_filter( 'woocommerce_product_get_price', array( $this, 'filterGroupedPrice' ), 10, 2 );
		add_filter( 'woocommerce_price_filter_sql', array( $this, 'filterGroupedPriceRange' ) );
		add_filter( 'woocommerce_pre_product_filter_data', array( $this, 'watchGroupedPriceRange' ), 10, 2 );
		// the address WooCommerce sends back when a product cannot be added to the cart (wc-ajax add_to_cart)
		add_filter( 'woocommerce_cart_redirect_after_error', array( $this, 'filterAddToCartErrorUrl' ), 10, 2 );
	}

	/* --- who is looking ------------------------------------------------------------------------ */

	public static function isExempt(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	public static function isGuest(): bool {
		return ! is_user_logged_in();
	}

	/**
	 * @return string[]
	 */
	public static function getRoles(): array {
		return self::isGuest() ? array() : array_values( array_map( 'strval', TierPricingTablePlugin::getCurrentUserRoles() ) );
	}

	public static function isProductVisibleFor( int $productId, array $roles, bool $isGuest ): bool {
		return VisibilityRule::isProductVisible(
			VisibilityMeta::getProductRule( $productId ),
			VisibilityMeta::getProductCategoryRules( $productId ),
			$roles,
			$isGuest
		);
	}

	public function isProductHidden( int $productId ): bool {
		return in_array( $productId, $this->getHiddenProducts(), true );
	}

	public function isCategoryHidden( int $termId ): bool {
		return in_array( $termId, $this->getHiddenCategories(), true );
	}

	/* --- the hidden sets (cached per visitor kind) --------------------------------------------- */

	/**
	 * @return int[]
	 */
	public function getHiddenProducts(): array {
		if ( null !== $this->hiddenProducts ) {
			return $this->hiddenProducts;
		}

		if ( self::isExempt() ) {
			return $this->hiddenProducts = array();
		}

		$this->hiddenProducts = $this->remember( 'products', function () {
			return self::collectHiddenProducts( self::getRoles(), self::isGuest() );
		} );

		return $this->hiddenProducts;
	}

	/**
	 * @return int[]
	 */
	public function getHiddenCategories(): array {
		if ( null !== $this->hiddenCategories ) {
			return $this->hiddenCategories;
		}

		if ( self::isExempt() ) {
			return $this->hiddenCategories = array();
		}

		$this->hiddenCategories = $this->remember( 'categories', function () {
			return self::collectHiddenCategories( self::getRoles(), self::isGuest() );
		} );

		return $this->hiddenCategories;
	}

	/**
	 * @param  bool  $ids  The result is a list of IDs (kept as unique integers); otherwise it is stored as it is.
	 */
	protected function remember( string $what, callable $compute, bool $ids = true ): array {
		$key   = 'tpt_visibility_' . $what . '_' . md5( VisibilityMeta::getVersion() . '|' . implode( ',', self::getRoles() ) . '|' . ( self::isGuest() ? 'guest' : 'user' ) );
		$value = get_transient( $key );

		if ( ! is_array( $value ) ) {
			// WooCommerce builds its filter queries (the Store API's price range and counts) with posts_pre_query
			// short-circuited to take their SQL, and the list is first asked for inside one when a visitor's first
			// request is the price filter: its own queries must run, or an empty list would be cached
			$shortCircuited = remove_filter( 'posts_pre_query', '__return_empty_array' );

			$this->collecting = true;
			$value            = (array) $compute();
			$value            = $ids ? array_values( array_unique( array_map( 'intval', $value ) ) ) : $value;
			$this->collecting = false;

			if ( $shortCircuited ) {
				add_filter( 'posts_pre_query', '__return_empty_array' );
			}

			set_transient( $key, $value, 12 * HOUR_IN_SECONDS );
		}

		return $value;
	}

	/**
	 * The price range the visitor may see of each grouped product with a product hidden from them.
	 *
	 * @return array<int, array> grouped product ID => [ lowest, highest ] price of the products of it the visitor sees
	 *                           (two nulls when they see none with a price)
	 */
	public function getGroupedPrices(): array {
		if ( null !== $this->groupedPrices ) {
			return $this->groupedPrices;
		}

		$hidden = $this->getHiddenProducts();

		if ( ! $hidden ) {
			return $this->groupedPrices = array();
		}

		$this->groupedPrices = $this->remember( 'grouped', function () use ( $hidden ) {
			return self::collectGroupedPrices( $hidden );
		}, false );

		return $this->groupedPrices;
	}

	/**
	 * The range of each grouped product with one of these products, as WooCommerce works it out when it saves the group
	 * (the lowest and highest price of its products, a product without a price or priced 0 left out), over its products
	 * that are not hidden. Three queries: the grouped products, their products, and the prices of the products left.
	 *
	 * @param  int[]  $hidden
	 *
	 * @return array<int, array>
	 */
	public static function collectGroupedPrices( array $hidden ): array {
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the grouped products, once per cached list
		$groups = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'tpt_visibility' => true,
			'tax_query'      => array(
				array(
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => 'grouped',
				),
			),
		) );
		// phpcs:enable

		if ( ! $groups ) {
			return array();
		}

		update_meta_cache( 'post', array_map( 'intval', $groups ) );

		$visible = array();

		foreach ( $groups as $groupId ) {
			$children = array_filter( array_map( 'intval', (array) get_post_meta( (int) $groupId, '_children', true ) ) );

			if ( array_intersect( $children, $hidden ) ) {
				$visible[ (int) $groupId ] = array_values( array_diff( $children, $hidden ) );
			}
		}

		$children = $visible ? array_values( array_unique( array_merge( ...array_values( $visible ) ) ) ) : array();

		if ( $children ) {
			update_meta_cache( 'post', $children );
		}

		$prices = array();

		foreach ( $visible as $groupId => $groupChildren ) {
			$childPrices = array();

			foreach ( $groupChildren as $childId ) {
				$price = get_post_meta( $childId, '_price', true );

				if ( is_numeric( $price ) && 0.0 !== (float) $price ) {
					$childPrices[] = (float) $price;
				}
			}

			$prices[ $groupId ] = $childPrices ? array( min( $childPrices ), max( $childPrices ) ) : array( null, null );
		}

		return $prices;
	}

	/**
	 * @return int[] restricted categories a visitor with these roles may not see, with their child categories
	 */
	public static function collectHiddenCategories( array $roles, bool $isGuest ): array {
		$hidden = array();

		foreach ( VisibilityMeta::getRestrictedCategoryIds() as $termId ) {
			if ( ! VisibilityRule::canSee( VisibilityMeta::getCategoryRule( $termId ), $roles, $isGuest ) ) {
				$hidden[] = $termId;

				foreach ( get_term_children( $termId, 'product_cat' ) as $child ) {
					$hidden[] = (int) $child;
				}
			}
		}

		return $hidden;
	}

	/**
	 * @return int[] products a visitor with these roles may not see (not cached; the storefront uses getHiddenProducts())
	 */
	public static function collectHiddenProducts( array $roles, bool $isGuest ): array {
		$hidden = array();

		foreach ( self::findProductsWithOwnRule() as $productId ) {
			if ( ! VisibilityRule::canSee( VisibilityMeta::getProductRule( $productId ), $roles, $isGuest ) ) {
				$hidden[] = $productId;
			}
		}

		// products in a hidden category that follow the category rules
		foreach ( self::findProductsFollowingCategories( self::collectHiddenCategories( $roles, $isGuest ) ) as $productId ) {
			$hidden[] = $productId;
		}

		return $hidden;
	}

	/**
	 * @return int[] every product that is hidden from somebody: an own rule, or a restricting category it follows
	 */
	public static function collectRestrictedProducts(): array {
		return array_values( array_unique( array_merge(
			self::findProductsWithOwnRule(),
			self::findProductsFollowingCategories( VisibilityMeta::getRestrictedCategoryIds() )
		) ) );
	}

	/**
	 * @return int[] products with a restricting rule of their own
	 */
	protected static function findProductsWithOwnRule(): array {
		$ids = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'tpt_visibility' => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => VisibilityMeta::PRODUCT_MODE,
					'value'   => array( VisibilityRule::MODE_INCLUDE, VisibilityRule::MODE_EXCLUDE ),
					'compare' => 'IN',
				),
			),
		) );

		return array_map( 'intval', $ids );
	}

	/**
	 * @param  int[]  $categoryIds
	 *
	 * @return int[] products in these categories (or their children) that have no rule of their own
	 */
	protected static function findProductsFollowingCategories( array $categoryIds ): array {
		if ( ! $categoryIds ) {
			return array();
		}

		$ids = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'tpt_visibility' => true,
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy'         => 'product_cat',
					'field'            => 'term_id',
					'terms'            => array_map( 'intval', $categoryIds ),
					'include_children' => true,
				),
			),
		) );

		$following = array();

		foreach ( $ids as $productId ) {
			if ( VisibilityRule::MODE_INHERIT === VisibilityMeta::getProductRule( (int) $productId )['mode'] ) {
				$following[] = (int) $productId;
			}
		}

		return $following;
	}

	/* --- lists ------------------------------------------------------------------------------- */

	public function filterQuery( WP_Query $query ) {
		if ( $this->collecting || $query->get( 'tpt_visibility' ) || is_admin() ) {
			return;
		}

		$postType = $query->get( 'post_type' );
		$types    = array_filter( (array) $postType );
		// a query for variations only (the Store API's ?type=variation&parent=) leaves out those of hidden products too
		$isProduct = (bool) array_intersect( array( 'product', 'product_variation' ), $types );
		$isBroad   = $query->is_main_query() && ( $query->is_search() || $query->is_post_type_archive( 'product' ) || $query->is_tax( get_object_taxonomies( 'product' ) ) );

		if ( ! $isProduct && ! $isBroad ) {
			return;
		}

		// a hidden product's own page is handled on template_redirect (login page or not-found page)
		if ( $query->is_main_query() && $query->is_singular() ) {
			return;
		}

		$hidden = $this->getHiddenProducts();

		if ( ! $hidden ) {
			return;
		}

		foreach ( $this->excludeHidden( $query->query_vars, $hidden ) as $key => $value ) {
			$query->set( $key, $value );
		}
	}

	public function filterRestQuery( array $args, $request ): array {
		$hidden = $this->getHiddenProducts();

		return $hidden ? array_merge( $args, $this->excludeHidden( $args, $hidden ) ) : $args;
	}

	/**
	 * The query variables that keep hidden products, and the variations of hidden products, out of a query.
	 * WordPress ignores post__not_in when the query names its posts (p, post__in: "include=" in the REST APIs),
	 * so hidden products are also taken out of those lists.
	 *
	 * @param  array  $vars  The query's variables.
	 * @param  int[]  $hidden
	 *
	 * @return array The variables to set.
	 */
	protected function excludeHidden( array $vars, array $hidden ): array {
		$set = array(
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- hidden products must stay out of the query
			'post__not_in'        => array_values( array_unique( array_merge( array_map( 'intval', (array) ( $vars['post__not_in'] ?? array() ) ), $hidden ) ) ),
			'post_parent__not_in' => array_values( array_unique( array_merge( array_map( 'intval', (array) ( $vars['post_parent__not_in'] ?? array() ) ), $hidden ) ) ),
		);

		$postIn = array_filter( array_map( 'intval', (array) ( $vars['post__in'] ?? array() ) ) );

		if ( $postIn ) {
			$left            = array_values( array_diff( $postIn, $hidden ) );
			$set['post__in'] = $left ? $left : array( 0 );
		}

		if ( ! empty( $vars['p'] ) && in_array( (int) $vars['p'], $hidden, true ) ) {
			$set['p']        = 0;
			$set['post__in'] = array( 0 );
		}

		$parentIn = array_filter( array_map( 'intval', (array) ( $vars['post_parent__in'] ?? array() ) ) );

		if ( $parentIn ) {
			$left                   = array_values( array_diff( $parentIn, $hidden ) );
			$set['post_parent__in'] = $left ? $left : array( 0 );
		}

		if ( isset( $vars['post_parent'] ) && is_numeric( $vars['post_parent'] ) && in_array( (int) $vars['post_parent'], $hidden, true ) ) {
			$set['post__in'] = array( 0 );
		}

		return $set;
	}

	/**
	 * The shortcode, the Elementor widget and the variation pricing table show nothing of a hidden product.
	 *
	 * @param  bool  $canView
	 * @param  WC_Product  $product
	 * @param  WC_Product  $root
	 */
	public function filterCanView( $canView, $product, $root ): bool {
		return $canView && $root instanceof WC_Product && ! $this->isProductHidden( $root->get_id() );
	}

	/**
	 * A list of product IDs a shop page is limited to (filter plugins fill it) loses the hidden ones. An empty
	 * list means no limit and stays empty; a list of hidden products only finds nothing.
	 *
	 * @param  mixed  $ids
	 *
	 * @return mixed
	 */
	public function filterPostIn( $ids ) {
		$ids = array_filter( array_map( 'intval', (array) $ids ) );

		if ( ! $ids ) {
			return array();
		}

		$left = array_values( array_diff( $ids, $this->getHiddenProducts() ) );

		return $left ? $left : array( 0 );
	}

	public function filterIds( $ids ) {
		if ( ! is_array( $ids ) ) {
			return $ids;
		}

		$hidden = $this->getHiddenProducts();

		return $hidden ? array_values( array_diff( array_map( 'intval', $ids ), $hidden ) ) : $ids;
	}

	public function filterIsVisible( $visible, $productId ) {
		return $visible && ! $this->isProductHidden( (int) $productId );
	}

	public function filterIsPurchasable( $purchasable, $product ) {
		if ( $product instanceof WC_Product && $this->isProductHidden( $this->rootId( $product ) ) ) {
			return false;
		}

		return $purchasable;
	}

	public function validateAddToCart( $passed, $productId ) {
		if ( $passed && $this->isProductHidden( $this->rootId( (int) $productId ) ) ) {
			wc_add_notice( __( 'This product is not available to you.', 'tier-pricing-table' ), 'error' );

			return false;
		}

		return $passed;
	}

	public function checkCartItems() {
		if ( ! WC()->cart ) {
			return;
		}

		foreach ( WC()->cart->get_cart() as $key => $item ) {
			$productId = (int) ( $item['product_id'] ?? 0 );

			if ( $productId && $this->isProductHidden( $productId ) ) {
				WC()->cart->remove_cart_item( $key );
				wc_add_notice( __( 'An item that is no longer available to you was removed from your cart.', 'tier-pricing-table' ), 'notice' );
			}
		}
	}

	/**
	 * Hidden categories leave category lists: widgets, blocks, dropdowns, menus and the Store API,
	 * whether they go through get_terms() or straight through WP_Term_Query.
	 *
	 * Only listing queries are touched: the per-object queries behind get_the_terms() and the
	 * "get everything" queries that build WordPress' own term caches stay complete, so no cache
	 * ever stores a visitor's view. The clause is part of the SQL, so the term query cache keeps
	 * a visitor's list apart from a customer's.
	 */
	public function filterTermsClauses( $clauses, $taxonomies, $args ) {
		if ( $this->collecting || ! did_action( 'init' ) || ! in_array( 'product_cat', (array) $taxonomies, true ) ) {
			return $clauses;
		}

		if ( ! empty( $args['tpt_visibility'] ) || ! empty( $args['object_ids'] ) || 'all' === ( $args['get'] ?? '' ) ) {
			return $clauses;
		}

		if ( ! in_array( (string) ( $args['fields'] ?? 'all' ), array( 'all', 'all_with_object_id', 'ids', 'names', 'slugs', 'id=>name', 'id=>slug' ), true ) ) {
			return $clauses;
		}

		$hidden = $this->getHiddenCategories();

		if ( $hidden ) {
			$clauses['where'] .= ' AND t.term_id NOT IN (' . implode( ',', array_map( 'intval', $hidden ) ) . ')';
		}

		return $clauses;
	}

	/**
	 * The single product and single category routes of the Store API and of WordPress return nothing hidden.
	 * Lists are filtered in the product query itself.
	 *
	 * @param  mixed  $result
	 * @param  \WP_REST_Server  $server
	 * @param  \WP_REST_Request  $request
	 */
	public function guardStoreApi( $result, $server, $request ) {
		if ( null !== $result ) {
			return $result;
		}

		// WordPress matches a route without regard to letter case, and tries every route when the namespace itself
		// does not match, so /wc/store/Products/12 and /WC/store/products/12 reach the product route too
		$route = strtolower( (string) $request->get_route() );

		// The Store API answers the same routes under /wc/store/v1 and /wc/store
		if ( preg_match( '#^/wc/store(?:/v\d+)?/products/categories/(\d+)$#', $route, $m ) ) {
			return $this->isCategoryHidden( (int) $m[1] ) ? $this->notFound() : $result;
		}

		// WordPress's own routes for products and product categories
		if ( preg_match( '#^/wp/v2/product/(\d+)$#', $route, $m ) ) {
			return $this->isProductHidden( (int) $m[1] ) ? $this->notFound() : $result;
		}

		if ( preg_match( '#^/wp/v2/product_cat/(\d+)$#', $route, $m ) ) {
			return $this->isCategoryHidden( (int) $m[1] ) ? $this->notFound() : $result;
		}

		// a product by its ID; by its slug, see guardStoreApiRequest()
		if ( preg_match( '#^/wc/store(?:/v\d+)?/products/(\d+)$#', $route, $m ) ) {
			return $this->isProductHidden( $this->rootId( (int) $m[1] ) ) ? $this->notFound() : $result;
		}

		return $result;
	}

	/**
	 * Store API requests, once WordPress has matched them to a route (each request of a batch too):
	 *
	 * - a product by its slug: the Store API takes everything after /products/ (an extra "/-" included), keeps what
	 *   sanitize_title() leaves and falls back to a variation with that slug; the same lookup here finds the product;
	 * - adding a hidden product to the cart answers as for a product that does not exist, without its name.
	 *
	 * @param  mixed  $response
	 * @param  mixed  $handler
	 * @param  mixed  $request
	 *
	 * @return mixed
	 */
	public function guardStoreApiRequest( $response, $handler, $request ) {
		if ( is_wp_error( $response ) || ! $request instanceof \WP_REST_Request ) {
			return $response;
		}

		$route = strtolower( (string) $request->get_route() );

		if ( ! preg_match( '#^/wc/store(?:/v\d+)?/(products|cart)/#', $route, $m ) || ! $this->getHiddenProducts() ) {
			return $response;
		}

		if ( 'products' === $m[1] ) {
			$params = $request->get_url_params();
			$slug   = isset( $params['slug'] ) && is_scalar( $params['slug'] ) ? sanitize_title( (string) $params['slug'] ) : '';

			if ( '' === $slug ) {
				return $response;
			}

			$productId = $this->findRootIdBySlug( $slug );

			return $productId && $this->isProductHidden( $productId ) ? $this->notFound() : $response;
		}

		if ( 'POST' === $request->get_method() && preg_match( '#^/wc/store(?:/v\d+)?/cart/(?:add-item|items)/?$#', $route ) ) {
			$productId = absint( $request->get_param( 'id' ) );

			// a variation counts as its product (the post is cached: WooCommerce loads it next)
			$parentId = $productId ? (int) wp_get_post_parent_id( $productId ) : 0;

			if ( $productId && $this->isProductHidden( $parentId ? $parentId : $productId ) ) {
				// escaped like WooCommerce's own answer, so the two cannot be told apart
				return new \WP_Error( 'woocommerce_rest_cart_invalid_product', sprintf(
				/* translators: %s: product ID */
					esc_html__( 'Product with ID "%s" was not found and cannot be added to the cart.', 'tier-pricing-table' ),
					esc_html( (string) $productId )
				), array( 'status' => 400 ) );
			}
		}

		return $response;
	}

	/**
	 * The product the Store API finds for a slug (a product with that slug, else a variation with it), as the
	 * product whose rules apply: a variation's parent. Two lookups at most, both of which the Store API makes too.
	 */
	protected function findRootIdBySlug( string $slug ): int {
		$post = get_page_by_path( $slug, OBJECT, 'product' );

		if ( $post ) {
			return (int) $post->ID;
		}

		$variations = get_posts( array(
			'post_type'        => 'product_variation',
			'name'             => $slug,
			'post_status'      => array_keys( get_post_stati() ),
			'posts_per_page'   => 1,
			'fields'           => 'id=>parent',
			'no_found_rows'    => true,
			// our own query filter leaves this lookup alone (it would hide the variation it looks for)
			'tpt_visibility'   => true,
		) );

		foreach ( $variations as $variationId => $parentId ) {
			return $parentId ? (int) $parentId : (int) $variationId;
		}

		return 0;
	}

	protected function notFound(): \WP_Error {
		return new \WP_Error( 'woocommerce_rest_product_invalid_id', __( 'Invalid product ID.', 'tier-pricing-table' ), array( 'status' => 404 ) );
	}

	/**
	 * A visible product inside a hidden category does not name that category in its breadcrumb.
	 */
	/**
	 * A hidden product has no oEmbed: the same answer as an address that is not a post.
	 *
	 * @param  mixed  $postId
	 *
	 * @return mixed
	 */
	public function filterOembedPostId( $postId ) {
		return $postId && $this->isHiddenPost( (int) $postId ) ? 0 : $postId;
	}

	/**
	 * No redirect to a hidden product's address (/?p=<id>, or the address WordPress guesses for a mistyped one): the
	 * visitor gets the not-found page an unknown id gets, so hidden products cannot be found by id.
	 *
	 * @param  mixed  $redirect
	 *
	 * @return mixed
	 */
	public function filterCanonicalRedirect( $redirect ) {
		if ( ! is_string( $redirect ) || '' === $redirect || ! $this->getHiddenProducts() ) {
			return $redirect;
		}

		// url_to_postid() runs a query of its own, which would leave the hidden products out
		$this->collecting = true;
		$postId           = url_to_postid( $redirect );
		$this->collecting = false;

		if ( ! $postId && get_query_var( 'p' ) ) {
			$postId = (int) get_query_var( 'p' );
		}

		return $postId && $this->isHiddenPost( $postId ) ? false : $redirect;
	}

	/**
	 * Reviews of hidden products stay out of comment queries: the Store API's reviews route, review blocks and widgets.
	 *
	 * @param  mixed  $clauses
	 *
	 * @return mixed
	 */
	public function filterCommentsClauses( $clauses ) {
		$hidden = $this->getHiddenProducts();

		if ( ! $hidden || ! is_array( $clauses ) ) {
			return $clauses;
		}

		global $wpdb;

		$where            = trim( (string) ( $clauses['where'] ?? '' ) );
		$clauses['where'] = ( '' === $where ? '1=1' : $where ) . " AND {$wpdb->comments}.comment_post_ID NOT IN (" . implode( ',', array_map( 'intval', $hidden ) ) . ')';

		return $clauses;
	}

	/**
	 * ... and out of the comments feed, which WordPress reads with its own SQL.
	 *
	 * @param  mixed  $where
	 *
	 * @return mixed
	 */
	public function filterCommentFeedWhere( $where ) {
		$hidden = $this->getHiddenProducts();

		if ( ! $hidden || ! is_string( $where ) ) {
			return $where;
		}

		global $wpdb;

		return $where . " AND {$wpdb->comments}.comment_post_ID NOT IN (" . implode( ',', array_map( 'intval', $hidden ) ) . ')';
	}

	/**
	 * WooCommerce's get_variation answers for a hidden product as for an unknown variation.
	 *
	 * @param  mixed  $data
	 * @param  mixed  $product
	 *
	 * @return mixed
	 */
	/**
	 * A grouped product's products without the ones hidden from the visitor.
	 *
	 * @param  mixed  $children
	 * @param  mixed  $product
	 *
	 * @return mixed
	 */
	public function filterGroupedChildren( $children, $product = null ) {
		if ( $this->collecting || ! is_array( $children ) || ! $children || ! $product instanceof WC_Product || ! $product->is_type( 'grouped' ) ) {
			return $children;
		}

		$hidden = $this->getHiddenProducts();

		return $hidden ? array_values( array_diff( array_map( 'intval', $children ), $hidden ) ) : $children;
	}

	/**
	 * A grouped product's price is the lowest price of its products, stored when it is saved: the lowest the visitor
	 * sees instead, none when they see no product of it with a price. The product editor and WooCommerce's own sync
	 * read it unfiltered ("edit").
	 *
	 * @param  mixed  $price
	 * @param  mixed  $product
	 *
	 * @return mixed
	 */
	public function filterGroupedPrice( $price, $product = null ) {
		if ( $this->collecting || ! $product instanceof WC_Product || ! $product->is_type( 'grouped' ) ) {
			return $price;
		}

		$prices = $this->getGroupedPrices();
		$range  = $prices[ $product->get_id() ] ?? null;

		if ( null === $range ) {
			return $price;
		}

		return isset( $range[0] ) ? wc_format_decimal( $range[0] ) : '';
	}

	/**
	 * A product query that filters or sorts by price reads a grouped product's range from WooCommerce's lookup table
	 * (WC_Query, the Store API, the Product Collection and Product Filters blocks): the visitor's range of the group
	 * stands in for it. A query whose SQL WooCommerce takes for its price filter's range (posts_pre_query short-circuited)
	 * gets the same for that range, which WooCommerce reads with its own SQL next.
	 *
	 * @param  mixed  $clauses
	 * @param  mixed  $query
	 *
	 * @return mixed
	 */
	public function filterGroupedPriceClauses( $clauses, $query = null ) {
		if ( $this->collecting || ! is_array( $clauses ) || ( $query instanceof WP_Query && $query->get( 'tpt_visibility' ) ) ) {
			return $clauses;
		}

		$sql      = (string) ( $clauses['where'] ?? '' ) . ' ' . (string) ( $clauses['orderby'] ?? '' );
		$byPrice  = false !== strpos( (string) ( $clauses['join'] ?? '' ), 'wc_product_meta_lookup' ) && preg_match( '/\b(?:min|max)_price\b/', $sql );
		$forRange = false !== has_filter( 'posts_pre_query', '__return_empty_array' );

		if ( ! $byPrice && ! $forRange ) {
			return $clauses;
		}

		$prices = $this->getGroupedPrices();

		if ( ! $prices ) {
			return $clauses;
		}

		if ( $forRange && false === has_filter( 'query', array( $this, 'filterGroupedPriceRange' ) ) ) {
			add_filter( 'query', array( $this, 'filterGroupedPriceRange' ) );
		}

		if ( ! $byPrice ) {
			return $clauses;
		}

		global $wpdb;

		$column = '/\bwc_product_meta_lookup\.`?(min|max)_price`?/';

		// a price read some other way (another alias): the groups the visitor sees only part of stay out of the query
		if ( preg_match( '/\b(?:min|max)_price\b/', (string) preg_replace( $column, '', $sql ) ) ) {
			$clauses['where'] .= " AND {$wpdb->posts}.ID NOT IN (" . implode( ',', array_map( 'intval', array_keys( $prices ) ) ) . ')';

			return $clauses;
		}

		foreach ( array( 'where', 'orderby' ) as $part ) {
			$clauses[ $part ] = preg_replace_callback( $column, function ( $match ) {
				return 'IF( tpt_grouped_prices.tpt_id IS NULL, wc_product_meta_lookup.' . $match[1] . '_price, tpt_grouped_prices.tpt_' . $match[1] . ' )';
			}, (string) ( $clauses[ $part ] ?? '' ) );
		}

		$clauses['join'] .= ' LEFT JOIN ' . self::groupedPricesTable( $prices ) . " tpt_grouped_prices ON tpt_grouped_prices.tpt_id = {$wpdb->posts}.ID ";

		return $clauses;
	}

	/**
	 * WooCommerce's price filter range (the Store API's collection data, the Product Filters block, the price filter
	 * widget): the lowest and highest price of the listed products, from its lookup table. A grouped product counts with
	 * the range of the products of it the visitor sees.
	 *
	 * @param  mixed  $sql
	 *
	 * @return mixed
	 */
	public function filterGroupedPriceRange( $sql ) {
		if ( ! is_string( $sql ) || false === strpos( $sql, 'min_price' ) ) {
			return $sql;
		}

		global $wpdb;

		$pattern = '/^(\s*SELECT\s+)min\(\s*min_price\s*\)(\s+as\s+min_price\s*,\s*)max\(\s*max_price\s*\)(\s+as\s+max_price\s+FROM\s+' . preg_quote( (string) $wpdb->wc_product_meta_lookup, '/' ) . ')(\s+WHERE\s)/i';

		if ( ! preg_match( $pattern, $sql ) ) {
			return $sql;
		}

		$prices = $this->getGroupedPrices();

		if ( ! $prices ) {
			return $sql;
		}

		$table = self::groupedPricesTable( $prices );

		return (string) preg_replace_callback( $pattern, function ( $match ) use ( $table ) {
			return $match[1] . 'min( IF( tpt_grouped_prices.tpt_id IS NULL, min_price, tpt_grouped_prices.tpt_min ) )' . $match[2]
				. 'max( IF( tpt_grouped_prices.tpt_id IS NULL, max_price, tpt_grouped_prices.tpt_max ) )' . $match[3]
				. ' LEFT JOIN ' . $table . ' tpt_grouped_prices ON tpt_grouped_prices.tpt_id = product_id' . $match[4];
		}, $sql, 1 );
	}

	/**
	 * The Product Filters block works its price range out from a list of product IDs it may have cached, without a
	 * product query of this request: the range query is watched as for the Store API.
	 *
	 * @param  mixed  $data
	 * @param  mixed  $type
	 *
	 * @return mixed
	 */
	public function watchGroupedPriceRange( $data, $type = '' ) {
		if ( 'price' === $type && false === has_filter( 'query', array( $this, 'filterGroupedPriceRange' ) ) && $this->getGroupedPrices() ) {
			add_filter( 'query', array( $this, 'filterGroupedPriceRange' ) );
		}

		return $data;
	}

	/**
	 * The ranges as a table for a query: ( SELECT <id> AS tpt_id, <lowest> AS tpt_min, <highest> AS tpt_max UNION ALL ... ).
	 *
	 * @param  array<int, array>  $prices
	 */
	protected static function groupedPricesTable( array $prices ): string {
		$rows = array();

		foreach ( $prices as $productId => $range ) {
			$rows[] = sprintf(
				'SELECT %d AS tpt_id, %s AS tpt_min, %s AS tpt_max',
				$productId,
				isset( $range[0] ) ? sprintf( '%F', $range[0] ) : 'NULL',
				isset( $range[1] ) ? sprintf( '%F', $range[1] ) : 'NULL'
			);
		}

		return '( ' . implode( ' UNION ALL ', $rows ) . ' )';
	}

	/**
	 * A hidden product that could not be added sends the visitor to the shop, not to its own address (which names it).
	 *
	 * @param  mixed  $url
	 * @param  mixed  $productId
	 *
	 * @return mixed
	 */
	public function filterAddToCartErrorUrl( $url, $productId = 0 ) {
		$productId = absint( $productId );

		return $productId && $this->isProductHidden( $this->rootId( $productId ) ) ? wc_get_page_permalink( 'shop' ) : $url;
	}

	public function filterAvailableVariation( $data, $product = null ) {
		return $product instanceof WC_Product && $this->isProductHidden( $this->rootId( $product ) ) ? false : $data;
	}

	protected function isHiddenPost( int $postId ): bool {
		$type = get_post_type( $postId );

		if ( 'product' !== $type && 'product_variation' !== $type ) {
			return false;
		}

		return $this->isProductHidden( $this->rootId( $postId ) );
	}

	public function filterBreadcrumb( $crumbs ) {
		$links = $this->getHiddenCategoryLinks();

		if ( ! $links || ! is_array( $crumbs ) ) {
			return $crumbs;
		}

		return array_values( array_filter( $crumbs, function ( $crumb ) use ( $links ) {
			return ! in_array( untrailingslashit( (string) ( $crumb[1] ?? '' ) ), $links, true );
		} ) );
	}

	/**
	 * ... nor in its "Category:" line.
	 */
	public function filterTermLinks( $termLinks ) {
		$links = $this->getHiddenCategoryLinks();

		if ( ! $links || ! is_array( $termLinks ) ) {
			return $termLinks;
		}

		return array_values( array_filter( $termLinks, function ( $html ) use ( $links ) {
			foreach ( $links as $link ) {
				if ( false !== strpos( (string) $html, 'href="' . esc_url( $link ) ) ) {
					return false;
				}
			}

			return true;
		} ) );
	}

	/**
	 * When every category of the product is hidden, the empty "Category:" line goes too.
	 */
	public function bufferProductMeta() {
		if ( $this->getHiddenCategories() ) {
			ob_start();
		}
	}

	public function flushProductMeta() {
		if ( ! $this->getHiddenCategories() ) {
			return;
		}

		$html = (string) ob_get_clean();

		echo preg_replace( '#<span class="posted_in">(?:(?!</span>)(?!<a ).)*</span>#s', '', $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * @return string[] permalinks (without the trailing slash) of the hidden categories
	 */
	protected function getHiddenCategoryLinks(): array {
		$links = array();

		foreach ( $this->getHiddenCategories() as $termId ) {
			$link = get_term_link( $termId, 'product_cat' );

			if ( ! is_wp_error( $link ) ) {
				$links[] = untrailingslashit( $link );
			}
		}

		return $links;
	}

	public function filterMenuItems( $items ) {
		if ( ! is_array( $items ) || is_admin() || ! did_action( 'init' ) ) {
			return $items;
		}

		return array_values( array_filter( $items, function ( $item ) {
			if ( 'taxonomy' === $item->type && 'product_cat' === $item->object ) {
				return ! $this->isCategoryHidden( (int) $item->object_id );
			}

			if ( 'post_type' === $item->type && 'product' === $item->object ) {
				return ! $this->isProductHidden( (int) $item->object_id );
			}

			return true;
		} ) );
	}

	public function filterSitemapQuery( array $args, string $postType ): array {
		if ( 'product' !== $postType ) {
			return $args;
		}

		// the sitemap is read by crawlers, that is, guests
		$this->hiddenProducts = null;
		$hidden               = self::collectHiddenProducts( array(), true );
		$this->hiddenProducts = null;

		if ( $hidden ) {
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- hidden products must stay out of the query
			$args['post__not_in'] = array_values( array_unique( array_merge( (array) ( $args['post__not_in'] ?? array() ), $hidden ) ) );
		}

		return $args;
	}

	/* --- single views -------------------------------------------------------------------------- */

	public function guardSingleViews() {
		if ( is_singular( 'product' ) && $this->isProductHidden( (int) get_queried_object_id() ) ) {
			$this->deny();
		}

		if ( is_tax( 'product_cat' ) && $this->isCategoryHidden( (int) get_queried_object_id() ) ) {
			$this->deny();
		}
	}

	/**
	 * A guest is sent to the login page (with the way back), everybody else gets a not-found page.
	 */
	protected function deny() {
		if ( self::isGuest() && VisibilitySettings::redirectGuestsFromHidden() ) {
			wp_safe_redirect( ClosedStoreService::getLoginUrl( $this->currentUrl() ) );
			exit;
		}

		// the template loader, which runs right after this action, renders the not-found page; the product leaves
		// the query too, or a template that loops over it (the /embed/ view) still shows its name
		global $wp_query;

		$wp_query->set_404();
		$wp_query->posts        = array();
		$wp_query->post_count   = 0;
		$wp_query->current_post = -1;
		$wp_query->post         = null;
		status_header( 404 );
		nocache_headers();
	}

	protected function currentUrl(): string {
		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$path = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';

		return esc_url_raw( ( is_ssl() ? 'https://' : 'http://' ) . $host . $path );
	}

	protected function rootId( $product ): int {
		$product = $product instanceof WC_Product ? $product : wc_get_product( (int) $product );

		if ( ! $product ) {
			return 0;
		}

		return (int) ( $product->get_parent_id() ?: $product->get_id() );
	}

	public function onTermsSet( $objectId, $terms, $ttIds, $taxonomy ) {
		if ( 'product_cat' === $taxonomy ) {
			VisibilityMeta::bumpVersion();
		}
	}
}
