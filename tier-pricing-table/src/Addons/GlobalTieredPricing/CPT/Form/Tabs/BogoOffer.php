<?php namespace TierPricingTable\Addons\GlobalTieredPricing\CPT\Form\Tabs;

use TierPricingTable\Addons\GlobalTieredPricing\Bogo\BogoSummary;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Form\Form;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\Form\FormTab;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Core\ServiceContainer;

/**
 * The offer of a "BOGO & gifts" rule on one tab, in two parts: what the customer buys (a number of items, or an
 * amount) and what they get free (more of the same product, a chosen product, or the gift of a spend tier); then
 * how the free line reads in the cart. A gift tier holds its threshold and its gift on one row, which is why both
 * parts share the tab.
 *
 * Premium options (a chosen product for bought items, repeating, more than one gift tier) are disabled on the free
 * plan; what a rule stores for them is kept when the rule is saved there. The progress message is on every plan.
 */
class BogoOffer extends FormTab {

	/**
	 * Posted when the premium fields are editable: without it, the stored premium values are kept.
	 */
	const PREMIUM_MARKER = 'tpt_bogo_premium_fields';

	/**
	 * Posted when the gift tiers are editable: without it, the stored tiers are kept.
	 */
	const TIERS_MARKER = 'tpt_bogo_tiers_posted';

	public function __construct( Form $form ) {
		parent::__construct( $form );

		add_action( 'admin_notices', array( self::class, 'renderDroppedTiersNotice' ) );
	}

	public function getId(): string {
		return 'bogo-offer';
	}

	public function getTitle(): string {
		return __( 'Offer', 'tier-pricing-table' );
	}

	public function getDescription(): string {
		return __( 'What the customer buys and what they get free', 'tier-pricing-table' );
	}

	public function getKinds(): array {
		return array( GlobalPricingRule::KIND_BOGO );
	}

	public function getIcon(): string {
		return 'dashicons-products';
	}

	public function render( GlobalPricingRule $pricingRule ) {
		$premium = tpt_fs()->can_use_premium_code();
		$tiers   = $pricingRule->getBogoTiers();

		ServiceContainer::getInstance()->getFileManager()->includeTemplate( 'addons/global-rules/bogo-offer-form.php', array(
			'rule'           => $pricingRule,
			'premium'        => $premium,
			'tiers'          => $tiers,
			// on the free plan an offer keeps its one tier editable; stored tiers beyond it are kept as they are
			'tiers_editable' => $premium || count( $tiers ) <= 1,
			'reward_product' => self::productOption( $pricingRule->getBogoRewardProduct() ),
			'default_label'  => BogoSummary::describe( $pricingRule ),
			'tab'            => $this,
		) );
	}

	/**
	 * A product picker's selected option: id => "Name (SKU)", empty for none.
	 *
	 * @return array<int, string>
	 */
	public static function productOption( int $productId ): array {
		$product = $productId > 0 ? wc_get_product( $productId ) : null;

		if ( ! $product ) {
			return array();
		}

		$name = wp_strip_all_tags( $product->get_formatted_name() );

		return array( $productId => html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Read the tab's fields from the request into the rule.
	 *
	 * @param  array  $data  The request data (unslashed by the caller where it matters: text fields are unslashed here).
	 */
	public static function saveFromRequest( GlobalPricingRule $rule, array $data ) {
		if ( ! isset( $data['tpt_bogo_trigger'] ) ) {
			return;
		}

		$rule->setBogoTrigger( sanitize_key( (string) $data['tpt_bogo_trigger'] ) );
		$rule->setBogoBuy( isset( $data['tpt_bogo_buy'] ) && '' !== $data['tpt_bogo_buy'] ? absint( $data['tpt_bogo_buy'] ) : null );
		$rule->setBogoGet( isset( $data['tpt_bogo_get'] ) && '' !== $data['tpt_bogo_get'] ? absint( $data['tpt_bogo_get'] ) : null );
		$rule->setBogoLabel( isset( $data['tpt_bogo_label'] ) ? sanitize_text_field( wp_unslash( (string) $data['tpt_bogo_label'] ) ) : '' );
		$rule->setBogoProgress( isset( $data['tpt_bogo_progress'] ) );

		if ( ! empty( $data[ self::PREMIUM_MARKER ] ) ) {
			$rule->setBogoReward( isset( $data['tpt_bogo_reward'] ) ? sanitize_key( (string) $data['tpt_bogo_reward'] ) : 'same' );
			$rule->setBogoRewardProduct( isset( $data['tpt_bogo_reward_product'] ) ? absint( $data['tpt_bogo_reward_product'] ) : 0 );
			$rule->setBogoRepeat( isset( $data['tpt_bogo_repeat'] ) );
			$rule->setBogoLimit( isset( $data['tpt_bogo_limit'] ) && '' !== $data['tpt_bogo_limit'] ? absint( $data['tpt_bogo_limit'] ) : null );
		}

		if ( ! empty( $data[ self::TIERS_MARKER ] ) ) {
			$posted = self::tiersFromRequest( $data );

			$rule->setBogoTiers( $posted );
			self::rememberDroppedTiers( (int) $rule->getId(), $posted, $rule->getBogoTiers() );
		}
	}

	/**
	 * Two gift tiers at the same amount keep the last one: the editor tells which one went, on the screen after
	 * saving (a short-lived note for the user who saved).
	 */
	protected static function rememberDroppedTiers( int $ruleId, array $posted, array $kept ) {
		$byAmount = array();

		foreach ( $posted as $row ) {
			if ( isset( $row['from'] ) && is_numeric( $row['from'] ) && (float) $row['from'] >= 0 && (int) $row['product'] > 0 ) {
				$byAmount[ (string) (float) $row['from'] ][] = $row;
			}
		}

		$messages = array();

		foreach ( $kept as $tier ) {
			$rows = $byAmount[ (string) (float) $tier['from'] ] ?? array();

			if ( count( $rows ) < 2 ) {
				continue;
			}

			$dropped = array_map( function ( array $row ): string {
				return BogoSummary::gift( (int) $row['quantity'], (int) $row['product'] );
			}, array_slice( $rows, 0, -1 ) );

			$messages[] = sprintf(
				/* translators: 1: amount, 2: the kept gift, e.g. "1 × Belt", 3: the dropped gifts */
				__( 'Gift tiers at the same amount (%1$s): %2$s was kept, %3$s was removed. Give each gift its own amount.', 'tier-pricing-table' ),
				html_entity_decode( wp_strip_all_tags( wc_price( (float) $tier['from'] ) ), ENT_QUOTES, 'UTF-8' ),
				BogoSummary::gift( (int) $tier['quantity'], (int) $tier['product'] ),
				implode( ', ', $dropped )
			);
		}

		// shown (and removed) on the screen after saving; nothing to keep when no tier was removed
		if ( $messages && $ruleId > 0 ) {
			set_transient( 'tpt_bogo_dropped_tiers_' . get_current_user_id(), array( 'rule' => $ruleId, 'messages' => $messages ), 5 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * The note about removed gift tiers, once, on the edit screen of the rule just saved.
	 */
	public static function renderDroppedTiersNotice() {
		$key  = 'tpt_bogo_dropped_tiers_' . get_current_user_id();
		$note = get_transient( $key );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the rule being viewed, nothing changes
		$ruleId = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;

		if ( ! is_array( $note ) || $ruleId < 1 || (int) $note['rule'] !== $ruleId ) {
			return;
		}

		delete_transient( $key );

		?>
		<div class="notice notice-warning is-dismissible tpt-rule-notice">
			<?php foreach ( (array) $note['messages'] as $message ) : ?>
				<p><?php echo esc_html( $message ); ?></p>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * The posted gift tier rows (unsorted, unfiltered: the rule normalizes them).
	 *
	 * @return array<int, array{from: string, product: int, quantity: int}>
	 */
	public static function tiersFromRequest( array $data ): array {
		$rows  = isset( $data['tpt_bogo_tiers'] ) && is_array( $data['tpt_bogo_tiers'] ) ? $data['tpt_bogo_tiers'] : array();
		$tiers = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$from = wc_format_decimal( sanitize_text_field( wp_unslash( (string) ( $row['from'] ?? '' ) ) ) );

			$tiers[] = array(
				'from'     => '' === $from ? null : $from,
				'product'  => absint( $row['product'] ?? 0 ),
				'quantity' => max( 1, absint( $row['quantity'] ?? 1 ) ),
			);
		}

		return $tiers;
	}
}
