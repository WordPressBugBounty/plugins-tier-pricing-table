<?php namespace TierPricingTable\Addons\RequestAQuote\Quotes;

use TierPricingTable\Core\ServiceContainer;

/**
 * Templates of the quote pages, in the module's views folder. A theme can override them in
 * yourtheme/tiered-pricing-table/<template>.
 */
class QuoteViews {

	public static function getPath(): string {
		return dirname( __DIR__ ) . '/views/';
	}

	public static function include( string $template, array $variables = array() ) {
		ServiceContainer::getInstance()->getFileManager()->includeTemplate( $template, $variables, self::getPath() );
	}

	/**
	 * A template as a string (not a shortcode: the templates escape what they print).
	 */
	public static function render( string $template, array $variables = array() ): string {
		return ServiceContainer::getInstance()->getFileManager()->renderTemplate( $template, $variables, self::getPath() ); // nosemgrep
	}
}
