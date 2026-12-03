<?php namespace TierPricingTable\Addons\QuickOrder;

use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Core\ServiceContainerTrait;

/**
 * The Quick Order tab while the saved form is off: what the form does, with an animated example, and the ways to
 * start (a search box, an order sheet, product cards). Choosing one switches the form on in the screen below and
 * opens its settings; nothing is saved until Save. Once the form is on (saved), the tab is the settings as always.
 *
 * The field is always in the tab's settings: whether it shows is read when it is drawn, after a save of the screen,
 * so the page that answers a Save already shows the right state.
 */
class QuickOrderEmptyState {

	use ServiceContainerTrait;

	const FIELD_TYPE = 'tpt_quick_order_empty';

	public function __construct() {
		add_action( 'woocommerce_admin_field_' . self::FIELD_TYPE, array( $this, 'render' ) );
	}

	/**
	 * Whether the tab opens on the empty screen: the saved form is off.
	 */
	public static function isShown(): bool {
		return ! QuickOrderSettingsSection::isEnabled();
	}

	/**
	 * A store that set the form up before: other forms, a page made for the form, or settings that differ from the
	 * defaults. It can switch the form back on as it was saved (a store that only saved the defaults starts fresh).
	 */
	public static function hasSavedSetup(): bool {
		if ( QuickOrderForms::getAll() || QuickOrderDisplay::getFormPage() ) {
			return true;
		}

		$defaults = QuickOrderCustomizer::getDefaults();

		foreach ( QuickOrderCustomizer::getValues() as $key => $value ) {
			if ( (string) ( $defaults[ $key ] ?? '' ) !== (string) $value ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * What the empty screen's script needs: the store's currency format, whether the plan has minimum orders (the
	 * example shows the minimum bar only then), and whether there is a saved setup to switch back on.
	 */
	public static function getConfig(): array {
		return array(
			'currency' => array(
				'symbol'            => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8' ),
				'position'          => (string) get_option( 'woocommerce_currency_pos', 'left' ),
				'decimals'          => wc_get_price_decimals(),
				'decimalSeparator'  => wc_get_price_decimal_separator(),
				'thousandSeparator' => wc_get_price_thousand_separator(),
			),
			'minimums' => self::hasMinimumOrders(),
			'returning' => self::hasSavedSetup(),
		);
	}

	/**
	 * Whether a cart rule's minimum order works on this plan (asked of a rule, as the cart asks).
	 */
	public static function hasMinimumOrders(): bool {
		$rule = GlobalPricingRule::fromArray( array(
			'kind'                   => 'order',
			'order_minimum_quantity' => 2,
		) );

		return $rule->getEffectiveOrderMinimum()['quantity'] > 0;
	}

	/**
	 * The screen's holder: the script draws the panel into it. While it shows, the tab's title, the switch, the
	 * settings and the Save button below it are hidden (by the stylesheet, so nothing flashes before the script).
	 */
	public function render() {
		if ( ! self::isShown() ) {
			return;
		}

		$this->getContainer()->getFileManager()->includeTemplate( 'admin/quick-order/empty-state.php' );
	}
}
