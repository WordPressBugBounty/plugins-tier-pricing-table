<?php namespace TierPricingTable\Integrations\Plugins\Elementor;

/**
 * The Elementor widget's settings as the settings of the pricing layout: only what was chosen in the widget, so
 * everything left at "As in the plugin settings" keeps the store's setting.
 */
class WidgetSettings {

	/**
	 * Choices passed to the pricing layout as they are (empty: the store's setting).
	 */
	const PASSED_THROUGH = array(
		'quantity_type',
		'tiers_order',
		'discount_format',
		'table_style',
		'blocks_style',
		'options_style',
		'dropdown_style',
		'plain_text_style',
		'active_tier_color',
		'discount_badge_color',
		'quantity_column_title',
		'discount_column_title',
		'price_column_title',
		'options_option_text',
		'options_default_option_text',
		'plain_text_option_text',
		'plain_text_default_option_text',
	);

	/**
	 * Yes / no choices, where empty keeps the store's setting: passed to the layout as booleans.
	 */
	const SWITCHES = array(
		'show_discount_column',
		'clickable_rows',
		'update_price_on_product_page',
		'highlight_price_change',
		'show_total_price',
		'tooltip_border',
		'plain_text_show_default_option',
		'plain_text_highlight_active',
	);

	/**
	 * Yes / no choices the layout reads as "yes" / "no" text.
	 */
	const TEXT_SWITCHES = array( 'compact_layout', 'active_tier_border' );

	/**
	 * The layout's settings from the widget's: what was chosen, and only that (the rest comes from the store's
	 * settings).
	 */
	public static function toLayoutArgs( array $settings ): array {
		$args = array( 'display' => true );

		if ( ! empty( $settings['display_type'] ) ) {
			$args['display_type'] = (string) $settings['display_type'];
		}

		// an empty title keeps the store's title
		if ( isset( $settings['title'] ) && '' !== (string) $settings['title'] ) {
			$args['title'] = (string) $settings['title'];
		}

		foreach ( self::PASSED_THROUGH as $key ) {
			if ( isset( $settings[ $key ] ) && '' !== (string) $settings[ $key ] ) {
				$args[ $key ] = (string) $settings[ $key ];
			}
		}

		foreach ( self::SWITCHES as $key ) {
			if ( isset( $settings[ $key ] ) && in_array( $settings[ $key ], array( 'yes', 'no' ), true ) ) {
				$args[ $key ] = 'yes' === $settings[ $key ];
			}
		}

		// the table layouts show the discount column while it has a heading (as with the plugin's own settings)
		if ( isset( $args['show_discount_column'] ) && false === $args['show_discount_column'] ) {
			$args['discount_column_title'] = '';
		}

		foreach ( self::TEXT_SWITCHES as $key ) {
			if ( isset( $settings[ $key ] ) && in_array( $settings[ $key ], array( 'yes', 'no' ), true ) ) {
				$args[ $key ] = $settings[ $key ];
			}
		}

		if ( isset( $settings['tiers_limit'] ) && '' !== (string) $settings['tiers_limit'] && (int) $settings['tiers_limit'] > 0 ) {
			$args['tiers_limit'] = (int) $settings['tiers_limit'];
		}

		foreach ( array( 'quantity_measurement_singular', 'quantity_measurement_plural' ) as $key ) {
			if ( isset( $settings[ $key ] ) && '' !== (string) $settings[ $key ] ) {
				$args[ $key ] = (string) $settings[ $key ];
			}
		}

		// the switches of the options layout (Elementor's switcher: "yes" or empty)
		foreach ( array( 'options_show_total', 'options_show_original_product_price', 'options_show_default_option' ) as $key ) {
			$args[ $key ] = isset( $settings[ $key ] ) && 'yes' === $settings[ $key ];
		}

		return $args;
	}
}
