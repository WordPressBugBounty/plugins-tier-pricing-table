<?php namespace TierPricingTable\Addons\GlobalTieredPricing\CPT\Actions;

use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalTieredPricingCPT;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Core\AdminNotifier;
use TierPricingTable\Core\ServiceContainerTrait;

/**
 * The bulk actions of the pricing rules list: Suspend and Activate the chosen rules (the row actions for many
 * rules at once). WordPress's Bulk edit is left out: its quick fields (author, status, password) mean nothing for a
 * pricing rule.
 */
class BulkSuspendAction {

	use ServiceContainerTrait;

	const SUSPEND  = 'tpt_bulk_suspend';
	const ACTIVATE = 'tpt_bulk_activate';

	public function __construct() {
		add_filter( 'bulk_actions-edit-' . GlobalTieredPricingCPT::SLUG, array( $this, 'addActions' ) );
		add_filter( 'handle_bulk_actions-edit-' . GlobalTieredPricingCPT::SLUG, array( $this, 'handle' ), 10, 3 );
	}

	/**
	 * @param  array  $actions
	 *
	 * @return array
	 */
	public function addActions( $actions ) {
		$actions = is_array( $actions ) ? $actions : array();

		unset( $actions['edit'] );

		// the trash keeps WordPress's own Restore and Delete permanently
		$status = isset( $_REQUEST['post_status'] ) ? sanitize_key( wp_unslash( $_REQUEST['post_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the list's current view

		if ( 'trash' === $status ) {
			return $actions;
		}

		return array_merge( array(
			self::SUSPEND  => __( 'Suspend', 'tier-pricing-table' ),
			self::ACTIVATE => __( 'Activate', 'tier-pricing-table' ),
		), $actions );
	}

	/**
	 * Runs after WordPress checked the list's nonce (edit.php, check_admin_referer( 'bulk-posts' )).
	 *
	 * @param  string  $redirect
	 * @param  string  $action
	 * @param  array  $postIds
	 *
	 * @return string
	 */
	public function handle( $redirect, $action, $postIds ) {
		if ( ! in_array( $action, array( self::SUSPEND, self::ACTIVATE ), true ) ) {
			return $redirect;
		}

		$suspend = self::SUSPEND === $action;
		$changed = 0;

		foreach ( array_map( 'intval', (array) $postIds ) as $ruleId ) {
			// a pricing rule the user may edit, not any post
			if ( $ruleId < 1 || GlobalTieredPricingCPT::SLUG !== get_post_type( $ruleId ) || ! current_user_can( 'edit_post', $ruleId ) ) {
				continue;
			}

			$rule = GlobalPricingRule::build( $ruleId );

			if ( $rule->isSuspended() === $suspend ) {
				continue;
			}

			if ( $suspend ) {
				$rule->suspend();
			} else {
				$rule->reactivate();
			}

			$rule->save();
			$changed++;
		}

		if ( ! $changed ) {
			$message = $suspend
				? __( 'The chosen pricing rules were suspended already.', 'tier-pricing-table' )
				: __( 'The chosen pricing rules were active already.', 'tier-pricing-table' );
		} elseif ( $suspend ) {
			// translators: %d: how many pricing rules were suspended.
			$message = sprintf( _n( '%d pricing rule suspended.', '%d pricing rules suspended.', $changed, 'tier-pricing-table' ), $changed );
		} else {
			// translators: %d: how many pricing rules were activated.
			$message = sprintf( _n( '%d pricing rule activated.', '%d pricing rules activated.', $changed, 'tier-pricing-table' ), $changed );
		}

		$this->getContainer()->getAdminNotifier()->flash( $message, AdminNotifier::SUCCESS, true );

		return $redirect;
	}
}
