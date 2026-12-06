<?php namespace TierPricingTable\Admin;

/**
 * Freemius's free-trial notice ("Hey! How do you like … so far?") in the look of the plugin's own header card: a white
 * card with the accent edge, the plugin's name, the message and the trial button in one row. Freemius prints the notice
 * on any admin screen, so its few rules are printed on every one, scoped to this notice only. The text is Freemius's
 * own (Freemius translates it); the plugin's former name in it, which Freemius stored with the notice, is the plugin's
 * name now.
 */
class TrialNotice {

	const SELECTOR = 'div.fs-notice.fs-slug-tier-pricing-table[data-id="trial_promotion"]';

	public function __construct() {
		add_action( 'admin_head', array( $this, 'printStyle' ) );

		if ( function_exists( 'tpt_fs' ) ) {
			tpt_fs()->add_filter( 'show_admin_notice', array( $this, 'showWithPluginName' ), 10, 2 );
		}
	}

	/**
	 * Freemius stores the notice once, with the product name of the Freemius dashboard ("WooCommerce Tiered Price
	 * Table") in its tag and its text, and has no filter when it shows it: the notice is printed here with the name
	 * the plugin goes by, and Freemius's copy is skipped.
	 *
	 * @param  mixed  $show
	 * @param  mixed  $notice  The stored notice, as Freemius's notice template reads it.
	 *
	 * @return mixed
	 */
	public function showWithPluginName( $show, $notice = null ) {
		if ( true !== $show || ! is_array( $notice ) || 'trial_promotion' !== ( $notice['id'] ?? '' ) || ! function_exists( 'fs_require_template' ) ) {
			return $show;
		}

		$former = trim( (string) ( $notice['plugin'] ?? '' ) );
		$name   = __( 'Tiered Pricing Table', 'tier-pricing-table' );

		if ( '' === $former || $former === $name ) {
			return $show;
		}

		$notice['plugin']  = $name;
		$notice['message'] = str_replace( $former, $name, (string) ( $notice['message'] ?? '' ) );
		$notice['title']   = str_replace( $former, $name, (string) ( $notice['title'] ?? '' ) );

		fs_require_template( 'admin-notice.php', $notice );

		// what Freemius does for a sticky notice it prints: the script that dismisses it (added once)
		add_action( 'admin_footer', array( 'FS_Admin_Notice_Manager', '_add_sticky_dismiss_javascript' ) );

		return false;
	}

	public function printStyle() {
		$notice = self::SELECTOR;
		?>
		<style id="tpt-trial-notice">
			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant selector ?> {
				display: flex !important;
				flex-wrap: wrap;
				align-items: center;
				gap: 10px 16px;
				margin-bottom: 15px !important;
				padding: 10px;
				background: #fff !important;
				border: 1px solid #e2e4e7 !important;
				border-left: 4px solid var(--wp-admin-theme-color, #2271b1) !important;
				border-radius: 4px;
				box-shadow: 0 1px 3px rgba(0, 0, 0, .04);
				color: #1d2327;
			}

			.rtl <?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> {
				border-left: 1px solid #e2e4e7 !important;
				border-right: 4px solid var(--wp-admin-theme-color, #2271b1) !important;
			}

			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> label.fs-plugin-title {
				position: static;
				order: 1;
				padding: 0;
				background: none;
				border-radius: 0;
				color: #1d2327;
				font-size: 14px;
				font-weight: 700;
				white-space: nowrap;
			}

			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-notice-body {
				order: 2;
				flex: 1 1 420px;
				margin: 0;
			}

			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-trial-message-container {
				flex-wrap: nowrap;
				justify-content: space-between;
				gap: 10px 20px;
			}

			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-trial-message-container > div:first-child {
				flex: 1 1 auto;
				color: #50575e;
				font-size: 13px;
				line-height: 1.5;
			}

			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-trial-message-container .button.button-primary {
				display: inline-flex;
				align-items: center;
				min-height: 40px;
				padding: 0 20px;
				border: 0;
				border-radius: 0;
				box-shadow: none;
				background: var(--wp-admin-theme-color, #2271b1);
				color: #fff;
				font-size: 14px;
				font-weight: 700;
				white-space: nowrap;
			}

			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-trial-message-container .button.button-primary:hover,
			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-trial-message-container .button.button-primary:focus {
				background: var(--wp-admin-theme-color-darker-10, #135e96);
				color: #fff;
			}

			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-close {
				order: 3;
				display: flex;
				align-items: center;
				float: none;
				color: #8c8f94;
			}

			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-close > * {
				margin-top: 0;
			}

			/* the × is enough; "Dismiss" stays for screen readers */
			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-close span {
				position: absolute;
				width: 1px;
				height: 1px;
				overflow: hidden;
				clip: rect(0 0 0 0);
				white-space: nowrap;
			}

			/* narrow screens: the text wraps under the name, the × keeps the corner */
			@media (max-width: 782px) {
				<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> {
					padding-right: 40px;
				}

				<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-trial-message-container {
					flex-wrap: wrap;
				}

				<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-close {
					position: absolute;
					top: 10px;
					right: 10px;
				}

				.rtl <?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> {
					padding-right: 10px;
					padding-left: 40px;
				}

				.rtl <?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> .fs-close {
					right: auto;
					left: 10px;
				}
			}
		</style>
		<?php
	}
}
