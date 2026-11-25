<?php namespace TierPricingTable\Core;

/**
 * Whether a product, or the product a variation belongs to, holds any of the plugin's own data: tiers, role or customer
 * prices, quantity limits, tier labels, quote settings. It is read from the product's meta, which WordPress has
 * usually loaded with the product already, and remembered for the request only.
 *
 * Code whose data lives on products returns at once for a product without any, instead of building the product
 * object and looking up its keys one by one: on a store where most products have no tiers, that is most of the
 * plugin's work on a shop page.
 */
class ProductData {

	/**
	 * @var array<int, bool>
	 */
	protected static $cache = array();

	/**
	 * Whether a post's own meta holds keys of the plugin, by post id.
	 *
	 * @var array<int, bool>
	 */
	protected static $own = array();

	protected static $watching = false;

	/**
	 * @param  int  $productId
	 * @param  ?int  $parentId  The product's parent when the caller knows it (0: none), so it is not looked up.
	 */
	public static function has( int $productId, ?int $parentId = null ): bool {
		if ( $productId < 1 ) {
			return false;
		}

		if ( ! isset( self::$cache[ $productId ] ) ) {
			self::watch();

			$has = self::ownHas( $productId );

			if ( ! $has ) {
				$parentId = null === $parentId ? (int) wp_get_post_parent_id( $productId ) : $parentId;
				$has      = $parentId > 0 && self::ownHas( $parentId );
			}

			/**
			 * Whether the plugin's code that reads product data runs for this product. True makes it run whatever
			 * the product's meta holds (for code that supplies tiers to products through the plugin's filters).
			 *
			 * @param  bool  $has  The product or its parent has meta of the plugin.
			 * @param  int  $productId
			 */
			self::$cache[ $productId ] = (bool) apply_filters( 'tiered_pricing_table/product_data/has', $has, $productId );
		}

		return self::$cache[ $productId ];
	}

	/**
	 * A meta key of the plugin: tiers and their type, role and customer variants (prefixed with the role or the
	 * customer), quantity limits, tier labels, quote settings.
	 */
	public static function isOwnKey( string $key ): bool {
		return false !== strpos( $key, 'price_rules' )
		       || false !== strpos( $key, 'tiered_price' )
		       || false !== strpos( $key, 'tiered_pricing' )
		       || false !== strpos( $key, 'tier_pricing_table' )
		       || 0 === strpos( $key, '_tpt_' );
	}

	/**
	 * Whether a list of meta keys (after a filter that lets code add keys) holds the plugin's keys only: then a
	 * product without data of the plugin has none of them either.
	 *
	 * @param  string[]  $keys
	 */
	public static function areOwnKeys( array $keys ): bool {
		foreach ( $keys as $key ) {
			if ( ! is_string( $key ) || ! self::isOwnKey( $key ) ) {
				return false;
			}
		}

		return true;
	}

	public static function forget() {
		self::$cache = array();
		self::$own   = array();
	}

	protected static function ownHas( int $postId ): bool {
		if ( isset( self::$own[ $postId ] ) ) {
			return self::$own[ $postId ];
		}

		$meta = get_post_meta( $postId, '', false );
		$has  = false;

		// all the meta comes back as an array; anything else is unknown, and unknown counts as data
		if ( ! is_array( $meta ) ) {
			$has = true;
		} else {
			foreach ( array_keys( $meta ) as $key ) {
				if ( self::isOwnKey( (string) $key ) ) {
					$has = true;
					break;
				}
			}
		}

		self::$own[ $postId ] = $has;

		return $has;
	}

	/**
	 * Data saved during the request is seen at once.
	 */
	protected static function watch() {
		if ( self::$watching ) {
			return;
		}

		self::$watching = true;

		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, function ( $metaId, $objectId, $metaKey ) {
				if ( ( self::$cache || self::$own ) && self::isOwnKey( (string) $metaKey ) ) {
					self::forget();
				}
			}, 10, 3 );
		}
	}
}
