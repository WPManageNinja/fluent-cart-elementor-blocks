<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits;

use Elementor\Controls_Manager;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductBuySectionWidget;

if (!defined('ABSPATH')) {
    exit;
}

// The Buy Section widget, flat or nested: one name, so either class renders the pages saved with the other.
trait ProductBuySectionTrait
{
    public function get_name()
    {
        return 'fluentcart_product_buy_section';
    }

    public function get_title()
    {
        return esc_html__('Product Buy Section', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-product-meta fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart-product'];
    }

    public function get_keywords()
    {
        return ['product', 'buy', 'cart', 'purchase', 'variants', 'fluent'];
    }

    protected function registerBuySectionControls($note = '')
    {
        $this->start_controls_section(
            'content_section',
            [
                'label' => esc_html__('Content', 'fluent-cart-elementor-blocks'),
                'tab'   => Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->registerProductSourceControls();

        if ($note) {
            $this->add_control('layout_note', [
                'type'            => Controls_Manager::RAW_HTML,
                'raw'             => esc_html($note),
                'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
            ]);
        }

        $this->end_controls_section();

        $this->start_controls_section(
            'button_style_section',
            [
                'label' => esc_html__('Buttons', 'fluent-cart-elementor-blocks'),
                'tab'   => Controls_Manager::TAB_STYLE,
            ]
        );

        ProductBuySectionWidget::registerBuySectionStyleControls($this);

        $this->end_controls_section();
    }

    // The Buy Section with its own layout.
    protected function renderDefaultBuySection()
    {
        $product = $this->getProduct($this->get_settings_for_display());

        if (!$product) {
            $this->renderPlaceholder(__('Please select a product or use this widget inside a product template.', 'fluent-cart-elementor-blocks'));
            return;
        }

        AssetLoader::loadSingleProductAssets();
        // Pro's variation selector styles and script, as core's Buy Section block.
        do_action('fluent_cart/advanced_variation/enqueue_assets');

        $renderer = new ProductRenderer($product);

        ob_start();
        $renderer->renderBuySection();
        $content = ob_get_clean();

        if ($content === '') {
            return;
        }

        echo '<div class="fluentcart-product-buy-section">' . $content . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core's markup
    }
}
