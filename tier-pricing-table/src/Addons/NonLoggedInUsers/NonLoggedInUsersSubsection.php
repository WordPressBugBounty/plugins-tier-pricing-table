<?php namespace TierPricingTable\Addons\NonLoggedInUsers;

use TierPricingTable\Settings\CustomOptions\TPTCheckboxListOption;
use TierPricingTable\Settings\CustomOptions\TPTSwitchOption;
use TierPricingTable\Settings\CustomOptions\TPTTextTemplate;
use TierPricingTable\Settings\Sections\SubsectionAbstract;
use TierPricingTable\Settings\Settings;

class NonLoggedInUsersSubsection extends SubsectionAbstract {
	
	public function getTitle(): string {
		return __( 'Prices and purchasing', 'tier-pricing-table' );
	}
	
	public function getDescription(): string {
		return __( 'Hide prices from guests or from customers without a chosen role, and require guests to log in to buy.',
			'tier-pricing-table' );
	}
	
	// the slug of the former "Guest Users" group: stored settings and the settings script keep working
	public function getSlug(): string {
		return 'non-logged-in-users';
	}
	
	public function getSettings(): array {
		return array(
			array(
				'title'    => __( 'Require login to purchase', 'tier-pricing-table' ),
				'id'       => Settings::SETTINGS_PREFIX . 'non_logged_in_users_prevent_purchase',
				'type'     => TPTSwitchOption::FIELD_TYPE,
				'default'  => 'no',
				'desc_tip' => false,
			),

			array(
				'title'    => __( 'Login link instead of the buy button', 'tier-pricing-table' ),
				'id'       => Settings::SETTINGS_PREFIX . GuestLoginLink::OPTION,
				'type'     => TPTSwitchOption::FIELD_TYPE,
				'default'  => 'no',
				'desc'     => __( 'Guests see a link to the login page instead of the quantity box and the add to cart button. After logging in, they come back to the product.',
					'tier-pricing-table' ),
				'desc_tip' => false,
			),

			array(
				'title'       => __( 'Guest add-to-cart label', 'tier-pricing-table' ),
				'id'          => Settings::SETTINGS_PREFIX . 'non_logged_in_users_add_to_cart_label',
				'type'        => 'text',
				'default'     => '',
				'desc'        => __( 'The text of the add to cart button, or of the login link, for guests.',
					'tier-pricing-table' ),
				'placeholder' => __( 'Leave empty to keep default', 'tier-pricing-table' ),
				'desc_tip'    => false,
			),
			
			array(
				'title'        => __( 'Guest purchase error message', 'tier-pricing-table' ),
				'id'           => Settings::SETTINGS_PREFIX . 'non_logged_in_users_purchase_message',
				'type'         => TPTTextTemplate::FIELD_TYPE,
				'placeholders' => array(),
				// translators: %s: login page url
				'default'      => sprintf( __( 'Please enter %s to make a purchase.', 'tier-pricing-table' ),
					sprintf( '<a href="%s">%s</a>', wc_get_account_endpoint_url( 'dashboard' ),
						__( 'your account', 'tier-pricing-table' ) ) ),
			),
			
			array(
				'title'    => __( 'Hide prices for guests', 'tier-pricing-table' ),
				'id'       => Settings::SETTINGS_PREFIX . 'non_logged_in_users_hide_prices',
				'type'     => TPTSwitchOption::FIELD_TYPE,
				'default'  => 'no',
				'desc_tip' => false,
			),
			array(
				'title'        => __( 'Guest price message', 'tier-pricing-table' ),
				'id'           => Settings::SETTINGS_PREFIX . 'non_logged_in_users_price_message',
				'type'         => TPTTextTemplate::FIELD_TYPE,
				'description'  => __( 'This message will be displayed instead of the price for non-logged-in users.',
					'tier-pricing-table' ),
				'placeholders' => array(),
				// translators: %s: login page url
				'default'      => sprintf( __( '%s to see prices', 'tier-pricing-table' ),
					sprintf( '<a href="%s">%s</a>', wc_get_account_endpoint_url( 'dashboard' ),
						__( 'Log in', 'tier-pricing-table' ) ) ),
			),

			array(
				'title'             => __( 'Show prices only for', 'tier-pricing-table' ),
				'id'                => GuestScope::optionId( 'price_roles' ),
				'type'              => TPTCheckboxListOption::FIELD_TYPE,
				'display'           => 'select',
				'options'           => $this->getRoleOptions(),
				'placeholder'       => __( 'Everyone who is logged in', 'tier-pricing-table' ),
				'default'           => '',
				'desc'              => __( 'Logged-in customers with other roles see the message below instead of the prices and cannot buy those products. Shop managers always see prices.', 'tier-pricing-table' ),
				// premium, like the product and category choice
				'custom_attributes' => array( 'data-tiered-pricing-premium-option' => true ),
			),
			array(
				'title'        => __( 'Message for other customers', 'tier-pricing-table' ),
				'id'           => GuestScope::optionId( 'other_roles_message' ),
				'type'         => TPTTextTemplate::FIELD_TYPE,
				'placeholders' => array(),
				'default'      => NonLoggedInUsersService::getOtherRolesMessageDefault(),
			),

			array(
				'title'   => __( 'Apply to', 'tier-pricing-table' ),
				'id'      => GuestScope::optionId( 'scope' ),
				'type'    => 'select',
				'default' => GuestScope::ALL,
				'options' => array(
					GuestScope::ALL      => __( 'All products', 'tier-pricing-table' ),
					GuestScope::SELECTED => __( 'Chosen products and categories', 'tier-pricing-table' ),
				),
				'desc'    => __( 'Which products the options above apply to.', 'tier-pricing-table' ),
			),
			array(
				'title'       => __( 'Products', 'tier-pricing-table' ),
				'id'          => GuestScope::optionId( 'scope_products' ),
				// chosen products and categories are premium (GuestScope::isSelected()): the free version labels these two
				'custom_attributes' => array( 'data-tiered-pricing-premium-option' => true ),
				'type'        => TPTCheckboxListOption::FIELD_TYPE,
				'display'     => 'product-search',
				'placeholder' => __( 'Search for a product…', 'tier-pricing-table' ),
				'default'     => '',
			),
			array(
				'title'       => __( 'Categories', 'tier-pricing-table' ),
				'id'          => GuestScope::optionId( 'scope_categories' ),
				'custom_attributes' => array( 'data-tiered-pricing-premium-option' => true ),
				'type'        => TPTCheckboxListOption::FIELD_TYPE,
				'display'     => 'category-search',
				'placeholder' => __( 'Search for a category…', 'tier-pricing-table' ),
				'default'     => '',
				'desc'        => __( 'A category includes its subcategories. With nothing chosen, no product is affected.', 'tier-pricing-table' ),
			),
		);
	}

	/**
	 * The customer roles "Show prices only for" can name (guests never get the hidden prices).
	 *
	 * @return array<string, string>
	 */
	protected function getRoleOptions(): array {
		$options = Roles::getOptions();

		unset( $options[ Roles::GUEST ] );

		return $options;
	}
}
