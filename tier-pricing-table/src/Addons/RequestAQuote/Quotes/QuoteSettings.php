<?php namespace TierPricingTable\Addons\RequestAQuote\Quotes;

/**
 * How quotes are sent and followed up: kept with the other quote settings (the "Settings" screen of Request a
 * quote), each read with its default.
 */
class QuoteSettings {

	const OPTION = 'tier_pricing_table_quote_global_settings';

	const PO_OFF      = 'off';
	const PO_OPTIONAL = 'optional';
	const PO_REQUIRED = 'required';

	/**
	 * Keys and defaults of the quote settings, for the settings screen and the save endpoint.
	 *
	 * @return array<string, mixed>
	 */
	public static function getDefaults(): array {
		return array(
			'quote_valid_days'            => 30,
			'quote_reminder_days'         => 3,
			'quote_owner_reminder_hours'  => 48,
			'quote_payment_methods'       => array(),
			'quote_po_number'             => self::PO_OFF,
			'quote_my_account'            => true,
		);
	}

	/**
	 * The stored value of a quote setting, or its default.
	 *
	 * @param  string  $key
	 *
	 * @return mixed
	 */
	protected static function get( string $key ) {
		$settings = get_option( self::OPTION, array() );
		$defaults = self::getDefaults();

		if ( is_array( $settings ) && array_key_exists( $key, $settings ) ) {
			return $settings[ $key ];
		}

		return $defaults[ $key ] ?? null;
	}

	/**
	 * Days a new quote stays open; 0 means no end date unless one is set on the quote.
	 */
	public static function getValidDays(): int {
		return self::clampInt( self::get( 'quote_valid_days' ), 0, 365, 30 );
	}

	/**
	 * Days before the end date the customer is reminded; 0 means no reminder.
	 */
	public static function getReminderDays(): int {
		return self::clampInt( self::get( 'quote_reminder_days' ), 0, 60, 3 );
	}

	/**
	 * Hours after which the store is reminded of a request nobody has answered; 0 means never.
	 */
	public static function getOwnerReminderHours(): int {
		return self::clampInt( self::get( 'quote_owner_reminder_hours' ), 0, 720, 48 );
	}

	/**
	 * Payment methods a quote may be paid with; empty means every method the checkout offers.
	 *
	 * @return string[]
	 */
	public static function getPaymentMethods(): array {
		$methods = self::get( 'quote_payment_methods' );

		return is_array( $methods ) ? array_values( array_filter( array_map( 'sanitize_key', $methods ) ) ) : array();
	}

	/**
	 * Whether the payment page asks for a purchase order number: off, optional or required.
	 */
	public static function getPoNumberMode(): string {
		$mode = (string) self::get( 'quote_po_number' );

		return in_array( $mode, array( self::PO_OFF, self::PO_OPTIONAL, self::PO_REQUIRED ), true ) ? $mode : self::PO_OFF;
	}

	public static function isMyAccountEnabled(): bool {
		return (bool) self::get( 'quote_my_account' );
	}

	/**
	 * The quote settings in a request to save the settings, cleaned. Other keys are left to the caller.
	 *
	 * @param  array  $settings
	 *
	 * @return array
	 */
	public static function sanitize( array $settings ): array {
		$limits = array(
			'quote_valid_days'           => array( 0, 365, 30 ),
			'quote_reminder_days'        => array( 0, 60, 3 ),
			'quote_owner_reminder_hours' => array( 0, 720, 48 ),
		);

		foreach ( $limits as $key => $range ) {
			if ( array_key_exists( $key, $settings ) ) {
				$settings[ $key ] = self::clampInt( $settings[ $key ], $range[0], $range[1], $range[2] );
			}
		}

		if ( array_key_exists( 'quote_payment_methods', $settings ) ) {
			$methods = is_array( $settings['quote_payment_methods'] ) ? $settings['quote_payment_methods'] : array();

			$settings['quote_payment_methods'] = array_values( array_unique( array_filter( array_map( function ( $method ) {
				return is_scalar( $method ) ? sanitize_key( (string) $method ) : '';
			}, $methods ) ) ) );
		}

		if ( array_key_exists( 'quote_po_number', $settings ) ) {
			$mode = is_scalar( $settings['quote_po_number'] ) ? (string) $settings['quote_po_number'] : '';

			$settings['quote_po_number'] = in_array( $mode, array( self::PO_OFF, self::PO_OPTIONAL, self::PO_REQUIRED ), true ) ? $mode : self::PO_OFF;
		}

		if ( array_key_exists( 'quote_my_account', $settings ) ) {
			$settings['quote_my_account'] = (bool) $settings['quote_my_account'];
		}

		return $settings;
	}

	/**
	 * A whole number within the range; anything else gives the default.
	 *
	 * @param  mixed  $value
	 */
	public static function clampInt( $value, int $min, int $max, int $default ): int {
		if ( ! is_numeric( $value ) ) {
			return $default;
		}

		return max( $min, min( $max, (int) $value ) );
	}
}
