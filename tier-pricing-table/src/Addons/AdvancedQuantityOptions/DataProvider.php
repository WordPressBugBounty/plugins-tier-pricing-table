<?php namespace TierPricingTable\Addons\AdvancedQuantityOptions;

use TierPricingTable\Forms\Form;
use TierPricingTable\TierPricingTablePlugin;

class DataProvider {
	
	protected static $cache = array();

	protected static $watching = false;

	/**
	 * Limits written in this request in any way (an import, a save) are read again.
	 */
	protected static function watch() {
		if ( self::$watching ) {
			return;
		}

		self::$watching = true;

		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, function ( $metaId, $objectId, $metaKey ) {
				if ( self::$cache && false !== strpos( (string) $metaKey, '_tiered_pricing_' ) ) {
					self::$cache = array();
				}
			}, 10, 3 );
		}
	}
	
	protected static function sanitize( $type, $value ) {
		
		switch ( $type ) {
			case 'maximum':
				if ( Form::isEmpty( $value ) ) {
					return null;
				}
				
				return max( intval( $value ), 1 );
			case 'group_of':
				if ( Form::isEmpty( $value ) ) {
					return null;
				}
				
				return max( intval( $value ), 2 );
			default:
				return null;
		}
	}
	
	protected static function update( $productId, $type, $value, $role = false ) {
		$metaKey = self::getMetaKey( $type, $role );
		
		$value = self::sanitize( $type, $value );
		
		if ( $metaKey ) {
			update_post_meta( $productId, $metaKey, $value );

			// values read in this request (a variation's come from its parent) are read again
			self::$cache = array();
		}
	}
	
	public static function getMetaKey( $type, $role = false ) {
		$role = $role ? "_{$role}" : '';
		
		switch ( $type ) {
			case 'maximum':
				return "{$role}" . '_tiered_pricing_' . AdvancedQuantityOptionsAddon::MAXIMUM_QUANTITY_BASE_META_KEY;
			case 'group_of':
				return "{$role}" . '_tiered_pricing_' . AdvancedQuantityOptionsAddon::GROUP_OF_QUANTITY_BASE_META_KEY;
			default:
				return false;
		}
	}
	
	protected static function get( $productId, $type, $role = false, $context = 'view' ) {
		$cacheKey = $productId . $role;

		self::watch();
		
		// "no value" is cached too: most products have no limits, and isset() would read them again on every call
		if ( isset( self::$cache[ $cacheKey ] ) && array_key_exists( $type, self::$cache[ $cacheKey ] ) ) {
			$value = self::$cache[ $cacheKey ][ $type ];
		} else {
			$metaKey = self::getMetaKey( $type, $role );
			
			$value = get_post_meta( $productId, $metaKey, true );
			
			// If product is a variation - check for parent level value (found without building the product)
			if ( Form::isEmpty( $value ) && 'edit' !== $context ) {
				$parentId = 'product_variation' === get_post_type( $productId ) ? (int) wp_get_post_parent_id( $productId ) : 0;

				if ( $parentId > 0 ) {
					$value = self::get( $parentId, $type, $role, 'edit' );
				}
			}
			
			self::$cache[ $cacheKey ][ $type ] = $value;
		}
		
		$value = Form::isEmpty( $value ) ? null : $value;
		
		if ( 'edit' !== $context ) {
			return apply_filters( 'tiered_pricing_table/advanced_quantity/get_' . $type, $value, $productId, $role );
		}
		
		return $value;
	}
	
	public static function updateMaximumQuantity( $productId, $value, $role = false ) {
		self::update( $productId, 'maximum', $value, $role );
	}
	
	public static function updateGroupOfQuantity( $productId, $value, $role = false ) {
		self::update( $productId, 'group_of', $value, $role );
	}
	
	public static function getMaximumQuantity( $productId, $role = false, $context = 'view' ) {
		return self::get( $productId, 'maximum', $role, $context );
	}
	
	public static function getGroupOfQuantity( $productId, $role = false, $context = 'view' ) {
		return self::get( $productId, 'group_of', $role, $context );
	}
	
	public static function updateFromRequest(
		$fieldToUpdate,
		$entityId,
		$role = null,
		$loop = null,
		$customPrefix = null
	) {
		$base = array(
			'maximum'  => AdvancedQuantityOptionsAddon::MAXIMUM_QUANTITY_BASE_META_KEY,
			'group_of' => AdvancedQuantityOptionsAddon::GROUP_OF_QUANTITY_BASE_META_KEY,
		);
		
		if ( ! isset( $base[ $fieldToUpdate ] ) ) {
			return;
		}
		
		$value = Form::getFieldValue( $base[ $fieldToUpdate ], $role, $loop, $customPrefix );
		
		self::update( $entityId, $fieldToUpdate, $value, $role );
	}
	
}
