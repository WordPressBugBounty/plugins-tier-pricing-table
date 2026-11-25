<?php

namespace TierPricingTable\Integrations\Plugins\Elementor;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Plugin;
use Elementor\Widget_Base;
use TierPricingTable\Core\ServiceContainer;
use TierPricingTable\PricingTable;
use TierPricingTable\Services\ProductAccess;
use TierPricingTable\Settings\Sections\GeneralSection\GeneralSection;
use TierPricingTable\TierPricingTablePlugin;
/**
 * The tiered pricing of a product as an Elementor widget: the layout and its design, the tiers shown, the texts and
 * the behaviour of the product page (Content), and the look of the title, table, blocks and options (Style).
 * Every choice left at "As in the plugin settings" keeps the store's own setting.
 */
class ElementorWidget extends Widget_Base {
    public function get_name() : string {
        return 'tiered-pricing-table';
    }

    public function get_title() : string {
        return esc_html__( 'Tiered Pricing Table', 'tier-pricing-table' );
    }

    public function get_icon() : string {
        return 'eicon-price-table';
    }

    public function get_custom_help_url() : string {
        return 'https://u2code.com/plugins/tiered-pricing-table-for-woocommerce/';
    }

    public function get_categories() : array {
        return array('woocommerce', 'general');
    }

    public function get_keywords() : array {
        return array(
            'tiered',
            'table',
            'pricing',
            'quantity',
            'discount',
            'wholesale'
        );
    }

    /**
     * A choice that keeps the store's own setting when it is left as it is.
     */
    protected function inherit( array $options ) : array {
        return array(
            '' => esc_html__( 'As in the plugin settings', 'tier-pricing-table' ),
        ) + $options;
    }

    protected function yesNo() : array {
        return $this->inherit( array(
            'yes' => esc_html__( 'Yes', 'tier-pricing-table' ),
            'no'  => esc_html__( 'No', 'tier-pricing-table' ),
        ) );
    }

    protected function register_controls() {
        $this->registerLayoutControls();
        $this->registerTiersControls();
        $this->registerTextControls();
        $this->registerBehaviourControls();
        $this->registerColorControls();
        $this->registerTitleStyleControls();
        $this->registerTableStyleControls();
        $this->registerBlocksStyleControls();
        $this->registerOptionsStyleControls();
    }

    /* --- Content ---------------------------------------------------------------------------------------- */
    protected function registerLayoutControls() {
        // the section and control ids of the first version are kept: widgets saved with it keep their values
        $this->start_controls_section( 'content_section', array(
            'label' => esc_html__( 'Layout', 'tier-pricing-table' ),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ) );
        $this->add_control( 'product_id', array(
            'label'       => esc_html__( 'Product ID', 'tier-pricing-table' ),
            'type'        => Controls_Manager::NUMBER,
            'label_block' => true,
            'description' => esc_html__( 'Leave empty to use the current product.', 'tier-pricing-table' ),
        ) );
        $this->add_control( 'display_type', array(
            'label'       => esc_html__( 'Layout', 'tier-pricing-table' ),
            'type'        => Controls_Manager::SELECT,
            'default'     => 'table',
            'options'     => array_map( 'esc_html', TierPricingTablePlugin::getAvailablePricingLayouts() ),
            'label_block' => true,
        ) );
        $styles = GeneralSection::getStyleOptions();
        foreach ( array(
            'table'      => array('table', 'tooltip'),
            'blocks'     => 'blocks',
            'options'    => 'options',
            'dropdown'   => 'dropdown',
            'plain-text' => 'plain-text',
        ) as $layout => $shownFor ) {
            $this->add_control( str_replace( '-', '_', $layout ) . '_style', array(
                'label'       => esc_html__( 'Design', 'tier-pricing-table' ),
                'type'        => Controls_Manager::SELECT,
                'default'     => '',
                'options'     => $this->inherit( array_map( 'esc_html', $styles[$layout] ?? array() ) ),
                'label_block' => true,
                'condition'   => array(
                    'display_type' => $shownFor,
                ),
            ) );
        }
        $this->add_control( 'title', array(
            'label'       => esc_html__( 'Title', 'tier-pricing-table' ),
            'type'        => Controls_Manager::TEXT,
            'label_block' => true,
            'description' => esc_html__( 'Shown above the tiers. Leave empty to use the plugin setting.', 'tier-pricing-table' ),
        ) );
        $this->add_control( 'compact_layout', array(
            'label'       => esc_html__( 'Compact', 'tier-pricing-table' ),
            'label_block' => true,
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->yesNo(),
            'condition'   => array(
                'display_type' => array('table', 'blocks', 'options'),
            ),
        ) );
        $this->end_controls_section();
    }

    protected function registerTiersControls() {
        $this->start_controls_section( 'tiers_section', array(
            'label' => esc_html__( 'Tiers', 'tier-pricing-table' ),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ) );
        $this->add_control( 'quantity_type', array(
            'label'       => esc_html__( 'Quantities', 'tier-pricing-table' ),
            'label_block' => true,
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->inherit( array(
                'range'  => esc_html__( 'Ranges (10 – 19)', 'tier-pricing-table' ),
                'static' => esc_html__( 'Starting quantities (10+)', 'tier-pricing-table' ),
            ) ),
        ) );
        $this->add_control( 'tiers_order', array(
            'label'       => esc_html__( 'Order', 'tier-pricing-table' ),
            'label_block' => true,
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->inherit( array(
                'asc'  => esc_html__( 'Smallest quantity first', 'tier-pricing-table' ),
                'desc' => esc_html__( 'Largest quantity first', 'tier-pricing-table' ),
            ) ),
        ) );
        $this->add_control( 'tiers_limit', array(
            'label'       => esc_html__( 'Tiers shown', 'tier-pricing-table' ),
            'type'        => Controls_Manager::NUMBER,
            'min'         => 0,
            'step'        => 1,
            'description' => esc_html__( 'Show only the first tiers. Leave empty to show all.', 'tier-pricing-table' ),
        ) );
        $this->add_control( 'show_discount_column', array(
            'label'       => esc_html__( 'Show the discount', 'tier-pricing-table' ),
            'label_block' => true,
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->yesNo(),
            'condition'   => array(
                'display_type' => array(
                    'table',
                    'horizontal-table',
                    'tooltip',
                    'blocks'
                ),
            ),
        ) );
        $this->add_control( 'discount_format', array(
            'label'       => esc_html__( 'Discount as', 'tier-pricing-table' ),
            'label_block' => true,
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->inherit( array(
                'percentage' => esc_html__( 'Percentage (10%)', 'tier-pricing-table' ),
                'amount'     => esc_html__( 'Amount saved per item', 'tier-pricing-table' ),
                'both'       => esc_html__( 'Both', 'tier-pricing-table' ),
            ) ),
        ) );
        $quantityMeasurement = ServiceContainer::getInstance()->getSettings()->get( 'table_quantity_measurement', array(
            'singular' => '',
            'plural'   => '',
        ) );
        $this->add_control( 'quantity_measurement_singular', array(
            'label'       => esc_html__( 'Unit (singular)', 'tier-pricing-table' ),
            'type'        => Controls_Manager::TEXT,
            'label_block' => true,
            'placeholder' => esc_html__( 'piece', 'tier-pricing-table' ),
            'condition'   => array(
                'display_type' => array(
                    'table',
                    'blocks',
                    'horizontal-table',
                    'tooltip'
                ),
            ),
            'default'     => ( is_array( $quantityMeasurement ) ? (string) ($quantityMeasurement['singular'] ?? '') : '' ),
        ) );
        $this->add_control( 'quantity_measurement_plural', array(
            'label'       => esc_html__( 'Unit (plural)', 'tier-pricing-table' ),
            'type'        => Controls_Manager::TEXT,
            'label_block' => true,
            'placeholder' => esc_html__( 'pieces', 'tier-pricing-table' ),
            'condition'   => array(
                'display_type' => array(
                    'table',
                    'blocks',
                    'horizontal-table',
                    'tooltip'
                ),
            ),
            'default'     => ( is_array( $quantityMeasurement ) ? (string) ($quantityMeasurement['plural'] ?? '') : '' ),
        ) );
        $this->end_controls_section();
    }

    protected function registerTextControls() {
        $this->start_controls_section( 'texts_section', array(
            'label' => esc_html__( 'Texts', 'tier-pricing-table' ),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ) );
        foreach ( array(
            'quantity_column_title' => esc_html__( 'Quantity column', 'tier-pricing-table' ),
            'discount_column_title' => esc_html__( 'Discount column', 'tier-pricing-table' ),
            'price_column_title'    => esc_html__( 'Price column', 'tier-pricing-table' ),
        ) as $id => $label ) {
            $this->add_control( $id, array(
                'label'       => $label,
                'type'        => Controls_Manager::TEXT,
                'label_block' => true,
                'description' => esc_html__( 'Leave empty to use the plugin setting.', 'tier-pricing-table' ),
                'condition'   => array(
                    'display_type' => array('table', 'horizontal-table', 'tooltip'),
                ),
            ) );
        }
        $variables = esc_html__( 'Variables: {tp_quantity}, {tp_price}, {tp_discount}, {tp_rounded_discount}. Leave empty to use the plugin setting.', 'tier-pricing-table' );
        $this->add_control( 'options_option_text', array(
            'label'       => esc_html__( 'Option text', 'tier-pricing-table' ),
            'type'        => Controls_Manager::TEXTAREA,
            'rows'        => 2,
            'description' => $variables,
            'condition'   => array(
                'display_type' => array('options', 'dropdown'),
            ),
        ) );
        $this->add_control( 'options_default_option_text', array(
            'label'       => esc_html__( 'Text of the option without a discount', 'tier-pricing-table' ),
            'type'        => Controls_Manager::TEXTAREA,
            'rows'        => 2,
            'description' => $variables,
            'condition'   => array(
                'display_type' => array('options', 'dropdown'),
            ),
        ) );
        $this->add_control( 'plain_text_option_text', array(
            'label'       => esc_html__( 'Tier text', 'tier-pricing-table' ),
            'type'        => Controls_Manager::TEXTAREA,
            'rows'        => 2,
            'description' => $variables,
            'condition'   => array(
                'display_type' => 'plain-text',
            ),
        ) );
        $this->add_control( 'plain_text_default_option_text', array(
            'label'       => esc_html__( 'Text of the first tier', 'tier-pricing-table' ),
            'type'        => Controls_Manager::TEXTAREA,
            'rows'        => 2,
            'description' => $variables,
            'condition'   => array(
                'display_type' => 'plain-text',
            ),
        ) );
        $this->end_controls_section();
    }

    protected function registerBehaviourControls() {
        $this->start_controls_section( 'behaviour_section', array(
            'label' => esc_html__( 'Behaviour', 'tier-pricing-table' ),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ) );
        $this->add_control( 'clickable_rows', array(
            'label'       => esc_html__( 'Choosing a tier sets the quantity', 'tier-pricing-table' ),
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->yesNo(),
            'label_block' => true,
        ) );
        $this->add_control( 'update_price_on_product_page', array(
            'label'       => esc_html__( 'The price follows the quantity', 'tier-pricing-table' ),
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->yesNo(),
            'label_block' => true,
            'description' => esc_html__( 'On the product page: the product price shows the tier price of the quantity chosen.', 'tier-pricing-table' ),
        ) );
        $this->add_control( 'highlight_price_change', array(
            'label'       => esc_html__( 'Light up the new price', 'tier-pricing-table' ),
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->yesNo(),
            'label_block' => true,
        ) );
        $this->add_control( 'show_total_price', array(
            'label'       => esc_html__( 'Show the total', 'tier-pricing-table' ),
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->yesNo(),
            'label_block' => true,
            'description' => esc_html__( 'The total of the quantity chosen, next to the product price.', 'tier-pricing-table' ),
        ) );
        $this->add_control( 'options_show_original_product_price', array(
            'label'       => esc_html__( 'Show prices without a discount', 'tier-pricing-table' ),
            'type'        => Controls_Manager::SWITCHER,
            'label_block' => true,
            'default'     => 'yes',
            'condition'   => array(
                'display_type' => array('options', 'dropdown'),
            ),
        ) );
        $this->add_control( 'options_show_default_option', array(
            'label'       => esc_html__( 'Show the option without a discount', 'tier-pricing-table' ),
            'type'        => Controls_Manager::SWITCHER,
            'label_block' => true,
            'default'     => 'yes',
            'condition'   => array(
                'display_type' => array('options', 'dropdown'),
            ),
        ) );
        $this->add_control( 'plain_text_show_default_option', array(
            'label'       => esc_html__( 'Show the first tier', 'tier-pricing-table' ),
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->yesNo(),
            'label_block' => true,
            'condition'   => array(
                'display_type' => 'plain-text',
            ),
        ) );
        $this->add_control( 'plain_text_highlight_active', array(
            'label'       => esc_html__( 'Highlight the chosen tier', 'tier-pricing-table' ),
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->yesNo(),
            'label_block' => true,
            'description' => esc_html__( 'In the Default design: bold, on a band of the active tier colour.', 'tier-pricing-table' ),
            'condition'   => array(
                'display_type' => 'plain-text',
            ),
        ) );
        $this->add_control( 'tooltip_border', array(
            'label'       => esc_html__( 'Border around the tooltip icon', 'tier-pricing-table' ),
            'label_block' => true,
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->yesNo(),
            'condition'   => array(
                'display_type' => 'tooltip',
            ),
        ) );
        $this->end_controls_section();
    }

    /* --- Style ------------------------------------------------------------------------------------------ */
    protected function registerColorControls() {
        $this->start_controls_section( 'colors_section', array(
            'label' => esc_html__( 'Active tier and discount', 'tier-pricing-table' ),
            'tab'   => Controls_Manager::TAB_STYLE,
        ) );
        $this->add_control( 'active_tier_color', array(
            'label'       => esc_html__( 'Active tier color', 'tier-pricing-table' ),
            'type'        => Controls_Manager::COLOR,
            'label_block' => true,
            'description' => esc_html__( 'The tier of the quantity chosen. Leave empty to use the plugin setting.', 'tier-pricing-table' ),
        ) );
        $this->add_control( 'active_tier_border', array(
            'label'       => esc_html__( 'Border around the active tier', 'tier-pricing-table' ),
            'label_block' => true,
            'type'        => Controls_Manager::SELECT,
            'default'     => '',
            'options'     => $this->yesNo(),
            'condition'   => array(
                'display_type' => 'table',
            ),
        ) );
        $this->add_control( 'active_text_color', array(
            'label'     => esc_html__( 'Active tier text', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                '{{WRAPPER}} .tiered-pricing--active, {{WRAPPER}} .tiered-pricing--active td, {{WRAPPER}} .tiered-pricing--active span' => 'color: {{VALUE}} !important;',
            ),
        ) );
        $this->add_control( 'discount_badge_color', array(
            'label'       => esc_html__( 'Discount badge', 'tier-pricing-table' ),
            'type'        => Controls_Manager::COLOR,
            'description' => esc_html__( 'For the designs with a discount badge.', 'tier-pricing-table' ),
        ) );
        $this->end_controls_section();
    }

    protected function registerTitleStyleControls() {
        $this->start_controls_section( 'title_style_section', array(
            'label' => esc_html__( 'Title', 'tier-pricing-table' ),
            'tab'   => Controls_Manager::TAB_STYLE,
        ) );
        $title = '{{WRAPPER}} .tiered-pricing-wrapper > h3';
        $this->add_group_control( Group_Control_Typography::get_type(), array(
            'name'     => 'title_typography',
            'selector' => $title,
        ) );
        $this->add_control( 'title_color', array(
            'label'     => esc_html__( 'Color', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                $title => 'color: {{VALUE}};',
            ),
        ) );
        $this->add_responsive_control( 'title_align', array(
            'label'     => esc_html__( 'Alignment', 'tier-pricing-table' ),
            'type'      => Controls_Manager::CHOOSE,
            'options'   => array(
                'left'   => array(
                    'title' => esc_html__( 'Left', 'tier-pricing-table' ),
                    'icon'  => 'eicon-text-align-left',
                ),
                'center' => array(
                    'title' => esc_html__( 'Center', 'tier-pricing-table' ),
                    'icon'  => 'eicon-text-align-center',
                ),
                'right'  => array(
                    'title' => esc_html__( 'Right', 'tier-pricing-table' ),
                    'icon'  => 'eicon-text-align-right',
                ),
            ),
            'selectors' => array(
                $title => 'text-align: {{VALUE}};',
            ),
        ) );
        $this->add_responsive_control( 'title_spacing', array(
            'label'      => esc_html__( 'Space below', 'tier-pricing-table' ),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => array('px', 'em'),
            'range'      => array(
                'px' => array(
                    'min' => 0,
                    'max' => 60,
                ),
            ),
            'selectors'  => array(
                $title => 'margin-bottom: {{SIZE}}{{UNIT}} !important;',
            ),
        ) );
        $this->end_controls_section();
    }

    protected function registerTableStyleControls() {
        $this->start_controls_section( 'table_style_section', array(
            'label'     => esc_html__( 'Table', 'tier-pricing-table' ),
            'tab'       => Controls_Manager::TAB_STYLE,
            'condition' => array(
                'display_type' => array('table', 'horizontal-table', 'tooltip'),
            ),
        ) );
        $table = '{{WRAPPER}} .tiered-pricing-table';
        $head = '{{WRAPPER}} .tiered-pricing-table th';
        $cells = '{{WRAPPER}} .tiered-pricing-table td';
        $this->add_control( 'table_head_heading', array(
            'label' => esc_html__( 'Header', 'tier-pricing-table' ),
            'type'  => Controls_Manager::HEADING,
        ) );
        $this->add_group_control( Group_Control_Typography::get_type(), array(
            'name'     => 'table_head_typography',
            'selector' => $head,
        ) );
        $this->add_control( 'table_head_color', array(
            'label'     => esc_html__( 'Text', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                $head => 'color: {{VALUE}} !important;',
            ),
        ) );
        $this->add_control( 'table_head_background', array(
            'label'     => esc_html__( 'Background', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                $head => 'background-color: {{VALUE}} !important;',
            ),
        ) );
        $this->add_control( 'table_rows_heading', array(
            'label'     => esc_html__( 'Rows', 'tier-pricing-table' ),
            'type'      => Controls_Manager::HEADING,
            'separator' => 'before',
        ) );
        $this->add_group_control( Group_Control_Typography::get_type(), array(
            'name'     => 'table_cell_typography',
            'selector' => $cells,
        ) );
        $this->add_control( 'table_cell_color', array(
            'label'     => esc_html__( 'Text', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                $cells => 'color: {{VALUE}};',
            ),
        ) );
        $this->add_control( 'table_row_background', array(
            'label'     => esc_html__( 'Background', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                '{{WRAPPER}} .tiered-pricing-table tbody tr:not(.tiered-pricing--active) td' => 'background-color: {{VALUE}};',
            ),
        ) );
        $this->add_control( 'table_row_alternate', array(
            'label'     => esc_html__( 'Every other row', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                '{{WRAPPER}} .tiered-pricing-table tbody tr:nth-child(even):not(.tiered-pricing--active) td' => 'background-color: {{VALUE}};',
            ),
        ) );
        $this->add_responsive_control( 'table_cell_padding', array(
            'label'      => esc_html__( 'Cell padding', 'tier-pricing-table' ),
            'type'       => Controls_Manager::DIMENSIONS,
            'size_units' => array('px', 'em'),
            'selectors'  => array(
                "{$head}, {$cells}" => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
            ),
            'separator'  => 'before',
        ) );
        $this->add_group_control( Group_Control_Border::get_type(), array(
            'name'     => 'table_cell_border',
            'label'    => esc_html__( 'Cell border', 'tier-pricing-table' ),
            'selector' => "{$head}, {$cells}",
        ) );
        $this->add_control( 'table_radius', array(
            'label'      => esc_html__( 'Corner radius', 'tier-pricing-table' ),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => array('px'),
            'range'      => array(
                'px' => array(
                    'min' => 0,
                    'max' => 30,
                ),
            ),
            'selectors'  => array(
                $table => 'border-radius: {{SIZE}}{{UNIT}}; overflow: hidden; border-collapse: separate !important; border-spacing: 0 !important;',
            ),
        ) );
        $this->add_group_control( Group_Control_Box_Shadow::get_type(), array(
            'name'     => 'table_shadow',
            'selector' => $table,
        ) );
        $this->end_controls_section();
    }

    protected function registerBlocksStyleControls() {
        $this->start_controls_section( 'blocks_style_section', array(
            'label'     => esc_html__( 'Blocks', 'tier-pricing-table' ),
            'tab'       => Controls_Manager::TAB_STYLE,
            'condition' => array(
                'display_type' => 'blocks',
            ),
        ) );
        $block = '{{WRAPPER}} .tiered-pricing-block';
        $this->add_responsive_control( 'blocks_gap', array(
            'label'      => esc_html__( 'Space between blocks', 'tier-pricing-table' ),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => array('px'),
            'range'      => array(
                'px' => array(
                    'min' => 0,
                    'max' => 40,
                ),
            ),
            'selectors'  => array(
                '{{WRAPPER}} .tiered-pricing-blocks' => 'gap: {{SIZE}}{{UNIT}};',
            ),
        ) );
        $this->add_control( 'blocks_background', array(
            'label'     => esc_html__( 'Background', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                "{$block}:not(.tiered-pricing--active)" => 'background-color: {{VALUE}} !important;',
            ),
        ) );
        $this->add_group_control( Group_Control_Border::get_type(), array(
            'name'     => 'blocks_border',
            'selector' => $block,
        ) );
        $this->add_control( 'blocks_radius', array(
            'label'      => esc_html__( 'Corner radius', 'tier-pricing-table' ),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => array('px'),
            'range'      => array(
                'px' => array(
                    'min' => 0,
                    'max' => 30,
                ),
            ),
            'selectors'  => array(
                $block => 'border-radius: {{SIZE}}{{UNIT}} !important;',
            ),
        ) );
        $this->add_responsive_control( 'blocks_padding', array(
            'label'      => esc_html__( 'Padding', 'tier-pricing-table' ),
            'type'       => Controls_Manager::DIMENSIONS,
            'size_units' => array('px', 'em'),
            'selectors'  => array(
                $block => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
            ),
        ) );
        $this->add_control( 'blocks_quantity_heading', array(
            'label'     => esc_html__( 'Quantity', 'tier-pricing-table' ),
            'type'      => Controls_Manager::HEADING,
            'separator' => 'before',
        ) );
        $this->add_group_control( Group_Control_Typography::get_type(), array(
            'name'     => 'blocks_quantity_typography',
            'selector' => '{{WRAPPER}} .tiered-pricing-block__quantity',
        ) );
        $this->add_control( 'blocks_quantity_color', array(
            'label'     => esc_html__( 'Color', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                '{{WRAPPER}} .tiered-pricing-block__quantity' => 'color: {{VALUE}};',
            ),
        ) );
        $this->add_control( 'blocks_price_heading', array(
            'label'     => esc_html__( 'Price', 'tier-pricing-table' ),
            'type'      => Controls_Manager::HEADING,
            'separator' => 'before',
        ) );
        $this->add_group_control( Group_Control_Typography::get_type(), array(
            'name'     => 'blocks_price_typography',
            'selector' => '{{WRAPPER}} .tiered-pricing-block__price',
        ) );
        $this->add_control( 'blocks_price_color', array(
            'label'     => esc_html__( 'Color', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                '{{WRAPPER}} .tiered-pricing-block__price' => 'color: {{VALUE}};',
            ),
        ) );
        $this->end_controls_section();
    }

    protected function registerOptionsStyleControls() {
        $this->start_controls_section( 'options_style_section', array(
            'label'     => esc_html__( 'Options', 'tier-pricing-table' ),
            'tab'       => Controls_Manager::TAB_STYLE,
            'condition' => array(
                'display_type' => 'options',
            ),
        ) );
        $option = '{{WRAPPER}} .tiered-pricing-option';
        $this->add_responsive_control( 'options_gap', array(
            'label'      => esc_html__( 'Space between options', 'tier-pricing-table' ),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => array('px'),
            'range'      => array(
                'px' => array(
                    'min' => 0,
                    'max' => 40,
                ),
            ),
            'selectors'  => array(
                "{$option}:not(:last-child)" => 'margin-bottom: {{SIZE}}{{UNIT}} !important;',
            ),
        ) );
        $this->add_control( 'options_background', array(
            'label'     => esc_html__( 'Background', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                "{$option}:not(.tiered-pricing--active)" => 'background-color: {{VALUE}} !important;',
            ),
        ) );
        $this->add_group_control( Group_Control_Border::get_type(), array(
            'name'     => 'options_border',
            'selector' => $option,
        ) );
        $this->add_control( 'options_radius', array(
            'label'      => esc_html__( 'Corner radius', 'tier-pricing-table' ),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => array('px'),
            'range'      => array(
                'px' => array(
                    'min' => 0,
                    'max' => 30,
                ),
            ),
            'selectors'  => array(
                $option => 'border-radius: {{SIZE}}{{UNIT}} !important;',
            ),
        ) );
        $this->add_group_control( Group_Control_Typography::get_type(), array(
            'name'      => 'options_quantity_typography',
            'label'     => esc_html__( 'Option text', 'tier-pricing-table' ),
            'selector'  => '{{WRAPPER}} .tiered-pricing-option__quantity',
            'separator' => 'before',
        ) );
        $this->add_control( 'options_quantity_color', array(
            'label'     => esc_html__( 'Option text color', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                '{{WRAPPER}} .tiered-pricing-option__quantity' => 'color: {{VALUE}};',
            ),
        ) );
        $this->add_group_control( Group_Control_Typography::get_type(), array(
            'name'     => 'options_price_typography',
            'label'    => esc_html__( 'Price', 'tier-pricing-table' ),
            'selector' => '{{WRAPPER}} .tiered-pricing-option-price',
        ) );
        $this->add_control( 'options_price_color', array(
            'label'     => esc_html__( 'Price color', 'tier-pricing-table' ),
            'type'      => Controls_Manager::COLOR,
            'selectors' => array(
                '{{WRAPPER}} .tiered-pricing-option-price' => 'color: {{VALUE}};',
            ),
        ) );
        $this->end_controls_section();
    }

    /* --- Output ----------------------------------------------------------------------------------------- */
    protected function render() {
        $settings = $this->get_settings_for_display();
        if ( !empty( $settings['product_id'] ) ) {
            $productId = (int) $settings['product_id'];
        } else {
            global $post;
            $productId = ( $post ? (int) $post->ID : 0 );
        }
        // the widget can name any product: only products the visitor may see (not drafts, private or hidden ones)
        $product = ( $productId ? wc_get_product( $productId ) : null );
        if ( !$product || !ProductAccess::canView( $product ) ) {
            $this->renderEditorNote();
            return;
        }
        PricingTable::getInstance()->renderPricingTable( $productId, null, WidgetSettings::toLayoutArgs( $settings ) );
    }

    /**
     * In the Elementor editor only: why the widget shows nothing here.
     */
    protected function renderEditorNote() {
        if ( !class_exists( Plugin::class ) || !Plugin::$instance->editor || !Plugin::$instance->editor->is_edit_mode() ) {
            return;
        }
        echo '<p class="tpt-elementor-note" style="margin:0;padding:12px 14px;border:1px dashed #c3c4c7;border-radius:6px;color:#50575e;font-size:13px;">' . esc_html__( 'Tiered Pricing Table: set a product ID, or place the widget on a product page template.', 'tier-pricing-table' ) . '</p>';
    }

}
