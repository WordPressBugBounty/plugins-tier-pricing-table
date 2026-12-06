<?php namespace TierPricingTable\Addons\GlobalTieredPricing\CPT\Form;

use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Core\ServiceContainerTrait;

abstract class FormTab {
	
	/**
	 * What WooCommerce's help tip may contain when it is escaped with wp_kses(): the icon keeps its tabindex
	 * (wp_kses_post() would drop it), so the tip still opens from the keyboard.
	 */
	const HELP_TIP_HTML = array(
		'span' => array(
			'class'      => true,
			'tabindex'   => true,
			'aria-label' => true,
			'data-tip'   => true,
		),
	);

	use ServiceContainerTrait;

	/**
	 * Form
	 *
	 * @var Form
	 */
	protected $form;

	public function __construct( Form $form ) {
		$this->form = $form;
	}

	abstract public function getId();

	abstract public function getTitle();

	abstract public function getDescription();

	abstract public function getIcon(): string;

	abstract public function render( GlobalPricingRule $pricingRule );

	/**
	 * The rule types the tab belongs to: "product" (prices per product), "order" (cart rules) and/or "bogo"
	 * (offers). Tabs that do not say belong to product prices and cart rules, as before offers existed; a tab of
	 * an offer names the type.
	 *
	 * @return string[]
	 */
	public function getKinds(): array {
		return array( GlobalPricingRule::KIND_PRODUCT, GlobalPricingRule::KIND_ORDER );
	}

	/**
	 * A hint shown only while the rule is of the given type.
	 */
	public function renderKindNote( string $kind, string $text ) {
		$this->renderHint( $text, array( 'custom_class' => 'tpt-rule-kind-only tpt-rule-kind-only--' . $kind ) );
	}

	public function renderRadioOptions( $args = array(), $inline = false ) {
		$args = wp_parse_args( $args, array( 'description' => '', 'desc_tip' => false, 'disabled' => array() ) );
		?>
		<div class="tiered-pricing-form-block">
			<label for="tpt_tiered_pricing_type">
				<?php echo esc_html( $args['title'] ); ?>
				<?php if ( $args['description'] && $args['desc_tip'] ) { echo wp_kses( wc_help_tip( $args['description'] ), self::HELP_TIP_HTML ); } ?>
			</label>
			<div style="min-height: 25px">
				<?php if ( $inline ) : ?>

					<?php foreach ( $args['options'] as $optionId => $optionLabel ) : ?>
						<span style="margin-right:15px">
						<label style="margin:0; float:none; font-size: 12px;">
							<input style="margin-right:3px;"
							       type="radio"
							       name="<?php echo esc_attr( $args['id'] ); ?>"
							       value="<?php echo esc_attr( $optionId ); ?>"
								<?php checked( $optionId, $args['value'] ); ?>
								<?php disabled( in_array( $optionId, (array) $args['disabled'], true ) ); ?>
							>
							<?php echo esc_html( $optionLabel ); ?>
						</label>
					</span>
					<?php endforeach; ?>

				<?php else : ?>
					<ul style="margin:0">
						<?php foreach ( $args['options'] as $optionId => $optionLabel ) : ?>
							<li style="margin-bottom: 10px">
								<label style="margin:0;float:none;font-size: 12px;">
									<input style="margin-right:3px;"
									       type="radio"
									       name="<?php echo esc_attr( $args['id'] ); ?>"
									       value="<?php echo esc_attr( $optionId ); ?>"
											<?php checked( $optionId, $args['value'] ); ?>
											<?php disabled( in_array( $optionId, (array) $args['disabled'], true ) ); ?>
									>
									<?php echo esc_html( $optionLabel ); ?>
								</label>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
			<?php if ( $args['description'] && ! $args['desc_tip'] ) : ?>
				<p class="description" style="margin:0">
					<?php echo esc_html( $args['description'] ); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public function renderCheckbox( $args = array() ) {

		$args = wp_parse_args( $args, array(
				'title'       => '',
				'id'          => '',
				'value'       => '',
				'label'       => '',
				'description' => '',
		) );

		?>
		<div class="tiered-pricing-form-block">
			<label for="tpt_tiered_pricing_type">
				<?php echo esc_html( $args['title'] ); ?>
			</label>
			<div style="min-height: 25px">
				<label style="margin:0; float:none; font-size: 12px;">
					<input style="margin-right:3px;"
					       type="checkbox"
					       name="<?php echo esc_attr( $args['id'] ); ?>"
					       value="<?php echo esc_attr( $args['value'] ); ?>"
							<?php checked( $args['value'] ); ?>
					>
					<?php echo esc_html( $args['label'] ); ?>
				</label>
			</div>

			<?php if ( $args['description'] ) : ?>
				<p class="description" style="margin:0">
					<?php echo esc_html( $args['description'] ); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public function renderSectionTitle( $sectionTitle, $args = array() ) {

		$args = wp_parse_args( $args, array(
				'description'      => '',
				'only_for_premium' => false,
		) );

		?>

		<div class="tpt-global-pricing-title">
			<?php echo esc_attr( $sectionTitle ); ?>
			<?php
				if ( $args['description'] ) {
					echo wp_kses( wc_help_tip( $args['description'] ), self::HELP_TIP_HTML );
				}

				if ( $args['only_for_premium'] && ! tpt_fs()->can_use_premium_code() ) {
					?>
					<a href="<?php echo esc_attr( tpt_fs_activation_url() ); ?>" target="_blank" style="text-decoration: none; margin-left: 5px;
						vertical-align: text-top;">
						<span style="
						border: 1px solid #d63638;
						color: #d63638;
						padding: 3px 8px;
						border-radius: 3px;
						letter-spacing: normal;
						font-weight: 500;
						font-size: 12px;">
						<?php esc_html_e( 'Premium feature', 'tier-pricing-table' ); ?>
						</span>
					</a>
					<span>•</span>
					<a href="<?php echo esc_attr( tpt_fs_activation_url() ); ?>"
					   target="_blank"
					   style="letter-spacing: normal; font-weight: normal; font-size: 13px;">
						<?php esc_html_e( 'Upgrade plan', 'tier-pricing-table' ); ?>
					</a>
					<?php
				}

				if ( isset( $args['subtitle'] ) ) {
					?>
					<div style="font-size: 12px; color: #666; margin-top: 5px;">
						<?php echo esc_html( $args['subtitle'] ); ?>
					</div>
					<?php
				}
			?>
		</div>
		<?php
	}

	public function renderSelect( $args = array() ) {

		$args = wp_parse_args( $args, array(
				'title'       => '',
				'id'          => '',
				'value'       => '',
				'options'     => array(),
				'description' => '',
				'disabled'    => false,
		) );

		?>
		<div class="tiered-pricing-form-block">
			<label for="<?php echo esc_attr( $args['id'] ); ?>">
				<?php echo esc_html( $args['title'] ); ?>
			</label>
			<div style="min-height: 25px">
				<select name="<?php echo esc_attr( $args['id'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>" <?php disabled( $args['disabled'] ); ?>>
					<?php foreach ( $args['options'] as $optionValue => $optionLabel ) : ?>
						<option value="<?php echo esc_attr( $optionValue ); ?>" <?php selected( $args['value'], $optionValue ); ?>>
							<?php echo esc_html( $optionLabel ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>

			<?php if ( $args['description'] ) : ?>
				<p class="description" style="margin:0">
					<?php echo esc_html( $args['description'] ); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public function renderSelect2( $args = array() ) {

		$args = wp_parse_args( $args, array(
				'id'                   => '',
				'search_action'        => '',
				'value'                => '',
				'options'              => null,
				'placeholder'          => '',
				'multiple'             => true,
				'width'                => '100%',
				'description'          => '',
				'desc_tip'             => true,
				'minimum_input_length' => 1,
				'css_class'            => 'wc-product-search',
		) );

		?>
		<div class="tiered-pricing-form-block">
			<label for="<?php echo esc_attr( $args['id'] ); ?>">
				<?php echo esc_html( $args['label'] ); ?>
			</label>

			<select class="<?php echo esc_attr( $args['css_class'] ); ?>" <?php echo esc_attr( $args['multiple'] ? 'multiple="multiple"' : '' ); ?>
			        style="width: <?php echo esc_attr( $args['width'] ); ?>"
			        id="<?php echo esc_attr( $args['id'] ); ?>"
			        name="<?php echo esc_attr( $args['multiple'] ? $args['id'] . '[]' : $args['id'] ); ?>"
			        data-placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>"
					<?php if ( $args['search_action'] ) : // preloaded lists (roles) have no search action and filter locally ?>
						data-action="<?php echo esc_attr( $args['search_action'] ); ?>"
						data-minimum_input_length="<?php echo esc_attr( $args['minimum_input_length'] ); ?>"
					<?php endif; ?>
			>
				<?php if ( $args['options'] ) : ?>

					<?php foreach ( $args['options'] as $optionId => $label ) : ?>
						<option
								<?php selected( in_array( $optionId, $args['value'] ) ); ?>
								value="<?php echo esc_attr( $optionId ); ?>">
							<?php echo esc_attr( $label ); ?>
						</option>
					<?php endforeach; ?>

				<?php else : ?>

					<?php foreach ( $args['value'] as $optionId => $label ) : ?>
						<option selected
						        value="<?php echo esc_attr( $optionId ); ?>">
							<?php echo esc_attr( $label ); ?>
						</option>
					<?php endforeach; ?>
				<?php endif; ?>
			</select>

			<?php if ( $args['description'] ) : ?>
				<?php if ( $args['desc_tip'] ) : ?>
					<?php echo wp_kses( wc_help_tip( $args['description'] ), self::HELP_TIP_HTML ); ?>
				<?php elseif ( is_callable( $args['description'] ) ): ?>
					<?php call_user_func( $args['description'] ); ?>
				<?php else : ?>
					<p class="description" style="margin:0">
						<?php echo esc_html( $args['description'] ); ?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	public function renderHint( $hint, $args = array() ) {

		$args = wp_parse_args( $args, array(
				'only_for_new_rules' => false,
				'show_icon'          => true,
				'custom_class'       => '',
		) );

		if ( ! $hint ) {
			return;
		}

		if ( $args['only_for_new_rules'] && ! $this->form->isNewRule() ) {
			return;
		}

		?>
		<div class="tpt-global-pricing-rule-hint <?php echo esc_attr( $args['custom_class'] ); ?>">
			<?php if ( $args['show_icon'] ) : ?>
				<div class="tpt-global-pricing-rule-hint__icon">
					<span class="dashicons dashicons-editor-help"></span>
				</div>
			<?php endif; ?>
			<div class="tpt-global-pricing-rule-hint__content">
				<?php echo wp_kses_post( $hint ); ?>
			</div>
		</div>
		<?php
	}
}
