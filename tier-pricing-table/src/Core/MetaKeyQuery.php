<?php namespace TierPricingTable\Core;

use TierPricingTable\Addons\RoleBasedPricing\RoleBasedPriceManager;

/**
 * Finds the plugin's product meta in the postmeta table with the meta_key index.
 *
 * Many of the plugin's settings are stored for the product itself, for each role and for each customer:
 * "_tiered_price_minimum_qty", "_wholesale_tiered_price_minimum_qty", "_user_12_tiered_price_minimum_qty". A query that
 * matches them with a pattern starting with "%" cannot use the index and reads the whole table, which takes minutes on
 * a store with millions of meta rows. This lists the product and role keys instead, and reaches the customer keys by
 * their fixed "_user_" prefix: both are index lookups.
 */
class MetaKeyQuery {

	/**
	 * A WHERE condition (prepared, without the WHERE) on meta_key for these keys.
	 *
	 * @param  string[]  $suffixes  The keys as stored for the product itself, such as "_tiered_price_minimum_qty".
	 * @param  bool  $product  Include the product's own keys (the suffixes themselves).
	 * @param  string  $column  The meta_key column, with a table alias when the query joins.
	 */
	public static function condition( array $suffixes, bool $product = true, string $column = 'meta_key' ): string {
		global $wpdb;

		$keys     = array();
		$patterns = array();

		foreach ( $suffixes as $suffix ) {
			$suffix = (string) $suffix;

			if ( $product ) {
				$keys[] = $suffix;
			}

			foreach ( self::getRoles() as $role ) {
				$keys[] = '_' . $role . $suffix;
			}

			$patterns[] = $wpdb->esc_like( '_user_' ) . '%' . $wpdb->esc_like( $suffix );
		}

		$keys  = array_values( array_unique( $keys ) );
		$parts = array();

		if ( $keys ) {
			$parts[] = $wpdb->prepare( "{$column} IN (" . implode( ', ', array_fill( 0, count( $keys ), '%s' ) ) . ')', $keys ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		foreach ( $patterns as $pattern ) {
			$parts[] = $wpdb->prepare( "{$column} LIKE %s", $pattern ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		return '( ' . implode( ' OR ', $parts ) . ' )';
	}

	/**
	 * The store's roles and the visitors' pseudo role.
	 *
	 * @return string[]
	 */
	public static function getRoles(): array {
		$wpRoles = function_exists( 'wp_roles' ) ? wp_roles() : null;
		$roles   = is_object( $wpRoles ) && isset( $wpRoles->roles ) && is_array( $wpRoles->roles ) ? array_keys( $wpRoles->roles ) : array();

		// role prices can be set for visitors too
		$roles[] = RoleBasedPriceManager::GUEST_ROLE;

		return array_values( array_unique( array_filter( array_map( 'strval', $roles ), 'strlen' ) ) );
	}
}
