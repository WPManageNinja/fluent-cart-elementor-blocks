<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

class ProductStockWidget extends Widget_Base
{
    use ProductWidgetTrait;

    public function get_name()
    {
        return 'fluentcart_product_stock';
    }

    public function get_title()
    {
        return esc_html__('Product Stock', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-product-stock fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart-product'];
    }

    public function get_keywords()
    {
        return ['product', 'stock', 'availability', 'inventory', 'fluent'];
    }

    public static function registerStockStyleControls($widget, $selector = '{{WRAPPER}} .fct-product-stock')
    {
        $widget->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name'     => 'stock_typography',
                'selector' => $selector . ' .fct-stock-badge',
            ]
        );

        $widget->add_control(
            'in_stock_color',
            [
                'label'     => esc_html__('In Stock Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $selector . ' .fct-stock-badge.fct_status_badge_in-stock' => 'color: {{VALUE}} !important;',
                ],
            ]
        );

        $widget->add_control(
            'out_of_stock_color',
            [
                'label'     => esc_html__('Out of Stock Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $selector . ' .fct-stock-badge.fct_status_badge_out-of-stock' => 'color: {{VALUE}} !important;',
                ],
            ]
        );

        // Badge controls — the status renders as a pill, so each state gets
        // its own background alongside the shared shape controls.
        $widget->add_control(
            'in_stock_background',
            [
                'label'     => esc_html__('In Stock Background', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'separator' => 'before',
                'selectors' => [
                    $selector . ' .fct-stock-badge.fct_status_badge_in-stock' => 'background-color: {{VALUE}} !important;',
                ],
            ]
        );

        $widget->add_control(
            'out_of_stock_background',
            [
                'label'     => esc_html__('Out of Stock Background', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $selector . ' .fct-stock-badge.fct_status_badge_out-of-stock' => 'background-color: {{VALUE}} !important;',
                ],
            ]
        );

        $widget->add_responsive_control(
            'stock_badge_padding',
            [
                'label'      => esc_html__('Badge Padding', 'fluent-cart-elementor-blocks'),
                'type'       => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em'],
                'selectors'  => [
                    $selector . ' .fct-stock-badge' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
                ],
            ]
        );

        $widget->add_responsive_control(
            'stock_badge_border_radius',
            [
                'label'      => esc_html__('Badge Border Radius', 'fluent-cart-elementor-blocks'),
                'type'       => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%'],
                'selectors'  => [
                    $selector . ' .fct-stock-badge' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
                ],
            ]
        );
    }

    protected function register_controls()
    {
        $this->start_controls_section(
            'content_section',
            [
                'label' => esc_html__('Content', 'fluent-cart-elementor-blocks'),
                'tab'   => Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->registerProductSourceControls();

        $this->end_controls_section();

        // Style Section
        $this->start_controls_section(
            'style_section',
            [
                'label' => esc_html__('Style', 'fluent-cart-elementor-blocks'),
                'tab'   => Controls_Manager::TAB_STYLE,
            ]
        );

        static::registerStockStyleControls($this);

        $this->end_controls_section();
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();
        $product = $this->getProduct($settings);

        if (!$product) {
            $this->renderPlaceholder(__('Please select a product or use this widget inside a product template.', 'fluent-cart-elementor-blocks'));
            return;
        }

        AssetLoader::loadSingleProductAssets();

        $renderer = new ProductRenderer($product);

        ob_start();
        $renderer->renderStockAvailability();
        $content = ob_get_clean();

        if ($content === '') {
            return;
        }

        echo '<div class="fluentcart-product-stock" data-product-id="' . esc_attr($product->ID) . '">' . $content . '</div>';
    }
}
