<?php namespace TierPricingTable\Services\API\ProductFields;

/**
 * Tiers sent through the REST API, checked as the product editor keeps them: a whole quantity of 2 or more, and a
 * price above zero (fixed prices), a discount above 0 and below 100 (percentage discounts) or an amount above zero
 * (amount discounts).
 */
class TierRules {

	/**
	 * @param  mixed  $rules  Quantity => price, discount or amount.
	 * @param  string  $type  fixed, percentage or amount.
	 */
	public static function isValid( $rules, string $type ): bool {
		if ( ! is_array( $rules ) ) {
			return false;
		}

		foreach ( $rules as $quantity => $value ) {
			if ( ! self::isValidTier( $quantity, $value, $type ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The valid tiers only, as the plugin stores them: quantity => value.
	 *
	 * @param  mixed  $rules
	 * @param  string  $type
	 *
	 * @return array<int, float>
	 */
	public static function sanitize( $rules, string $type ): array {
		$sanitized = array();

		foreach ( is_array( $rules ) ? $rules : array() as $quantity => $value ) {
			if ( self::isValidTier( $quantity, $value, $type ) ) {
				$sanitized[ (int) $quantity ] = (float) $value;
			}
		}

		return $sanitized;
	}

	/**
	 * @param  mixed  $quantity
	 * @param  mixed  $value
	 * @param  string  $type
	 */
	public static function isValidTier( $quantity, $value, string $type ): bool {
		// JSON object keys reach PHP as numbers when they are whole numbers
		$isWholeNumber = is_int( $quantity ) || ( is_string( $quantity ) && ctype_digit( $quantity ) );

		if ( ! $isWholeNumber || (int) $quantity < 2 || ! is_numeric( $value ) ) {
			return false;
		}

		$value = (float) $value;

		if ( 'percentage' === $type ) {
			return $value > 0 && $value < 100;
		}

		return $value > 0;
	}

	/**
	 * What a field of the given tier type needs, for the error message.
	 */
	public static function getRequirement( string $type ): string {
		if ( 'percentage' === $type ) {
			return __( 'Every tier needs a whole quantity of 2 or more and a discount above 0 and below 100.', 'tier-pricing-table' );
		}

		if ( 'amount' === $type ) {
			return __( 'Every tier needs a whole quantity of 2 or more and an amount above zero.', 'tier-pricing-table' );
		}

		return __( 'Every tier needs a whole quantity of 2 or more and a price above zero.', 'tier-pricing-table' );
	}
}
