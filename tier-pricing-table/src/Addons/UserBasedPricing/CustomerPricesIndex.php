<?php namespace TierPricingTable\Addons\UserBasedPricing;

use TierPricingTable\Core\CustomerCacheKey;
use TierPricingTable\Core\ProductData;

/**
 * The customers who have prices of their own on products (customer prices), kept in an autoloaded option: a request
 * learns whether the current customer is one of them without a database query.
 *
 * A customer's prices are product meta named after them ("_user_{ID}_..."). A customer is added to the list when such
 * meta is saved, also while the module is off, so the list is complete when it is switched on. Nobody is removed when
 * their prices are deleted: a customer on the list without prices only gets cache entries of their own. The list is
 * built from the product meta when there is none, again after a day (meta written past the hooks, a database edited
 * directly), and after the plugin's cache is purged.
 */
class CustomerPricesIndex {

	const OPTION = 'tpt_customer_price_users';

	/**
	 * How long a built list is used before it is built again, in seconds.
	 */
	const LIFETIME = DAY_IN_SECONDS;

	/**
	 * The list read in this request, by user ID.
	 *
	 * @var array<int, true>|null
	 */
	protected static $ids = null;

	protected static $watching = false;

	public static function has( int $userId ): bool {
		return $userId > 0 && isset( self::getIds()[ $userId ] );
	}

	/**
	 * @return array<int, true>
	 */
	public static function getIds(): array {
		if ( null === self::$ids ) {
			$stored = get_option( self::OPTION, null );

			if ( self::isFresh( $stored ) ) {
				self::$ids = array_fill_keys( array_map( 'intval', $stored['ids'] ), true );
			} else {
				self::$ids = self::build();
			}
		}

		return self::$ids;
	}

	/**
	 * The customer a meta key holds prices for, or 0 when it is not a customer price.
	 */
	public static function customerOf( string $metaKey ): int {
		if ( 0 !== strpos( $metaKey, '_user_' ) || ! preg_match( '/^_user_(\d+)_/', $metaKey, $matches ) ) {
			return 0;
		}

		return ProductData::isOwnKey( $metaKey ) ? (int) $matches[1] : 0;
	}

	public static function clear() {
		self::$ids = null;

		delete_option( self::OPTION );
		CustomerCacheKey::forget();
	}

	/**
	 * Keep the list up to date with the customer prices saved.
	 */
	public static function watch() {
		if ( self::$watching ) {
			return;
		}

		self::$watching = true;

		foreach ( array( 'added_post_meta', 'updated_post_meta' ) as $hook ) {
			add_action( $hook, function ( $metaId, $objectId, $metaKey ) {
				$userId = self::customerOf( (string) $metaKey );

				if ( $userId ) {
					self::add( $userId );
				}
			}, 10, 3 );
		}

		// purging the plugin's cache starts the list afresh too
		add_action( 'tiered_pricing_table/cache/purged', array( self::class, 'clear' ) );
	}

	protected static function add( int $userId ) {
		$stored = get_option( self::OPTION, null );

		// no list yet: the next request that needs one builds it, with this customer
		if ( ! is_array( $stored ) || ! isset( $stored['ids'] ) || ! is_array( $stored['ids'] ) ) {
			return;
		}

		if ( in_array( $userId, array_map( 'intval', $stored['ids'] ), true ) ) {
			return;
		}

		$stored['ids'][] = $userId;

		update_option( self::OPTION, $stored, true );

		self::$ids = null;
		CustomerCacheKey::forget();
	}

	/**
	 * @return array<int, true>
	 */
	protected static function build(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- customer prices are stored under one key per customer: the keys are listed by pattern, and the result is kept in the index option
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( '_user_' ) . '%' ) );

		$ids = array();

		foreach ( (array) $keys as $key ) {
			$userId = self::customerOf( (string) $key );

			if ( $userId ) {
				$ids[ $userId ] = true;
			}
		}

		update_option( self::OPTION, array( 'ids' => array_keys( $ids ), 'built' => time() ), true );

		return $ids;
	}

	/**
	 * @param  mixed  $stored
	 */
	protected static function isFresh( $stored ): bool {
		return is_array( $stored ) && isset( $stored['ids'], $stored['built'] ) && is_array( $stored['ids'] )
		       && time() - (int) $stored['built'] < self::LIFETIME;
	}
}
