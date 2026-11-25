<?php namespace TierPricingTable\Integrations\Themes;

class Astra {

	public function __construct() {

		add_action( 'wp_head', function () {
			?>
			<!--Compatibility with Astra theme-->
			<style>
				.tiered-pricing-table tbody td {
					padding-left: 15px !important;
				}
			</style>
			<?php
		} );

		add_filter( 'tiered_pricing_table/layout_preview/inline_styles', array( $this, 'addPreviewColors' ) );
	}

	/**
	 * The layout preview draws the table with Astra's lines: Astra's table rules use its colour variables (the
	 * palette and the border colour), which it prints inline on the storefront only.
	 *
	 * @param  string  $css  The preview's inline CSS.
	 */
	public function addPreviewColors( $css ): string {
		$variables = array();

		if ( class_exists( 'Astra_Global_Palette' ) && method_exists( 'Astra_Global_Palette', 'generate_global_palette_style' ) ) {
			$variables = (array) \Astra_Global_Palette::generate_global_palette_style();
		}

		if ( function_exists( 'astra_get_option' ) ) {
			$variables['--ast-border-color'] = astra_get_option( 'border-color', '#dddddd' );
		}

		$declarations = '';

		foreach ( $variables as $name => $value ) {
			// theme settings: only custom property names and colour values (hex, rgb(), var()) get through
			if ( is_string( $value ) && preg_match( '/^--[\w-]+$/', (string) $name ) && preg_match( '/^[#\w\s(),.%-]+$/', $value ) ) {
				$declarations .= $name . ':' . $value . ';';
			}
		}

		return $declarations ? (string) $css . "\n:root{" . $declarations . '}' : (string) $css;
	}
}
