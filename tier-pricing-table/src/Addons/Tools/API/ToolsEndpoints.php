<?php namespace TierPricingTable\Addons\Tools\API;

use TierPricingTable\Addons\CustomColumns\CustomColumnsManager;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Form\RuleTypePointer;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalTieredPricingCPT;
use TierPricingTable\Addons\RequestAQuote\Models\RequestQuoteForm;
use TierPricingTable\Addons\TaxSettings\API\TaxSettingsEndpoints;
use TierPricingTable\Admin\Notifications\Notifications;
use TierPricingTable\Admin\Tips\Tip;
use TierPricingTable\Core\ServiceContainer;
use TierPricingTable\Settings\Settings;
use TierPricingTable\Addons\Tools\PricingTest\CartTester;
use TierPricingTable\Addons\Tools\PricingTest\PricingTester;
use WP_Error;
use WP_REST_Request;

class ToolsEndpoints {
	
	const NAMESPACE = 'tier-pricing-table/features/tools/v1';
	
	/**
	 * Roles the roles tool never deletes: WordPress's own, and WooCommerce's, which every new customer account and
	 * the shop manager login depend on.
	 */
	const BUILT_IN_ROLES = array( 'administrator', 'editor', 'author', 'contributor', 'subscriber', 'customer', 'shop_manager' );
	
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'registerRoutes' ) );
	}
	
	public function registerRoutes() {
		
		register_rest_route( self::NAMESPACE, '/cleanup', array(
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'cleanupData' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			),
		) );
		
		register_rest_route( self::NAMESPACE, '/reset_settings', array(
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'resetSettings' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			),
		) );
		
		register_rest_route( self::NAMESPACE, '/delete_global_rules', array(
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'deleteGlobalRules' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			),
		) );
		
		register_rest_route( self::NAMESPACE, '/pricing_test', array(
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'pricingTest' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_woocommerce' );
				},
				'args'                => array(
					'product_id' => array( 'type' => 'integer', 'required' => true ),
					'user_id'    => array( 'type' => 'integer', 'default' => 0 ),
					'rule_id'    => array( 'type' => 'integer', 'default' => 0 ),
				),
			),
		) );
		
		register_rest_route( self::NAMESPACE, '/cart_test', array(
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'cartTest' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_woocommerce' );
				},
			),
		) );
		
		register_rest_route( self::NAMESPACE, '/roles', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'getRoles' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			),
		) );
		
		register_rest_route( self::NAMESPACE, '/roles_capabilities', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'getRolesAndCapabilities' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'createRole' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			),
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'updateRoleCapabilities' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			),
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'deleteRole' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			),
		) );
		
		// the "Cache" tab: the switch saves as it changes
		register_rest_route( self::NAMESPACE, '/cache', array(
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'saveCache' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'args'                => array(
					'enabled' => array( 'type' => 'boolean', 'required' => true ),
				),
			),
		) );
		
		register_rest_route( self::NAMESPACE, '/purge_cache', array(
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'purgeCache' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			),
		) );
	}
	
	/**
	 * The cache switch as the "Cache" tab shows it.
	 *
	 * @return array{enabled: bool}
	 */
	public static function getCacheState(): array {
		return array(
			'enabled' => ServiceContainer::getInstance()->getCache()->isEnabled(),
		);
	}
	
	public function saveCache( WP_REST_Request $request ) {
		update_option( Settings::SETTINGS_PREFIX . 'cache_enabled', rest_sanitize_boolean( $request->get_param( 'enabled' ) ) ? 'yes' : 'no' );
		
		return rest_ensure_response( self::getCacheState() );
	}
	
	public function purgeCache() {
		ServiceContainer::getInstance()->getCache()->purge();
		
		return rest_ensure_response( array( 'purged' => true ) );
	}
	
	/**
	 * The Pricing test: what a customer (0 = visitor) gets for a product, and which global rules apply.
	 */
	public function pricingTest( WP_REST_Request $request ) {
		$productId = absint( $request->get_param( 'product_id' ) );
		$userId    = absint( $request->get_param( 'user_id' ) );
		$ruleId    = absint( $request->get_param( 'rule_id' ) );
		
		if ( ! $productId ) {
			return new WP_Error( 'tpt_pricing_test_product', __( 'Pick a product first.', 'tier-pricing-table' ), array( 'status' => 400 ) );
		}
		
		if ( $userId && ! get_user_by( 'id', $userId ) ) {
			return new WP_Error( 'tpt_pricing_test_customer', __( 'The customer could not be loaded.', 'tier-pricing-table' ), array( 'status' => 400 ) );
		}
		
		$result = ( new PricingTester() )->run( $productId, $userId, $ruleId );
		
		if ( isset( $result['error'] ) ) {
			return new WP_Error( 'tpt_pricing_test', $result['error'], array( 'status' => 400 ) );
		}
		
		return rest_ensure_response( $result );
	}
	
	/**
	 * The Pricing test for a cart: which order rule applies to a set of lines for a customer, the discount
	 * and the minimums.
	 */
	public function cartTest( WP_REST_Request $request ) {
		$items  = (array) $request->get_param( 'items' );
		$userId = absint( $request->get_param( 'user_id' ) );
		$ruleId = absint( $request->get_param( 'rule_id' ) );
		
		if ( $userId && ! get_user_by( 'id', $userId ) ) {
			return new WP_Error( 'tpt_cart_test_customer', __( 'The customer could not be loaded.', 'tier-pricing-table' ), array( 'status' => 400 ) );
		}
		
		$result = ( new CartTester() )->run( $items, $userId, $ruleId );
		
		if ( isset( $result['error'] ) ) {
			return new WP_Error( 'tpt_cart_test', $result['error'], array( 'status' => 400 ) );
		}
		
		return rest_ensure_response( $result );
	}
	
	public function getRoles() {
		global $wp_roles;
		if ( ! isset( $wp_roles ) ) {
			$wp_roles = new \WP_Roles();
		}
		$roles = $wp_roles->get_names();
		
		$response = array();
		// role keys made only of digits come back from PHP as numbers
		foreach ( $roles as $key => $name ) {
			$response[] = array(
				'value' => (string) $key,
				'label' => (string) $name,
			);
		}
		
		return rest_ensure_response( $response );
	}
	
	public function cleanupData( WP_REST_Request $request ) {
		$cleanStandard = filter_var( $request->get_param( 'clean_standard' ), FILTER_VALIDATE_BOOLEAN );
		$cleanUsers    = filter_var( $request->get_param( 'clean_users' ), FILTER_VALIDATE_BOOLEAN );
		$cleanAllRoles = filter_var( $request->get_param( 'clean_all_roles' ), FILTER_VALIDATE_BOOLEAN );
		
		if ( $cleanAllRoles ) {
			global $wp_roles;
			if ( ! isset( $wp_roles ) ) {
				$wp_roles = new \WP_Roles();
			}
			$roles = array_keys( $wp_roles->get_names() );
		} else {
			$roles = $request->get_param( 'roles' ); // array of role keys
		}
		
		$categories    = $request->get_param( 'categories' ); // array of term ids
		$products      = $request->get_param( 'products' ); // array of product ids
		
		$metaKeysToDelete     = array();
		$metaPrefixesToDelete = array();
		
		if ( $cleanStandard ) {
			$standard             = self::getStandardMetaKeys();
			$metaKeysToDelete     = array_merge( $metaKeysToDelete, $standard['keys'] );
			$metaPrefixesToDelete = array_merge( $metaPrefixesToDelete, $standard['prefixes'] );
		}
		
		if ( ! empty( $roles ) && is_array( $roles ) ) {
			foreach ( $roles as $roleKey ) {
				$roleKey = sanitize_key( $roleKey );
				
				if ( '' === $roleKey ) {
					continue;
				}
				
				$roleData             = self::getRoleMetaKeys( $roleKey );
				$metaKeysToDelete     = array_merge( $metaKeysToDelete, $roleData['keys'] );
				$metaPrefixesToDelete = array_merge( $metaPrefixesToDelete, $roleData['prefixes'] );
			}
		}
		
		$deletedCount = 0;
		
		// the products to clean: the chosen products plus the products of the chosen categories (none chosen: all)
		$postIds = array();
		
		if ( ! empty( $products ) && is_array( $products ) ) {
			$postIds = array_map( 'absint', $products );
		}
		
		if ( ! empty( $categories ) && is_array( $categories ) ) {
			$categoryIds = array_map( 'intval', $categories );
			$args        = array(
				'limit'    => - 1,
				'return'   => 'ids',
				'category' => array_map( function ( $id ) {
					$term = get_term( $id, 'product_cat' );
					
					return $term ? $term->slug : '';
				}, $categoryIds ),
			);
			
			$catProducts = wc_get_products( $args );
			$postIds     = array_merge( $postIds, $catProducts );
		}
		
		// ids that are not numbers are dropped here: a filter of nothing but those cleans nothing, not every product
		$postIds = array_values( array_unique( array_filter( array_map( 'absint', $postIds ) ) ) );
		
		// a variable product's variations hold tiers, role and customer prices of their own (the products and
		// categories filters list parent products only)
		if ( $postIds ) {
			$variationIds = get_posts( array(
				'post_type'       => 'product_variation',
				'post_status'     => 'any',
				'post_parent__in' => $postIds,
				'fields'          => 'ids',
				'numberposts'     => - 1,
			) );
			
			$postIds = array_values( array_unique( array_merge( $postIds, array_map( 'absint', $variationIds ) ) ) );
		}
		
		$allProducts = empty( $products ) && empty( $categories );
		
		if ( ( $metaKeysToDelete || $metaPrefixesToDelete ) && ( $allProducts || ! empty( $postIds ) ) ) {
			$deletedCount = self::deletePostMeta( $metaKeysToDelete, self::toLikePatterns( $metaPrefixesToDelete ), $allProducts ? array() : $postIds );
			
			if ( $deletedCount === false ) {
				return rest_ensure_response( array(
					'success' => false,
					'message' => 'Database error during cleanup.',
				) );
			}
		}
		
		if ( $cleanUsers && ( $allProducts || ! empty( $postIds ) ) ) {
			// customer prices: _user_{user ID}_{field}; the LIKE narrows the rows by the key's start, the pattern
			// keeps only customer keys (a role whose key starts with "user_" stores its prices the same way)
			$userDeletedCount = self::deletePostMeta( array(), self::toLikePatterns( array( '_user_' ) ), $allProducts ? array() : $postIds, self::getCustomerMetaKeyPattern() );
			
			if ( $userDeletedCount !== false ) {
				$deletedCount += $userDeletedCount;
			}
		}
		
		delete_option( \TierPricingTable\Admin\Tips\Tip::SEEN_TIPS_OPTION_KEY );
		
		$message = sprintf( 'Successfully cleaned up %d product records.', $deletedCount );
		
		return rest_ensure_response( array(
			'success'      => true,
			'deleted_rows' => $deletedCount,
			'message'      => $message,
		) );
	}
	
	/**
	 * The product's own tiered pricing, as "Clean Standard Tiered Pricing Data" removes it: the tiers and their type,
	 * the tier labels and custom column values that describe them, the quantity limits and the product's table
	 * settings. The product's quote settings belong to Request a Quote and stay; the coupon mode is kept on coupons.
	 *
	 * @return array{keys: string[], prefixes: string[]} Exact meta keys, and key starts (one custom column value per column).
	 */
	public static function getStandardMetaKeys(): array {
		return array(
			'keys'     => array(
				'_fixed_price_rules',
				'_percentage_price_rules',
				'_amount_price_rules',
				'_tiered_price_rules_type',
				'_tiered_price_tier_labels',
				'_tiered_price_minimum_qty',
				'_tiered_pricing_maximum_quantity',
				'_tiered_pricing_group_of_quantity',
				'_tiered_price_mix_and_match_minimum',
				'_tiered_pricing_template',
				'_tiered_pricing_base_unit_name',
				'_tiered_pricing_default_variation_id',
				'_tiered_pricing_variable_product_same_prices',
			),
			'prefixes' => array( '_tiered_price_custom_column_' ),
		);
	}
	
	/**
	 * A role's prices on a product: every field the product screen saves for the role (prices, tiers, minimum,
	 * quantity limits, taxes) and the tier labels and custom column values of its tiers.
	 *
	 * @param  string  $role
	 *
	 * @return array{keys: string[], prefixes: string[]}
	 */
	public static function getRoleMetaKeys( string $role ): array {
		$keys = array();
		
		foreach ( array_merge( self::getPriceMetaFields(), array( 'tiered_pricing_maximum_quantity', 'tiered_pricing_group_of_quantity' ) ) as $field ) {
			$keys[] = "_{$role}_{$field}";
		}
		
		return array(
			'keys'     => $keys,
			'prefixes' => array( "_{$role}_tiered_price_custom_column_" ),
		);
	}
	
	/**
	 * Customer prices are stored like role prices, under the key "user_{customer ID}". The pattern (MySQL REGEXP)
	 * matches those keys only: a role whose key starts with "user_" keeps its prices.
	 */
	public static function getCustomerMetaKeyPattern(): string {
		return '^_user_[0-9]+_(' . implode( '|', self::getPriceMetaFields() ) . '|tiered_price_custom_column_.+)$';
	}
	
	/**
	 * The fields a role or a customer has on a product (meta key "_{role or user_ID}_{field}"), as
	 * RoleBasedPriceManager::deleteAllDataForRole() and UserBasedPriceManager::deleteAllDataForUser() list them, and the
	 * tier labels.
	 *
	 * @return string[]
	 */
	protected static function getPriceMetaFields(): array {
		return array(
			'tiered_price_pricing_type',
			'tiered_price_regular_price',
			'tiered_price_sale_price',
			'tiered_price_discount',
			'tiered_price_discount_type',
			'tiered_price_rules_type',
			'percentage_price_rules',
			'fixed_price_rules',
			'amount_price_rules',
			'tiered_price_minimum_qty',
			'tiered_price_tax_status',
			'tiered_price_tax_class',
			'tiered_price_tier_labels',
		);
	}
	
	/**
	 * @param  string[]  $prefixes
	 *
	 * @return string[] LIKE patterns: the keys that start with one of the prefixes.
	 */
	protected static function toLikePatterns( array $prefixes ): array {
		global $wpdb;
		
		$likes = array();
		
		foreach ( $prefixes as $prefix ) {
			$likes[] = $wpdb->esc_like( $prefix ) . '%';
		}
		
		return $likes;
	}
	
	/**
	 * Deletes the plugin's product meta: the rows whose key is one of $keys or matches one of the LIKE patterns
	 * (already escaped with esc_like) and, when given, the $regexp too, for the given products only, or for every
	 * product when $postIds is empty. Only products and variations: global pricing rules keep tier labels and custom
	 * column values under the same keys. Every value is bound with prepare().
	 *
	 * @param  string[]  $keys
	 * @param  string[]  $likes
	 * @param  int[]  $postIds
	 * @param  string  $regexp  A MySQL REGEXP every key matched by $likes must match as well.
	 *
	 * @return int|false The number of deleted rows, false on a database error.
	 */
	protected static function deletePostMeta( array $keys, array $likes, array $postIds, string $regexp = '' ) {
		global $wpdb;
		
		$keys      = array_values( array_unique( array_map( 'strval', $keys ) ) );
		$postIds   = array_values( array_filter( array_map( 'intval', $postIds ) ) );
		$postTypes = array( 'product', 'product_variation' );
		$deleted   = 0;
		$results   = array();
		
		// The clean-up tool removes the plugin's data in bulk: WordPress has no API that deletes meta by key for every
		// product at once, and the object cache holds no copy of these rows that the tool relies on afterwards.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $keys && $postIds ) {
			$results[] = $wpdb->query( $wpdb->prepare( "DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type IN (%s, %s) AND pm.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') AND pm.post_id IN (' . implode( ',', array_fill( 0, count( $postIds ), '%d' ) ) . ')', array_merge( $postTypes, $keys, $postIds ) ) );
		} elseif ( $keys ) {
			$results[] = $wpdb->query( $wpdb->prepare( "DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type IN (%s, %s) AND pm.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')', array_merge( $postTypes, $keys ) ) );
		}
		
		foreach ( $likes as $like ) {
			if ( $postIds && $regexp ) {
				$results[] = $wpdb->query( $wpdb->prepare( "DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type IN (%s, %s) AND pm.meta_key LIKE %s AND pm.meta_key REGEXP %s AND pm.post_id IN (" . implode( ',', array_fill( 0, count( $postIds ), '%d' ) ) . ')', array_merge( $postTypes, array( $like, $regexp ), $postIds ) ) );
			} elseif ( $postIds ) {
				$results[] = $wpdb->query( $wpdb->prepare( "DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type IN (%s, %s) AND pm.meta_key LIKE %s AND pm.post_id IN (" . implode( ',', array_fill( 0, count( $postIds ), '%d' ) ) . ')', array_merge( $postTypes, array( $like ), $postIds ) ) );
			} elseif ( $regexp ) {
				$results[] = $wpdb->query( $wpdb->prepare( "DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type IN (%s, %s) AND pm.meta_key LIKE %s AND pm.meta_key REGEXP %s", $postTypes[0], $postTypes[1], $like, $regexp ) );
			} else {
				$results[] = $wpdb->query( $wpdb->prepare( "DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type IN (%s, %s) AND pm.meta_key LIKE %s", $postTypes[0], $postTypes[1], $like ) );
			}
		}
		// phpcs:enable
		
		foreach ( $results as $result ) {
			if ( false === $result ) {
				return false;
			}
			
			$deleted += (int) $result;
		}
		
		return $deleted;
	}
	
	/**
	 * Options the reset keeps although they carry the plugin's prefix: they hold the store's content, not
	 * settings. Products and pricing rules point to quote forms by ID, as quote requests do.
	 */
	public const RESET_KEEPS = array( RequestQuoteForm::OPTION );

	/**
	 * The options the reset deletes: every option with one of the plugin's prefixes, except RESET_KEEPS.
	 *
	 * @return string[]
	 */
	public static function getResetOptionNames(): array {
		global $wpdb;

		$names = array();

		foreach ( array( 'tier_pricing_table_', 'tiered_pricing_table/', CustomColumnsManager::CUSTOM_COLUMNS_OPTION_NAME, 'tpt_section_badge_seen_' ) as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the reset lists the plugin's options by prefix; no API finds options by prefix
			$names = array_merge( $names, $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ) );
		}

		return array_values( array_diff( array_unique( $names ), self::RESET_KEEPS ) );
	}

	/**
	 * Back to a fresh install: every option of the plugin, the labels and the custom columns, the
	 * role tax overrides, the dismissed tips, badges and guides. Products, pricing rules, quote
	 * forms, quote requests and wholesale applications are kept.
	 */
	public function resetSettings( WP_REST_Request $request ) {
		foreach ( self::getResetOptionNames() as $option ) {
			delete_option( $option );
		}
		
		// dismissed tips, badges and notices come back; the activation date stays, it is history, not a setting
		foreach ( array( Tip::SEEN_TIPS_OPTION_KEY, 'tpt_integrations_badge_seen', TaxSettingsEndpoints::OPTION_KEY, Notifications::SEEN_NOTIFICATIONS_OPTION_KEY, Notifications::SNOOZED_NOTIFICATIONS_OPTION_KEY ) as $option ) {
			delete_option( $option );
		}
		
		// the rule type tip of the first rule is dismissed per user
		RuleTypePointer::resetDismissals();
		
		// cached prices and pricing tables were built with the old settings
		wp_cache_flush();
		
		// the first-run defaults again, the theme colour included; must come after the deletes
		if ( class_exists( '\TierPricingTable\Core\Install' ) ) {
			\TierPricingTable\Core\Install::reset();
		}
		
		return rest_ensure_response( array(
			'success' => true,
			'message' => 'Plugin settings were successfully reset to defaults.',
		) );
	}
	
	public function deleteGlobalRules( WP_REST_Request $request ) {
		$globalRules = get_posts( array(
			'numberposts' => - 1,
			'post_type'   => GlobalTieredPricingCPT::SLUG,
			'post_status' => 'any',
			'fields'      => 'ids',
		) );
		
		$deletedCount = 0;
		foreach ( $globalRules as $ruleId ) {
			if ( wp_delete_post( $ruleId, true ) ) {
				$deletedCount ++;
			}
		}
		
		return rest_ensure_response( array(
			'success'      => true,
			'deleted_rows' => $deletedCount,
			'message'      => sprintf( 'Successfully deleted %d global rules.', $deletedCount ),
		) );
	}
	
	public function getRolesAndCapabilities() {
		global $wp_roles;
		if ( ! isset( $wp_roles ) ) {
			$wp_roles = new \WP_Roles();
		}
		
		$allRoles = $wp_roles->roles;
		
		$allCapabilities = array();
		foreach ( $allRoles as $role ) {
			if ( ! empty( $role['capabilities'] ) ) {
				foreach ( $role['capabilities'] as $cap => $granted ) {
					$allCapabilities[ $cap ] = true;
				}
			}
		}
		
		$rolesResponse = array();
		foreach ( $allRoles as $key => $roleData ) {
			$rolesResponse[] = array(
				'key'          => (string) $key,
				'name'         => (string) $roleData['name'],
				'capabilities' => ! empty( $roleData['capabilities'] ) ? $roleData['capabilities'] : array(),
			);
		}
		
		// a role saved with a plain list of capabilities (add_role() given array( 'read' )) has the keys 0, 1, ...:
		// PHP returns them as numbers, and the screen expects names
		$capabilitiesList = array_map( 'strval', array_keys( $allCapabilities ) );
		sort( $capabilitiesList, SORT_STRING );
		
		return rest_ensure_response( array(
			'roles'            => $rolesResponse,
			'all_capabilities' => $capabilitiesList,
		) );
	}
	
	public function createRole( WP_REST_Request $request ) {
		$roleKey      = sanitize_key( $request->get_param( 'key' ) );
		$roleName     = sanitize_text_field( $request->get_param( 'name' ) );
		$capabilities = $request->get_param( 'capabilities' );
		
		if ( empty( $roleKey ) || empty( $roleName ) ) {
			return rest_ensure_response( array( 'success' => false, 'message' => 'Role key and name are required.' ) );
		}
		
		if ( get_role( $roleKey ) ) {
			return rest_ensure_response( array( 'success' => false, 'message' => 'Role already exists.' ) );
		}
		
		$capabilities = self::getCapabilityNames( $capabilities );
		
		if ( is_null( $capabilities ) ) {
			return rest_ensure_response( array( 'success' => false, 'message' => self::getInvalidCapabilitiesMessage() ) );
		}
		
		$capsToSave = array();
		foreach ( $capabilities as $cap ) {
			$capsToSave[ $cap ] = true;
		}
		
		$result = add_role( $roleKey, $roleName, $capsToSave );
		
		if ( null !== $result ) {
			return rest_ensure_response( array( 'success' => true, 'message' => 'Role created successfully.' ) );
		}
		
		return rest_ensure_response( array( 'success' => false, 'message' => 'Failed to create role.' ) );
	}
	
	public function updateRoleCapabilities( WP_REST_Request $request ) {
		$roleKey      = sanitize_key( $request->get_param( 'key' ) );
		$capabilities = $request->get_param( 'capabilities' );
		
		$role = get_role( $roleKey );
		if ( ! $role ) {
			return rest_ensure_response( array( 'success' => false, 'message' => 'Role not found.' ) );
		}
		
		// Administrator keeps every capability: taking one away can lock everyone out of the site
		if ( 'administrator' === $roleKey ) {
			return rest_ensure_response( array(
				'success' => false,
				'message' => __( 'The Administrator role cannot be changed here.', 'tier-pricing-table' ),
			) );
		}
		
		$capabilities = self::getCapabilityNames( $capabilities );
		
		if ( is_null( $capabilities ) ) {
			return rest_ensure_response( array( 'success' => false, 'message' => self::getInvalidCapabilitiesMessage() ) );
		}
		
		$lost = $this->getCapabilitiesTheEditorWouldLose( $roleKey, $capabilities );
		
		if ( $lost ) {
			return rest_ensure_response( array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: capability names, for example "manage_options, edit_users" */
					__( 'Not saved: you have this role, and without %s you could no longer manage the store or this screen. Keep those capabilities, or change the role from another administrator account.', 'tier-pricing-table' ),
					implode( ', ', $lost )
				),
			) );
		}
		
		foreach ( $role->capabilities as $cap => $granted ) {
			$role->remove_cap( $cap );
		}
		
		foreach ( $capabilities as $cap ) {
			$role->add_cap( $cap );
		}
		
		return rest_ensure_response( array( 'success' => true, 'message' => 'Role capabilities updated.' ) );
	}
	
	/**
	 * The capability names sent to the roles tool, as strings, or null when the list holds anything else than names
	 * (a nested list or an object would break WordPress's role functions). Nothing sent is an empty list.
	 *
	 * @param  mixed  $capabilities
	 *
	 * @return string[]|null
	 */
	public static function getCapabilityNames( $capabilities ): ?array {
		if ( empty( $capabilities ) ) {
			return array();
		}
		
		if ( ! is_array( $capabilities ) ) {
			return null;
		}
		
		$names = array();
		
		foreach ( $capabilities as $capability ) {
			// a role saved with a plain list of capabilities shows its keys 0, 1, ... as names: they come back as such
			if ( ! ( is_string( $capability ) || is_int( $capability ) ) || '' === trim( (string) $capability ) ) {
				return null;
			}
			
			$names[] = (string) $capability;
		}
		
		return array_values( array_unique( $names ) );
	}
	
	protected static function getInvalidCapabilitiesMessage(): string {
		return __( 'Not saved: the capabilities must be a list of capability names.', 'tier-pricing-table' );
	}
	
	/**
	 * The capabilities the current user needs to run the store and this screen that they would no longer have if the
	 * role, which they hold, kept only the given capabilities (none of their other roles granting them).
	 *
	 * @param  string  $roleKey
	 * @param  array  $newCapabilities  The capability names the role would keep.
	 *
	 * @return string[]
	 */
	protected function getCapabilitiesTheEditorWouldLose( string $roleKey, array $newCapabilities ): array {
		$user = wp_get_current_user();
		
		if ( ! $user || ! in_array( $roleKey, (array) $user->roles, true ) ) {
			return array();
		}
		
		$needed = array( 'manage_options', 'manage_woocommerce', 'edit_users', 'promote_users' );
		$lost   = array();
		
		foreach ( $needed as $cap ) {
			if ( ! $user->has_cap( $cap ) || in_array( $cap, $newCapabilities, true ) ) {
				continue;
			}
			
			$elsewhere = false;
			
			foreach ( (array) $user->roles as $otherRole ) {
				$other = $otherRole !== $roleKey ? get_role( $otherRole ) : null;
				
				if ( $other && $other->has_cap( $cap ) ) {
					$elsewhere = true;
					break;
				}
			}
			
			if ( ! $elsewhere && empty( $user->caps[ $cap ] ) ) {
				$lost[] = $cap;
			}
		}
		
		return $lost;
	}
	
	public function deleteRole( WP_REST_Request $request ) {
		$roleKey = sanitize_key( $request->get_param( 'key' ) );
		
		if ( empty( $roleKey ) ) {
			return rest_ensure_response( array( 'success' => false, 'message' => 'Role key is required.' ) );
		}
		
		if ( in_array( $roleKey, self::BUILT_IN_ROLES, true ) ) {
			return rest_ensure_response( array(
				'success' => false,
				'message' => __( 'The built-in WordPress and WooCommerce roles cannot be deleted.', 'tier-pricing-table' ),
			) );
		}
		
		$role = get_role( $roleKey );
		if ( ! $role ) {
			return rest_ensure_response( array( 'success' => false, 'message' => 'Role not found.' ) );
		}
		
		remove_role( $roleKey );
		
		return rest_ensure_response( array( 'success' => true, 'message' => 'Role deleted successfully.' ) );
	}
}
