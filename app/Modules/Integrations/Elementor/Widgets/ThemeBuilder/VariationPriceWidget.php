<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\BuySectionChildTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The core Variation Price block: the price of the picked variation. Inside a Buy Section only, whose script switches it.
 */
class VariationPriceWidget extends Widget_Base
{
    use ProductWidgetTrait;
    use BuySectionChildTrait;

    public function get_name()
    {
        return 'fluentcart_variation_price';
    }

    public function get_title()
    {
        return esc_html__('Variation Price', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-product-price fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart-product'];
    }

    public function get_keywords()
    {
        return ['product', 'price', 'variation', 'sale', 'fluent'];
    }

    protected function register_controls()
    {
        $this->start_controls_section('text_style_section', [
            'label' => esc_html__('Price', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_group_control(Group_Control_Typography::get_type(), [
            'name'     => 'text_typography',
            'selector' => '{{WRAPPER}} .fct-variation-price',
        ]);

        $this->add_control('text_color', [
            'label'     => esc_html__('Text Color', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::COLOR,
            'default'   => '',
            'selectors' => ['{{WRAPPER}} .fct-variation-price' => 'color: {{VALUE}};'],
        ]);

        // On the price itself, as the block's margin: core gives it a top margin in a section.
        $this->add_responsive_control('price_margin', [
            'label'      => esc_html__('Margin', 'fluent-cart-elementor-blocks'),
            'type'       => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', 'em', 'rem', '%'],
            'selectors'  => ['{{WRAPPER}} .fct-variation-price' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};'],
        ]);

        $this->end_controls_section();

        $this->registerPartStyleControls([
            'sale_color'    => esc_html__('Sale price', 'fluent-cart-elementor-blocks'),
            'compare_color' => esc_html__('Compare price', 'fluent-cart-elementor-blocks'),
            'terms_color'   => esc_html__('Subscription terms', 'fluent-cart-elementor-blocks'),
            'suffix_color'  => esc_html__('Tax label', 'fluent-cart-elementor-blocks'),
        ], [
            'compare_font_size' => esc_html__('Compare price size', 'fluent-cart-elementor-blocks'),
            'terms_font_size'   => esc_html__('Subscription terms size', 'fluent-cart-elementor-blocks'),
            'suffix_font_size'  => esc_html__('Tax label size', 'fluent-cart-elementor-blocks'),
        ]);
    }

    protected function render()
    {
        AssetLoader::loadSingleProductAssets();

        $product = $this->buySectionProduct(__('Put the Variation Price inside a Buy Section.', 'fluent-cart-elementor-blocks'));
        if (!$product) {
            return;
        }

        (new ProductRenderer($product))->renderVariationPrice($this->partStyleVars('fct-vp', ['compare', 'terms', 'suffix', 'sale']));
    }
}
