<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\BuySectionChildTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The core Quantity block: how many to buy. Inside a Buy Section only, whose buttons read it.
 */
class QuantityWidget extends Widget_Base
{
    use ProductWidgetTrait;
    use BuySectionChildTrait;

    public function get_name()
    {
        return 'fluentcart_quantity';
    }

    public function get_title()
    {
        return esc_html__('Quantity', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-number-field fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart-product'];
    }

    public function get_keywords()
    {
        return ['product', 'quantity', 'qty', 'cart', 'fluent'];
    }

    protected function register_controls()
    {
        $this->start_controls_section('content_section', [
            'label' => esc_html__('Content', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('show_label', [
            'label'        => esc_html__('Show Label', 'fluent-cart-elementor-blocks'),
            'type'         => Controls_Manager::SWITCHER,
            'return_value' => 'yes',
            'default'      => 'yes',
        ]);

        $this->add_control('label', [
            'label'     => esc_html__('Label', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::TEXT,
            'default'   => __('Quantity', 'fluent-cart-elementor-blocks'),
            'condition' => ['show_label' => 'yes'],
        ]);

        $this->end_controls_section();

        $this->start_controls_section('text_style_section', [
            'label' => esc_html__('Quantity', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('text_color', [
            'label'     => esc_html__('Text Color', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::COLOR,
            'default'   => '',
            'selectors' => ['{{WRAPPER}} .fct-quantity-block' => 'color: {{VALUE}};'],
        ]);

        $this->add_control('border_radius', [
            'label'      => esc_html__('Border Radius', 'fluent-cart-elementor-blocks'),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => ['px', 'em', 'rem'],
            'range'      => ['px' => ['min' => 0, 'max' => 50]],
        ]);

        $this->end_controls_section();

        $this->registerPartStyleControls([
            'label_color'     => esc_html__('Label', 'fluent-cart-elementor-blocks'),
            'input_color'     => esc_html__('Quantity text', 'fluent-cart-elementor-blocks'),
            'button_color'    => esc_html__('Plus and minus', 'fluent-cart-elementor-blocks'),
            'button_bg_color' => esc_html__('Plus and minus background', 'fluent-cart-elementor-blocks'),
        ], [
            'label_font_size' => esc_html__('Label size', 'fluent-cart-elementor-blocks'),
        ]);
    }

    protected function render()
    {
        AssetLoader::loadSingleProductAssets();

        $product = $this->buySectionProduct(__('Put the Quantity inside a Buy Section.', 'fluent-cart-elementor-blocks'));
        if (!$product) {
            return;
        }

        $settings = $this->get_settings_for_display();
        $style = $this->partStyleVars('fct-qty', ['label', 'input', 'button', 'button_bg']);
        $radius = $settings['border_radius'] ?? null;
        if (is_array($radius) && is_numeric($radius['size'] ?? '') && in_array($radius['unit'] ?? '', ['px', 'em', 'rem'], true)) {
            // The stepper already reads this variable.
            $style .= '--fct-input-radius:' . (float) $radius['size'] . $radius['unit'] . ';';
        }

        (new ProductRenderer($product))->renderQuantity([
            'is_block'   => true,
            'input_id'   => wp_unique_id('fct-product-qty-input-'),
            'show_label' => ($settings['show_label'] ?? 'yes') === 'yes',
            'label'      => sanitize_text_field($settings['label'] ?? __('Quantity', 'fluent-cart-elementor-blocks')),
            'style'      => $style,
        ]);
    }
}
