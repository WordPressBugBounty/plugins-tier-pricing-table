<?php namespace TierPricingTable\Core;

use TierPricingTable\TierPricingTablePlugin;

/**
 * The part of a price cache key that tells one customer apart from the others with the same roles.
 *
 * Cached prices (WooCommerce's price ranges of variable products, the plugin's own product data) are kept per role:
 * customers with the same roles share one entry. A customer named in a pricing rule, or with prices of their own on
 * products, can see other prices than the rest of their role, so their prices are kept under a key of their own.
 * Every other customer keeps sharing the entries of their roles, and a visitor has no key.
 *
 * The modules that give customers prices of their own answer through a filter, from data they hold in memory
 * already (the rules in force, an autoloaded list), so the check runs no query. The answer is kept for the request.
 */
class CustomerCacheKey {

	/**
	 * The key by user ID ('' for a customer who shares their role's prices).
	 *
	 * @var array<int, string>
	 */
	protected static $keys = array();

	/**
	 * The key of the customer whose prices are calculated, or '' when they share the prices of their roles.
	 */
	public static function get(): string {
		$userId = (int) TierPricingTablePlugin::getCurrentUser()->ID;

		if ( $userId < 1 ) {
			return '';
		}

		if ( ! isset( self::$keys[ $userId ] ) ) {
			/**
			 * Whether the customer can see other prices than the customers with the same roles: then their cached
			 * prices are kept apart. Code that prices single customers returns true for them.
			 *
			 * @param  bool  $specific
			 * @param  int  $userId
			 */
			$specific = (bool) apply_filters( 'tiered_pricing_table/cache/customer_specific_prices', false, $userId );

			self::$keys[ $userId ] = $specific ? 'customer:' . $userId : '';
		}

		return self::$keys[ $userId ];
	}

	/**
	 * Ask again (the data behind the answer changed during the request).
	 */
	public static function forget() {
		self::$keys = array();
	}
}
