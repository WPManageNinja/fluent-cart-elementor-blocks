<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\BuySectionChildTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

class ProductSkuWidget extends Widget_Base
{
    use ProductWidgetTrait;
    use BuySectionChildTrait;

    public function get_name()
    {
        return 'fluentcart_product_sku';
    }

    public function get_title()
    {
        return esc_html__('Product SKU', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-tags fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart-product'];
    }

    public function get_keywords()
    {
        return ['product', 'sku', 'identifier', 'code', 'fluent'];
    }

    public static function registerSkuStyleControls($widget, $selector = '{{WRAPPER}} .fct-product-sku')
    {
        $widget->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name'     => 'sku_label_typography',
                'label'    => esc_html__('Label Typography', 'fluent-cart-elementor-blocks'),
                'selector' => $selector . ' .fct-product-sku__label',
            ]
        );

        $widget->add_control(
            'sku_label_color',
            [
                'label'     => esc_html__('Label Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $selector . ' .fct-product-sku__label' => 'color: {{VALUE}};',
                ],
            ]
        );

        $widget->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name'     => 'sku_value_typography',
                'label'    => esc_html__('Value Typography', 'fluent-cart-elementor-blocks'),
                'selector' => $selector . ' .fct-product-sku__value',
            ]
        );

        $widget->add_control(
            'sku_value_color',
            [
                'label'     => esc_html__('Value Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $selector . ' .fct-product-sku__value' => 'color: {{VALUE}};',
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
        $this->registerPinnedVariantControls();

        $this->add_control(
            'show_label',
            [
                'label'        => esc_html__('Show Label', 'fluent-cart-elementor-blocks'),
                'type'         => Controls_Manager::SWITCHER,
                'label_on'     => esc_html__('Yes', 'fluent-cart-elementor-blocks'),
                'label_off'    => esc_html__('No', 'fluent-cart-elementor-blocks'),
                'return_value' => 'yes',
                'default'      => 'yes',
                'separator'    => 'before',
            ]
        );

        $this->add_control(
            'custom_label',
            [
                'label'       => esc_html__('Custom Label', 'fluent-cart-elementor-blocks'),
                'type'        => Controls_Manager::TEXT,
                'placeholder' => esc_html__('SKU:', 'fluent-cart-elementor-blocks'),
                'condition'   => [
                    'show_label' => 'yes',
                ],
            ]
        );

        $this->end_controls_section();

        // Style Section
        $this->start_controls_section(
            'sku_style_section',
            [
                'label' => esc_html__('Style', 'fluent-cart-elementor-blocks'),
                'tab'   => Controls_Manager::TAB_STYLE,
            ]
        );

        static::registerSkuStyleControls($this);

        $this->end_controls_section();
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();
        // In a Buy Section, at any depth, the section's product: its picker switches the SKU.
        $section = $this->enclosingBuySectionProduct();
        $product = $section ?: $this->getProduct($settings);

        if (!$product) {
            $this->renderPlaceholder(__('Please select a product or use this widget inside a product template.', 'fluent-cart-elementor-blocks'));
            return;
        }

        AssetLoader::loadSingleProductAssets();

        $showLabel = in_array($settings['show_label'] ?? 'yes', ['yes', 'no'], true)
            ? $settings['show_label']
            : 'yes';

        $label = sanitize_text_field($settings['custom_label'] ?? '');

        $variant = $section ? null : $this->pinnedVariant($product, $settings);

        $renderer = new ProductRenderer($product);

        ob_start();
        // A pinned SKU keeps its shell when empty, so a pick can fill it.
        $renderer->renderSku('', $showLabel === 'yes', $label, $variant, (bool) $variant);
        $content = ob_get_clean();

        if ($content === '') {
            return;
        }

        // The pinned mark keeps page load from switching it; a shopper's pick still does.
        $pinned = $variant ? ' data-fct-pinned-variant="' . esc_attr($variant->id) . '"' : '';
        echo '<div class="fluentcart-product-sku" data-product-id="' . esc_attr($product->ID) . '"' . $pinned . '>' . $content . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above; core's markup
    }
}