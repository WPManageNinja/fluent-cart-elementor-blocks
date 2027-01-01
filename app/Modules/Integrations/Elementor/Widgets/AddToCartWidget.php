<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Background;
use FluentCart\App\Models\Product;
use FluentCart\App\Models\ProductVariation;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Controls\ProductVariationSelectControl;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\BuySectionChildTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

class AddToCartWidget extends Widget_Base
{
    use ProductWidgetTrait;
    use BuySectionChildTrait;

    // The pinned button, and the section's own button when the widget sits in a Buy Section.
    const BUTTON = '{{WRAPPER}} .wp-block-button__link, {{WRAPPER}} .fluent-cart-add-to-cart-button';
    const BUTTON_HOVER = '{{WRAPPER}} .wp-block-button__link:hover, {{WRAPPER}} .fluent-cart-add-to-cart-button:hover';

    public function get_name()
    {
        return 'fluent_cart_add_to_cart';
    }

    public function get_title()
    {
        return esc_html__('Add to Cart', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-product-add-to-cart fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart'];
    }

    public function get_keywords()
    {
        return ['cart', 'button', 'product', 'commerce', 'fluent'];
    }

    protected function register_controls()
    {
        // Content Section
        $this->start_controls_section(
            'content_section',
            [
                'label' => esc_html__('Content', 'fluent-cart-elementor-blocks'),
                'tab' => Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'variant_id',
            [
                'label' => esc_html__('Select Product Variation', 'fluent-cart-elementor-blocks'),
                'type' => (new ProductVariationSelectControl())->get_type(),
                'label_block' => true,
                'description' => esc_html__('Search and select the product variation.', 'fluent-cart-elementor-blocks'),
                'default' => '',
                'placeholder' => esc_html__('Search for a variation...', 'fluent-cart-elementor-blocks'),
                'query_params' => [
                        'subscription_status' => 'not_subscribable'
                ]
            ]
        );

        $this->add_control(
            'text',
            [
                'label'       => esc_html__('Button Text', 'fluent-cart-elementor-blocks'),
                'type'        => Controls_Manager::TEXT,
                'default'     => esc_html__('Add to Cart', 'fluent-cart-elementor-blocks'),
                'placeholder' => esc_html__('Add to Cart', 'fluent-cart-elementor-blocks'),
                'dynamic'     => [
                    'active' => true,
                ],
            ]
        );

        $this->add_control('section_note', [
            'type'            => Controls_Manager::RAW_HTML,
            'raw'             => esc_html__('In a Buy Section the button uses the variation picked in the section. The variation set here applies outside one.', 'fluent-cart-elementor-blocks'),
            'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
        ]);

        // In a Buy Section the button fills its slot, as the section's own; the pinned button has no such class.
        $this->add_control('section_fill', [
            'type'      => Controls_Manager::HIDDEN,
            'default'   => 'yes',
            'selectors' => ['{{WRAPPER}} .fluent-cart-add-to-cart-button' => 'width: 100%;'],
        ]);

        $this->end_controls_section();

        // Style Section
        $this->start_controls_section(
            'style_section',
            [
                'label' => esc_html__('Button Style', 'fluent-cart-elementor-blocks'),
                'tab'   => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name'     => 'button_typography',
                'selector' => self::BUTTON,
            ]
        );

        $this->start_controls_tabs('tabs_button_style');

        // Normal State
        $this->start_controls_tab(
            'tab_button_normal',
            [
                'label' => esc_html__('Normal', 'fluent-cart-elementor-blocks'),
            ]
        );

        $this->add_control(
            'button_text_color',
            [
                'label'     => esc_html__('Text Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    self::BUTTON => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name'     => 'button_background',
                'types'    => ['classic', 'gradient'],
                'selector' => self::BUTTON,
                // Re-render on change, so the editor gets .fct-has-background like the live page.
                'fields_options' => [
                    'background' => ['render_type' => 'template'],
                    'color'      => ['render_type' => 'template'],
                    'image'      => ['render_type' => 'template'],
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name'     => 'button_border',
                'selector' => self::BUTTON,
            ]
        );

        $this->add_control(
            'button_border_radius',
            [
                'label'      => esc_html__('Border Radius', 'fluent-cart-elementor-blocks'),
                'type'       => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                // No default: inherit WordPress core's button radius
                // (:where(.wp-block-button__link){border-radius:9999px}) so the
                // button matches the Gutenberg Add to Cart block out of the box.
                // Setting a default here would override that pill. User-overridable.
                'selectors'  => [
                    self::BUTTON => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name'     => 'button_box_shadow',
                'selector' => self::BUTTON,
            ]
        );

        $this->add_responsive_control(
            'button_padding',
            [
                'label'      => esc_html__('Padding', 'fluent-cart-elementor-blocks'),
                'type'       => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors'  => [
                    self::BUTTON => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'button_margin',
            [
                'label'      => esc_html__('Margin', 'fluent-cart-elementor-blocks'),
                'type'       => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors'  => [
                    self::BUTTON => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_tab();

        // Hover State
        $this->start_controls_tab(
            'tab_button_hover',
            [
                'label' => esc_html__('Hover', 'fluent-cart-elementor-blocks'),
            ]
        );

        $this->add_control(
            'button_hover_text_color',
            [
                'label'     => esc_html__('Text Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    self::BUTTON_HOVER => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name'     => 'button_hover_background',
                'types'    => ['classic', 'gradient'],
                'selector' => self::BUTTON_HOVER,
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name'     => 'button_hover_border',
                'selector' => self::BUTTON_HOVER,
            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name'     => 'button_hover_box_shadow',
                'selector' => self::BUTTON_HOVER,
            ]
        );

        $this->end_controls_tab();
        $this->end_controls_tabs();

        $this->end_controls_section();
    }

    protected function render()
    {

        $settings = $this->get_settings_for_display();
        $variantId = $settings['variant_id'];

        // In a Buy Section: the section's own button, so it follows the section's variation picker.
        $section = $this->enclosingBuySectionProduct();
        if ($section) {
            AssetLoader::loadAddToCartCss();
            ob_start();
            (new ProductRenderer($section))->renderAddToCartButton([
                'add_to_cart_text' => $settings['text'] !== '' ? $settings['text'] : __('Add To Cart', 'fluent-cart-elementor-blocks'),
            ]);
            $this->printButton((string) ob_get_clean(), ' data-product-id="' . esc_attr($section->ID) . '"');
            return;
        }

        // No variant selected (or it no longer exists / its product is gone).
        // Like core's Gutenberg Add to Cart block — which always renders the
        // button and treats the variant as optional config — show the button
        // anyway in the editor so the design is visible and every Style control
        // has a target. The front end renders nothing: a button with no variant
        // can't add anything to the cart.
        $variation = !empty($variantId) ? ProductVariation::query()->find($variantId) : null;
        $product = $variation ? Product::query()->find($variation->post_id) : null;

        if (!$product) {
            if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
                AssetLoader::loadAddToCartCss();
                $this->renderFallbackButton($settings['text'], $this->backgroundClass($settings));
            }
            return;
        }



        // Load assets
        AssetLoader::loadAddToCartCss();

        $attributes = [
            'variant_ids'  => [$variantId],
            'text'         => $settings['text'],
            'is_shortcode' => true, // Use shortcode mode to avoid Gutenberg wrapper conflict, but we style manually
            'extra_class'  => $this->backgroundClass($settings),
        ];

        // The ProductRenderer renders the button. 
        // We wrap it to ensure our selectors match if needed, but the selectors target .wp-block-button__link directly
        // which is what ProductRenderer outputs.
        ob_start();
        (new ProductRenderer($product, ['default_variation_id' => $variantId]))->renderAddToCartButtonBlock($attributes);
        $this->printButton((string) ob_get_clean());
    }

    // Core prints no Add To Cart for some products, such as a licensed simple one. Printing nothing lets
    // Elementor drop the whole widget box on the live page; the editor says why.
    private function printButton(string $button, string $wrapperAttributes = '')
    {
        if (trim($button) === '') {
            $this->renderPlaceholder(__('FluentCart shows no Add To Cart for this product, so the widget prints nothing.', 'fluent-cart-elementor-blocks'));
            return;
        }

        echo '<div class="fluent-cart-elementor-add-to-cart"' . $wrapperAttributes . '>' . $button . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core's markup; attributes escaped by the caller
    }

    /**
     * Editor-only fallback button, shown when no valid variant is selected yet.
     * Mirrors core's Gutenberg Add to Cart block, where the button always renders
     * and the variant is optional config. Uses the same wp-block-button__link
     * element the real button outputs so the Style controls apply. Non-functional
     * until a variant is chosen.
     *
     * @param string $text
     * @param string $extraClass
     * @return void
     */
    private function renderFallbackButton($text, $extraClass = '')
    {
        $text = ($text !== null && $text !== '') ? $text : __('Add To Cart', 'fluent-cart-elementor-blocks');

        echo '<div class="fluent-cart-elementor-add-to-cart">';
        echo '<button type="button" class="wp-block-button__link wp-element-button' . ($extraClass ? ' ' . esc_attr($extraClass) : '') . '"><span class="text">' . esc_html($text) . '</span></button>';
        echo '</div>';
    }
}
