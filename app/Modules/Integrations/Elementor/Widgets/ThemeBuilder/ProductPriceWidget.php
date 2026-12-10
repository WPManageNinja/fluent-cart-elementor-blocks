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

class ProductPriceWidget extends Widget_Base
{
    use ProductWidgetTrait;

    public function get_name()
    {
        return 'fluentcart_product_price';
    }

    public function get_title()
    {
        return esc_html__('Product Price', 'fluent-cart-elementor-blocks');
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
        return ['product', 'price', 'cost', 'amount', 'fluent'];
    }

    public static function registerPriceStyleControls($widget, $selector = '{{WRAPPER}} .fluentcart-product-price')
    {
        $priceSelectors = $selector . ', '
            . $selector . ' .fct-price-range, '
            . $selector . ' .fct-product-prices, '
            . $selector . ' .fct-max-price, '
            . $selector . ' .fct-min-price';

        $widget->add_control(
            'price_color',
            [
                'label'     => esc_html__('Price Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $priceSelectors => 'color: {{VALUE}};',
                ],
            ]
        );

        $widget->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name'     => 'price_typography',
                'selector' => $priceSelectors,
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

        $this->add_responsive_control(
            'align',
            [
                'label'     => esc_html__('Alignment', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::CHOOSE,
                'options'   => [
                    'left'   => ['title' => esc_html__('Left', 'fluent-cart-elementor-blocks'), 'icon' => 'eicon-text-align-left'],
                    'center' => ['title' => esc_html__('Center', 'fluent-cart-elementor-blocks'), 'icon' => 'eicon-text-align-center'],
                    'right'  => ['title' => esc_html__('Right', 'fluent-cart-elementor-blocks'), 'icon' => 'eicon-text-align-right'],
                ],
                'selectors' => [
                    '{{WRAPPER}} .fluentcart-product-price' => 'text-align: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();

        // Style Section
        $this->start_controls_section(
            'style_section',
            [
                'label' => esc_html__('Style', 'fluent-cart-elementor-blocks'),
                'tab'   => Controls_Manager::TAB_STYLE,
            ]
        );

        static::registerPriceStyleControls($this);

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
        $renderer->renderPrices();
        $content = ob_get_clean();

        if ($content === '') {
            return;
        }

        echo '<div class="fluentcart-product-price" data-product-id="' . esc_attr($product->ID) . '">' . $content . '</div>';
    }
}
