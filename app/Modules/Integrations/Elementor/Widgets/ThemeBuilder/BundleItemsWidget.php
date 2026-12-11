<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Widget_Base;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\BuySectionChildTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The core Bundle Items block: what the picked bundle variant contains. Inside a Buy Section only, whose script
 * switches it.
 */
class BundleItemsWidget extends Widget_Base
{
    use ProductWidgetTrait;
    use BuySectionChildTrait;

    public function get_name()
    {
        return 'fluentcart_bundle_items';
    }

    public function get_title()
    {
        return esc_html__('Bundle Items', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-bullet-list fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart-product'];
    }

    public function get_keywords()
    {
        return ['product', 'bundle', 'items', 'kit', 'fluent'];
    }

    protected function register_controls()
    {
        $this->registerPartStyleControls([
            'title_color'  => esc_html__('Title', 'fluent-cart-elementor-blocks'),
            'item_color'   => esc_html__('Items', 'fluent-cart-elementor-blocks'),
            'toggle_color' => esc_html__('See more', 'fluent-cart-elementor-blocks'),
        ], [
            'title_font_size'  => esc_html__('Title size', 'fluent-cart-elementor-blocks'),
            'item_font_size'   => esc_html__('Items size', 'fluent-cart-elementor-blocks'),
            'toggle_font_size' => esc_html__('See more size', 'fluent-cart-elementor-blocks'),
        ]);
    }

    protected function render()
    {
        AssetLoader::loadSingleProductAssets();

        $product = $this->buySectionProduct(__('Put the Bundle Items inside a Buy Section.', 'fluent-cart-elementor-blocks'));
        if (!$product) {
            return;
        }

        (new ProductRenderer($product))->renderBundleItems($this->partStyleVars('fct-bi', ['title', 'item', 'toggle']));
    }
}
