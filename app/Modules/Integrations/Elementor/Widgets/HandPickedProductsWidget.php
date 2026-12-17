<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use FluentCart\App\Hooks\Handlers\BlockEditors\HandPickedProducts\InnerBlocks\InnerBlocks;
use FluentCart\App\Modules\Data\ProductDataSetup;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductCardLayoutPresets;
use FluentCart\App\Services\Renderer\ProductCardRender;
use FluentCart\App\Services\Renderer\RenderHelper;
use FluentCart\App\Vite;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Controls\ProductSelectControl;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The core Hand-Picked Products block for Elementor: the picked products as core's Classic cards in core's grid.
 * Core decides which picks show (published, picked order, the limit).
 */
class HandPickedProductsWidget extends Widget_Base
{
    // The block's default "Products per page".
    const DEFAULT_LIMIT = 9;

    public function get_name()
    {
        return 'fluent_cart_hand_picked_products';
    }

    public function get_title()
    {
        return esc_html__('Hand-Picked Products', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-products fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart'];
    }

    public function get_keywords()
    {
        return ['products', 'hand-picked', 'selected', 'grid', 'fluent', 'cart'];
    }

    // Not cached: prices and stock change without an edit to the page.
    protected function is_dynamic_content(): bool
    {
        return true;
    }

    protected function register_controls()
    {
        $this->start_controls_section('products_section', [
            'label' => esc_html__('Products', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('product_ids', [
            'label'       => esc_html__('Products', 'fluent-cart-elementor-blocks'),
            'type'        => (new ProductSelectControl())->get_type(),
            'multiple'    => true,
            'label_block' => true,
            'default'     => [],
            'placeholder' => esc_html__('Search for products...', 'fluent-cart-elementor-blocks'),
        ]);

        $this->end_controls_section();
    }

    protected function render()
    {
        $result = self::buildHtml($this->get_settings_for_display());

        if ($result['status'] === 'ready') {
            echo $result['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core's card markup, escaped by core
            return;
        }

        // As the block, nothing to show prints nothing on the page; the editor shows why.
        if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
            // The add-on's editor placeholder, as Product Carousel shows it.
            echo '<div class="fluent-cart-placeholder" style="text-align:center; padding: 40px 20px; background: #f0f0f1; border: 1px dashed #ccc; border-radius: 4px;">'
                . '<div style="font-size: 48px; margin-bottom: 10px;"><i class="eicon-products"></i></div>'
                . '<p style="margin: 0; color: #666;">' . esc_html($result['message']) . '</p></div>';
        }
    }

    /**
     * The grid of cards, or the note for the editor.
     *
     * @param array $settings The widget's settings.
     * @return array {status: ready|placeholder, html?, message?}
     */
    public static function buildHtml(array $settings): array
    {
        $productIds = self::productIds($settings);
        if (!$productIds) {
            return ['status' => 'placeholder', 'message' => __('Select products in the Products section.', 'fluent-cart-elementor-blocks')];
        }

        $products = InnerBlocks::products($productIds, self::DEFAULT_LIMIT);
        if (!$products) {
            return ['status' => 'placeholder', 'message' => __('None of the picked products are published.', 'fluent-cart-elementor-blocks')];
        }

        self::enqueueAssets();
        // The cards' swatches and ratings batch their queries over these products.
        ProductDataSetup::setProductsCache($products);

        $gridId = RenderHelper::uniqueId('fct-hand-picked-grid');

        ob_start();
        echo '<div class="fct-hand-picked-products">';
        // The block's columns per device; only whole numbers and this id go in.
        echo '<style>' . InnerBlocks::gridStyle([], $gridId) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core builds it from integers and the id
        echo '<div id="' . esc_attr($gridId) . '" class="fct-hand-picked-products-grid">';
        foreach ($products as $product) {
            // Core's Classic card, the card the block draws.
            (new ProductCardRender($product, ['card_layout' => 'classic']))->render();
        }
        echo '</div></div>';

        return ['status' => 'ready', 'html' => (string) ob_get_clean()];
    }

    /**
     * The picker's saved IDs, each once, in the picked order.
     *
     * @return int[]
     */
    private static function productIds(array $settings): array
    {
        $ids = $settings['product_ids'] ?? [];

        return array_values(array_unique(array_filter(array_map('absint', is_array($ids) ? $ids : explode(',', (string) $ids)))));
    }

    /**
     * The block's files: product cards, the Classic card's layout styles and the grid. In render(), not
     * get_style_depends(): Elementor remembers a page's widget files after the first visit and stops asking.
     */
    public static function enqueueAssets(): void
    {
        AssetLoader::loadProductArchiveAssets();
        ProductCardLayoutPresets::enqueueAssets();
        Vite::enqueueStyle('fluentcart-hand-picked-products-css', 'public/hand-picked-products/hand-picked-products.scss');
    }
}
