<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits;

use Elementor\Controls_Manager;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductGalleryWidget;

if (!defined('ABSPATH')) {
    exit;
}

// The Product Gallery widget, flat or nested: one name, so either class renders the pages saved with the other.
trait ProductGalleryTrait
{
    public function get_name()
    {
        return 'fluentcart_product_gallery';
    }

    public function get_title()
    {
        return esc_html__('Product Gallery', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-product-images fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart-product'];
    }

    public function get_keywords()
    {
        return ['product', 'gallery', 'images', 'photos', 'fluent'];
    }

    protected function registerGallerySection($note = '')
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

        ProductGalleryWidget::registerGalleryContentControls($this);

        $this->end_controls_section();
    }

    // The gallery with its own layout.
    protected function renderLayoutGallery()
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
        $renderer->renderGallery(ProductGalleryWidget::galleryRenderArgs($settings));
        $content = ob_get_clean();

        if ($content === '') {
            return;
        }

        echo '<div class="fluentcart-product-gallery" data-product-id="' . esc_attr($product->ID) . '">' . $content . '</div>';
    }
}
