<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Background;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCart\App\Services\Renderer\RenderHelper;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductBuySectionTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

class ProductBuySectionWidget extends Widget_Base
{
    use ProductWidgetTrait;
    use ProductBuySectionTrait;

    public static function registerBuySectionStyleControls($widget, $selector = '{{WRAPPER}} .fct_buy_section')
    {
        $btnParts = [
            ' .wp-block-button__link',
            ' .fct-buy-now-btn',
            ' .fct-add-to-cart-btn',
            ' .fluent-cart-direct-checkout-button',
            ' .fluent-cart-add-to-cart-button',
        ];

        $btnSelector = implode(', ', array_map(fn($part) => $selector . $part, $btnParts));
        $btnHoverSelector = implode(', ', array_map(fn($part) => $selector . $part . ':hover', $btnParts));

        $buildBtnSelectors = function ($css) use ($selector, $btnParts) {
            $selectors = [];
            foreach ($btnParts as $part) {
                $selectors[$selector . $part] = $css;
            }
            return $selectors;
        };

        $buildBtnHoverSelectors = function ($css) use ($selector, $btnParts) {
            $selectors = [];
            foreach ($btnParts as $part) {
                $selectors[$selector . $part . ':hover'] = $css;
            }
            return $selectors;
        };

        $widget->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name'     => 'button_typography',
                'selector' => $btnSelector,
            ]
        );

        $widget->start_controls_tabs('button_style_tabs');

        $widget->start_controls_tab(
            'button_normal_tab',
            ['label' => esc_html__('Normal', 'fluent-cart-elementor-blocks')]
        );

        $widget->add_control(
            'button_text_color',
            [
                'label'     => esc_html__('Text Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => $buildBtnSelectors('color: {{VALUE}};'),
            ]
        );

        $widget->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name'     => 'button_background',
                'types'    => ['classic', 'gradient'],
                'selector' => $btnSelector,
            ]
        );

        $widget->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name'     => 'button_border',
                'selector' => $btnSelector,
            ]
        );

        $widget->end_controls_tab();

        $widget->start_controls_tab(
            'button_hover_tab',
            ['label' => esc_html__('Hover', 'fluent-cart-elementor-blocks')]
        );

        $widget->add_control(
            'button_hover_text_color',
            [
                'label'     => esc_html__('Text Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => $buildBtnHoverSelectors('color: {{VALUE}};'),
            ]
        );

        $widget->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name'     => 'button_hover_background',
                'types'    => ['classic', 'gradient'],
                'selector' => $btnHoverSelector,
            ]
        );

        $widget->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name'     => 'button_hover_border',
                'selector' => $btnHoverSelector,
            ]
        );

        $widget->end_controls_tab();
        $widget->end_controls_tabs();

        $widget->add_control(
            'button_border_radius',
            [
                'label'      => esc_html__('Border Radius', 'fluent-cart-elementor-blocks'),
                'type'       => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'separator'  => 'before',
                'selectors'  => $buildBtnSelectors('border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};'),
            ]
        );

        $widget->add_responsive_control(
            'button_padding',
            [
                'label'      => esc_html__('Padding', 'fluent-cart-elementor-blocks'),
                'type'       => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors'  => $buildBtnSelectors('padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};'),
            ]
        );

        // Per-button overrides — the shared controls above style Buy Now and
        // Add To Cart identically, but the two ship visually distinct (solid
        // vs outline). These register later, so a set value wins; !important
        // beats core's own button colors.
        static::registerSingleButtonColorControls(
            $widget,
            'buy_now',
            esc_html__('Buy Now Button', 'fluent-cart-elementor-blocks'),
            [
                $selector . ' .fluent-cart-direct-checkout-button',
                $selector . ' .fct-buy-now-btn',
            ]
        );

        static::registerSingleButtonColorControls(
            $widget,
            'add_to_cart',
            esc_html__('Add To Cart Button', 'fluent-cart-elementor-blocks'),
            [
                $selector . ' .fluent-cart-add-to-cart-button',
                $selector . ' .fct-add-to-cart-btn',
            ]
        );
    }

    /**
     * One button's color override set: heading + Normal/Hover tabs with text
     * and background colors, targeting only that button's classes.
     *
     * @param \Elementor\Widget_Base $widget
     * @param string                 $key    Control name prefix (buy_now / add_to_cart).
     * @param string                 $label
     * @param array<int, string>     $bases  Fully-prefixed base selectors.
     * @return void
     */
    public static function registerSingleButtonColorControls($widget, $key, $label, array $bases)
    {
        $normal = implode(', ', $bases);
        $hover = implode(', ', array_map(function ($base) {
            return $base . ':hover';
        }, $bases));

        // Empty label = the caller provides its own context (e.g. a dedicated
        // panel section named after the button) — skip the inline heading.
        if ($label !== '') {
            $widget->add_control(
                $key . '_heading',
                [
                    'label'     => $label,
                    'type'      => Controls_Manager::HEADING,
                    'separator' => 'before',
                ]
            );
        }

        $widget->start_controls_tabs($key . '_tabs');

        $widget->start_controls_tab(
            $key . '_tab_normal',
            ['label' => esc_html__('Normal', 'fluent-cart-elementor-blocks')]
        );

        $widget->add_control(
            $key . '_text_color',
            [
                'label'     => esc_html__('Text Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $normal => 'color: {{VALUE}} !important;',
                ],
            ]
        );

        $widget->add_control(
            $key . '_background',
            [
                'label'     => esc_html__('Background Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $normal => 'background-color: {{VALUE}} !important;',
                ],
            ]
        );

        $widget->end_controls_tab();

        $widget->start_controls_tab(
            $key . '_tab_hover',
            ['label' => esc_html__('Hover', 'fluent-cart-elementor-blocks')]
        );

        $widget->add_control(
            $key . '_hover_text_color',
            [
                'label'     => esc_html__('Text Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $hover => 'color: {{VALUE}} !important;',
                ],
            ]
        );

        $widget->add_control(
            $key . '_hover_background',
            [
                'label'     => esc_html__('Background Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $hover => 'background-color: {{VALUE}} !important;',
                ],
            ]
        );

        $widget->end_controls_tab();

        $widget->end_controls_tabs();
    }

    protected function register_controls()
    {
        $this->registerBuySectionControls();
    }

    protected function render()
    {
        // A layout saved by the nested Buy Section (Flexbox Container off, or an older core) keeps showing.
        $layout = (array) $this->get_data('elements');
        if (!array_filter(array_column($layout, 'elements'))) {
            $this->renderDefaultBuySection();
            return;
        }

        $product = $this->getProduct($this->get_settings_for_display());
        if (!$product) {
            $this->renderPlaceholder(__('Please select a product or use this widget inside a product template.', 'fluent-cart-elementor-blocks'));
            return;
        }

        AssetLoader::loadSingleProductAssets();
        do_action('fluent_cart/advanced_variation/enqueue_assets');

        $renderer = new ProductRenderer($product);
        if (method_exists($renderer, 'canRenderBuySection') && !$renderer->canRenderBuySection()) {
            return;
        }

        $print = function () use ($layout) {
            $this->printSavedElements($layout);
        };

        echo '<div class="fluentcart-product-buy-section">';
        // Cores before 2.3.4 have no section wrapper methods: print core's markup.
        $hasWrapper = method_exists($renderer, 'renderBuySectionWrapperStart');
        if ($hasWrapper) {
            $renderer->renderBuySectionWrapperStart();
        } else {
            echo '<div data-fluent-cart-product-pricing-section data-product-id="' . esc_attr($product->ID) . '" class="fct_buy_section">';
        }
        // Older core has no parent product: the widgets inside use their own product setting.
        if (method_exists(RenderHelper::class, 'renderWithProduct')) {
            RenderHelper::renderWithProduct($product, $print, 'buy_section');
        } else {
            $print();
        }
        if ($hasWrapper) {
            $renderer->renderBuySectionWrapperEnd();
        } else {
            echo '</div>';
        }
        echo '</div>';
    }

    private function printSavedElements(array $elements)
    {
        foreach ($elements as $data) {
            $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance((array) $data);
            if ($element) {
                $element->print_element();
            } elseif (!empty($data['elements'])) {
                // No container type with Flexbox Container off: keep its widgets, in order.
                echo '<div class="e-con">';
                $this->printSavedElements($data['elements']);
                echo '</div>';
            }
        }
    }

    // A nested Buy Section's saved layout keeps its own type. With Flexbox Container off there is none, and the editor
    // fails to load on a child it can't build, so the layout is skipped.
    protected function _get_default_child_type(array $element_data)
    {
        return \Elementor\Plugin::$instance->elements_manager->get_element_types($element_data['elType'] ?? '') ?: false;
    }
}
