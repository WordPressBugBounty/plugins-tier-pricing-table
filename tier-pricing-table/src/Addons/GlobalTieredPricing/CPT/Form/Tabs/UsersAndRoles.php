<?php namespace TierPricingTable\Addons\GlobalTieredPricing\CPT\Form\Tabs;

use TierPricingTable\Addons\GlobalTieredPricing\CPT\Form\FormTab;
use TierPricingTable\Addons\GlobalTieredPricing\Formatter;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Core\ServiceContainer;

class UsersAndRoles extends FormTab {

	public function getId(): string {
		return 'user-and-roles';
	}

	public function getTitle(): string {
		return __( 'Users & Roles', 'tier-pricing-table' );
	}

	public function getDescription(): string {
		return __( 'Select the users or roles this rule applies to', 'tier-pricing-table' );
	}

	public function getKinds(): array {
		return GlobalPricingRule::getKinds();
	}

	public function render( GlobalPricingRule $pricingRule ) {
		$this->renderSectionTitle( __( 'Applies to users', 'tier-pricing-table' ) );

		// one hint per rule type: the form shows the one matching the type picked in the status box
		$this->renderKindNote( GlobalPricingRule::KIND_ORDER, __( 'The discount is given to these customers; leave roles and customers empty for everyone, except those in the Exclusions section. When several cart rules match a customer, the one with the higher priority applies, one discount per cart.', 'tier-pricing-table' ) );
		$this->renderKindNote( GlobalPricingRule::KIND_BOGO, __( 'The free items are given to these customers; leave roles and customers empty for everyone, except those in the Exclusions section. Every offer that matches a cart gives its free items.', 'tier-pricing-table' ) );

		$deletedRoles = $pricingRule->getDeletedIncludedRoles();

		if ( $deletedRoles ) {
			$this->renderHint( $pricingRule->isLimitedToDeletedRoles()
				/* translators: %s: role keys */
				? sprintf( __( 'The rule is limited to roles the store no longer has: %s. It applies to nobody until you choose roles or customers. Remove the deleted roles to apply it to all customers.', 'tier-pricing-table' ), esc_html( implode( ', ', $deletedRoles ) ) )
				/* translators: %s: role keys */
				: sprintf( __( 'The store no longer has the roles %s: no customer gets the rule through them.', 'tier-pricing-table' ), esc_html( implode( ', ', $deletedRoles ) ) ) );
		} elseif ( empty( $pricingRule->getIncludedUserRoles() ) && empty( $pricingRule->getIncludedUsers() ) ) {
			$this->renderKindNote( GlobalPricingRule::KIND_PRODUCT, __( 'Leave these empty to apply the rule to all customers, except the exclusions.', 'tier-pricing-table' ) );
		}

		$this->renderSelect2( array(
				'id'            => 'tpt_included_user_roles',
				'label'         => __( 'User roles', 'tier-pricing-table' ),
				'options'       => ( function () use ( $deletedRoles ) {
					$options = array( GlobalPricingRule::GUEST_ROLE => __( 'Guests (not logged in)', 'tier-pricing-table' ) ) + array_map( function ( $WPRole ) {
						return $WPRole['name'];
					}, wp_roles()->roles );

					// the deleted roles stay chosen, so saving the rule does not turn it into a rule for everyone
					foreach ( $deletedRoles as $role ) {
						/* translators: %s: role key */
						$options[ $role ] = sprintf( __( '%s (deleted role)', 'tier-pricing-table' ), $role );
					}

					return $options;
				} )(),
				'value'         => array_merge( $pricingRule->getIncludedUserRoles(), $deletedRoles ),
				'placeholder'   => __( 'Select for a user role', 'tier-pricing-table' ),
				'css_class'     => 'tpt-select-woo',
				'desc_tip'      => false,
				'description'   => function () {
					$settingsLink = ServiceContainer::getInstance()->getSettings()->getLink();

					$settingsLink = add_query_arg( [
							'section' => 'advanced',
					], $settingsLink );

					$settingsLink .= '#roles';

					?>
					<a href="<?php echo esc_url( $settingsLink ); ?>"
					   target="_blank"><?php esc_html_e( 'Manage user roles', 'tier-pricing-table' ); ?></a>
					<?php
				},
		) );


		$this->renderSelect2( array(
				'id'            => 'tpt_included_users',
				'label'         => __( 'Customers', 'tier-pricing-table' ),
				'options'       => ( function () use ( $pricingRule ) {
					$users = [];
					foreach ( $pricingRule->getIncludedUsers() as $userId ) {
						$customer = new \WC_Customer( $userId );

						if ( $customer->get_id() ) {
							$users[ $userId ] = Formatter::formatCustomerString( $customer );
						}
					}

					return $users;
				} )(),
				'value'         => $pricingRule->getIncludedUsers(),
				'placeholder'   => __( 'Select for a customer', 'tier-pricing-table' ),
				'search_action' => 'woocommerce_json_search_tpt_customers',
				'css_class'     => 'rbp-select-woo wc-product-search',
		) );

		$hasExclusions = ! empty( $pricingRule->getExcludedUserRoles() ) ||
		                 ! empty( $pricingRule->getExcludedUsers() );
		?>
		<details class="tpt-exclusions-accordion" <?php echo $hasExclusions ? 'open' : ''; ?>>
			<summary>
				<?php echo esc_html__( 'Exclusions', 'tier-pricing-table' ); ?>
				<span class="dashicons dashicons-arrow-down-alt2 tpt-accordion-icon"></span>
			</summary>
			<div class="tpt-exclusions-accordion-content">
		<?php

		$this->renderSelect2( array(
				'id'            => 'tpt_excluded_user_roles',
				'label'         => __( 'User roles', 'tier-pricing-table' ),
				'options'       => ( function () {
					$roles = array( GlobalPricingRule::GUEST_ROLE => __( 'Guests (not logged in)', 'tier-pricing-table' ) );
					foreach ( wp_roles()->roles as $key => $WPRole ) {
						$roles[ $key ] = $WPRole['name'];
					}

					return $roles;
				} )(),
				'value'         => $pricingRule->getExcludedUserRoles(),
				'placeholder'   => __( 'Select for a user role', 'tier-pricing-table' ),
				'css_class'     => 'tpt-select-woo',
		) );

		$this->renderSelect2( array(
				'id'            => 'tpt_excluded_users',
				'label'         => __( 'Customers', 'tier-pricing-table' ),
				'options'       => ( function () use ( $pricingRule ) {
					$users = [];
					foreach ( $pricingRule->getExcludedUsers() as $userId ) {
						$customer = new \WC_Customer( $userId );

						if ( $customer->get_id() ) {
							$users[ $userId ] = Formatter::formatCustomerString( $customer );
						}
					}

					return $users;
				} )(),
				'value'         => $pricingRule->getExcludedUsers(),
				'placeholder'   => __( 'Select for a customer', 'tier-pricing-table' ),
				'search_action' => 'woocommerce_json_search_tpt_customers',
				'css_class'     => 'rbp-select-woo wc-product-search',
		) );

		?>
			</div>
		</details>
		<?php
	}

	public function getIcon(): string {
		return 'dashicons-admin-users';
	}
}
