<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use FluentCart\App\Helpers\Helper;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCart\Framework\Support\Arr;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\BuySectionChildTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The core Variation Selector block: the product's variation picker. Inside a Buy Section only, whose script binds it.
 */
class VariationSelectorWidget extends Widget_Base
{
    use ProductWidgetTrait;
    use BuySectionChildTrait;

    const PARTS = ['button', 'button_bg', 'button_border', 'selected', 'selected_bg', 'selected_border', 'tab', 'tab_active', 'label'];

    public function get_name()
    {
        return 'fluentcart_variation_selector';
    }

    public function get_title()
    {
        return esc_html__('Variation Selector', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-select fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart-product'];
    }

    public function get_keywords()
    {
        return ['product', 'variation', 'variants', 'options', 'swatches', 'fluent'];
    }

    protected function register_controls()
    {
        $this->start_controls_section('text_style_section', [
            'label' => esc_html__('Text', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_group_control(Group_Control_Typography::get_type(), [
            'name'     => 'text_typography',
            'selector' => '{{WRAPPER}} .fct-product-variations-block',
        ]);

        $this->add_control('text_color', [
            'label'     => esc_html__('Text Color', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::COLOR,
            'default'   => '',
            'selectors' => ['{{WRAPPER}} .fct-product-variations-block' => 'color: {{VALUE}};'],
        ]);

        $this->end_controls_section();

        $this->registerPartStyleControls([
            'button_color'          => esc_html__('Button text', 'fluent-cart-elementor-blocks'),
            'button_bg_color'       => esc_html__('Button background', 'fluent-cart-elementor-blocks'),
            'button_border_color'   => esc_html__('Button border', 'fluent-cart-elementor-blocks'),
            'selected_color'        => esc_html__('Selected button text', 'fluent-cart-elementor-blocks'),
            'selected_bg_color'     => esc_html__('Selected button background', 'fluent-cart-elementor-blocks'),
            'selected_border_color' => esc_html__('Selected button border', 'fluent-cart-elementor-blocks'),
            'tab_color'             => esc_html__('Tab', 'fluent-cart-elementor-blocks'),
            'tab_active_color'      => esc_html__('Active tab', 'fluent-cart-elementor-blocks'),
            'label_color'           => esc_html__('Option label', 'fluent-cart-elementor-blocks'),
        ], [
            'button_font_size' => esc_html__('Button text size', 'fluent-cart-elementor-blocks'),
            'label_font_size'  => esc_html__('Option label size', 'fluent-cart-elementor-blocks'),
        ]);
    }

    protected function render()
    {
        AssetLoader::loadSingleProductAssets();
        do_action('fluent_cart/advanced_variation/enqueue_assets');

        $product = $this->buySectionProduct(__('Put the Variation Selector inside a Buy Section.', 'fluent-cart-elementor-blocks'));
        if (!$product) {
            return;
        }

        // As core: an advanced product with no options yet has nothing to pick.
        if ($product->detail->variation_type === Helper::PRODUCT_TYPE_ADVANCE_VARIATION
            && empty(Arr::get((array) $product->detail->other_info, 'attribute_config'))) {
            return;
        }

        ob_start();
        (new ProductRenderer($product))->renderVariationDisplay();
        $picker = ob_get_clean();
        if (trim($picker) === '') {
            return;
        }

        $style = $this->partStyleVars('fct-vb', self::PARTS);
        printf(
            '<div class="fct-product-variations-block" data-product-id="%1$s"%2$s>%3$s</div>',
            esc_attr($product->ID),
            $style ? ' style="' . esc_attr($style) . '"' : '',
            $picker // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core's markup
        );
    }
}
