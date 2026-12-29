<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Renderers;

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support\ProductCardLayouts;

use FluentCart\App\Models\Product;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductCardLayoutPresets;
use FluentCart\App\Services\Renderer\ProductCardRender;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCart\App\Services\Renderer\RenderHelper;
use FluentCart\App\Services\Renderer\ShopAppRenderer;
use FluentCart\Framework\Pagination\CursorPaginator;
use FluentCart\Framework\Support\Arr;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support\ProductAttributeSwatches;

class ElementorShopAppRenderer extends ShopAppRenderer
{
    protected $cardElements = [];

    protected $shopLayout = [];

    protected $clientId = '';

    public function __construct($products = [], $config = [])
    {
        $this->cardElements = Arr::get($config, 'card_elements', []);
        $this->clientId = Arr::get($config, 'client_id', '');
        $this->shopLayout = Arr::get($config, 'shop_layout', []);

        // Layout cards page through core's own AJAX render, so the card elements cache is not needed.
        if ($this->clientId && !Arr::get($config, 'card_layout', '')) {
            set_transient(
                'fc_el_collection_' . $this->clientId,
                $this->cardElements,
                48 * HOUR_IN_SECONDS
            );
            // Masonry is cached with the cards, so a later AJAX page staggers as page 1 does.
            set_transient(
                'fc_el_masonry_' . $this->clientId,
                (bool) Arr::get($config, 'masonry', false),
                48 * HOUR_IN_SECONDS
            );

            // Cache badge settings on the SAME lifecycle as the card layout (only
            // this uncached render path runs, never a cache hit), so AJAX
            // pagination can re-apply the Sale/Sold Out overlays. Only when a
            // badge is actually enabled.
            $badgeSettings = Arr::get($config, 'badge_settings', []);
            $badgesActive = Arr::get($badgeSettings, 'show_sale_badge') === 'yes'
                || Arr::get($badgeSettings, 'show_sold_out_badge') === 'yes';
            if ($badgesActive) {
                set_transient('fc_el_badges_' . $this->clientId, $badgeSettings, 48 * HOUR_IN_SECONDS);
            } else {
                delete_transient('fc_el_badges_' . $this->clientId);
            }
        }

        parent::__construct($products, $config);

        // Apply user-set filter labels from the Elementor widget controls.
        // ShopAppRenderer builds $this->filters with hardcoded labels from taxonomy slugs;
        // the widget stores the user's custom label in $config['filters'][$key]['label'].
        $configFilters = Arr::get($config, 'filters', []);
        foreach ($this->filters as $key => &$filter) {
            $userLabel = Arr::get($configFilters, $key . '.label');
            if ($userLabel) {
                $filter['label'] = $userLabel;
            }
        }
        unset($filter);
    }

    public function render()
    {
        AssetLoader::loadProductArchiveAssets();

        $layoutTypes = array_column($this->shopLayout, 'element_type');

        // If no shop layout configured, fall back to parent render
        if (empty($layoutTypes)) {
            parent::render();
            return;
        }

        // Group sections by structural position
        $wrapperInnerTypes = ['filter', 'product_grid'];
        $beforeWrapper = [];
        $insideWrapper = [];
        $afterWrapper = [];

        foreach ($layoutTypes as $type) {
            if (in_array($type, $wrapperInnerTypes, true)) {
                $insideWrapper[] = $type;
            } elseif ($type === 'paginator') {
                $afterWrapper[] = $type;
            } else {
                $beforeWrapper[] = $type;
            }
        }

        $isFullWidth = !$this->isFilterEnabled ? ' fct-full-container-width ' : '';
        $filterRenderer = new \FluentCart\App\Services\Renderer\ProductFilterRender($this->filters);

        $wrapperAttributes = [
            'class' => 'fct-products-wrapper-inner mode-' . $this->viewMode . $isFullWidth,
            'data-fluent-cart-product-wrapper-inner' => '',
            'data-per-page' => $this->per_page,
            'data-order-type' => $this->order_type,
            'data-live-filter' => $this->liveFilter,
            'data-paginator' => $this->paginator,
            // Holds values from the URL. esc_attr() leaves brackets, which WordPress would read as a shortcode.
            'data-default-filters' => str_replace(
                ['[', ']', '&#91;', '&#93;'],
                ['&#x5B;', '&#x5D;', '&#x5B;', '&#x5D;'],
                (string) wp_json_encode($this->defaultFilters)
            ),
        ];
        // As core's Products block: Paginator.js sends these back so AJAX pages keep the layout.
        if (Arr::get($this->config, 'card_layout', '')) {
            ProductCardLayoutPresets::enqueueAssets();
            $wrapperAttributes['data-card-layout'] = Arr::get($this->config, 'card_layout');
            $wrapperAttributes['data-price-format'] = $this->priceFormat;
            if (Arr::get($this->config, 'layout_options')) {
                $wrapperAttributes['data-layout-options'] = wp_json_encode(Arr::get($this->config, 'layout_options'));
            }
        }
        ?>
        <div class="fct-products-wrapper" data-fluent-cart-shop-app data-fluent-cart-product-wrapper role="main"
            aria-label="<?php esc_attr_e('Products', 'fluent-cart-elementor-blocks'); ?>">
            <?php
            // Render before-wrapper sections (view_switcher, sort_by) in a shared container
            if (!empty($beforeWrapper)) {
                ?>
                <div class="fct-shop-toolbar">
                    <?php
                    foreach ($beforeWrapper as $type) {
                        $this->renderLayoutSection($type, $filterRenderer);
                    }
                    ?>
                </div>
                <?php
            }

            if (!empty($insideWrapper)) {
                ?>
                <div <?php RenderHelper::renderAtts($wrapperAttributes); ?>>
                    <?php
                    foreach ($insideWrapper as $type) {
                        $this->renderLayoutSection($type, $filterRenderer);
                    }
                    ?>

                    <div class="fluent-cart-product-loader loader-hidden" data-fluent-cart-product-loader>
                        <div class="fluent-cart-product-spinner"></div>
                    </div>
                </div>
                <?php
            }

            // Render after-wrapper sections (paginator)
            foreach ($afterWrapper as $type) {
                $this->renderLayoutSection($type, $filterRenderer);
            }
            ?>
        </div>
        <?php
    }

    private function renderLayoutSection($type, $filterRenderer)
    {
        switch ($type) {
            case 'view_switcher':
                $this->renderViewSwitcherOnly();
                break;
            case 'sort_by':
                $this->renderSortByOnly();
                break;
            case 'filter':
                $this->renderFilter($filterRenderer);
                break;
            case 'product_grid':
                $this->renderProductGrid();
                break;
            case 'paginator':
                if ($this->paginator === 'numbers') {
                    $this->renderPaginator();
                }
                break;
        }
    }

    /**
     * Render just the view switcher buttons (grid/list toggle + filter toggle),
     * wrapped in the standard container div.
     */
    private function renderViewSwitcherOnly()
    {
        // A grid-only layout (Floating) has no Grid/List buttons, so without filters there is nothing to show here.
        if ($this->isGridOnly && !$this->isFilterEnabled) {
            return;
        }
        ?>
        <div class="fct-shop-view-switcher-wrap">
            <?php $this->renderViewSwitcherButton(); ?>
        </div>
        <?php
    }

    /**
     * Render just the sort-by dropdown, wrapped in the standard container div.
     */
    private function renderSortByOnly()
    {
        if ($this->isFilterEnabled) {
            ?>
            <div class="fct-shop-sort-by-wrap">
                <?php $this->renderSortByFilter(); ?>
            </div>
            <?php
        }
    }

    /**
     * Render the product grid container with product cards or no-products message.
     */
    private function renderProductGrid()
    {
        // Also on the first card, but an empty first load has no card.
        $hasOwnCards = $this->clientId && !Arr::get($this->config, 'card_layout', '');
        ?>
        <div class="fct-products-container grid-columns-<?php echo esc_attr($this->productBoxGridSize); ?>"
            data-fluent-cart-shop-app-product-list role="list"
            <?php if ($hasOwnCards) : ?>
            data-template-provider="elementor" data-fluent-client-id="<?php echo esc_attr($this->clientId); ?>"
            <?php endif; ?>
            aria-label="<?php esc_attr_e('Product list', 'fluent-cart-elementor-blocks'); ?>">
            <?php
            if ($this->products->count() !== 0) {
                $this->renderProduct();
            } else {
                ProductRenderer::renderNoProductFound();
            }
            ?>
        </div>
        <?php
    }

    public function renderProduct()
    {
        if (Arr::get($this->config, 'card_layout', '')) {
            parent::renderProduct();
            return;
        }

        $products = $this->products;

        $cursor = '';
        if ($products instanceof CursorPaginator) {
            $cursor = wp_parse_args(wp_parse_url($products->nextPageUrl(), PHP_URL_QUERY));
        }

        foreach ($products as $index => $product) {
            $cursorAttr = '';
            if ($index === 0) {
                $cursorAttr = Arr::get($cursor, 'cursor', '');
            }

            $this->renderCardWithLayout($product, $cursorAttr, $index === 0);
        }
    }

    private function renderCardWithLayout(Product $product, $cursorAttr = '', $isFirst = false)
    {
        $cardRender = new ProductCardRender(
            $product,
            [
                'cursor' => $cursorAttr,
                'price_format' => $this->priceFormat
            ]
        );

        $cursorData = '';
        if ($cursorAttr) {
            $cursorData = 'data-fluent-cart-cursor="' . esc_attr($cursorAttr) . '"';
        }

        $providerAttr = '';
        if ($isFirst && $this->clientId) {
            $providerAttr = 'data-template-provider="elementor" data-fluent-client-id="' . esc_attr($this->clientId) . '"';
        }
        ?>
        <article data-fluent-cart-shop-app-single-product data-fct-product-card="" class="fct-product-card<?php echo Arr::get($this->config, 'masonry') ? ' fct-card-masonry' : ''; ?>" <?php echo $cursorData; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php echo $providerAttr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            aria-label="
    <?php echo esc_attr(sprintf(
                __('%s product card', 'fluent-cart-elementor-blocks'),
                $product->post_title
            ));
            ?>">
            <?php static::renderCardElements($cardRender, $this->cardElements, $product); ?>
        </article>
        <?php
    }

    /**
     * Render card elements in the given order.
     * Shared between initial render and AJAX preload callback.
     */
    public static function renderCardElements(ProductCardRender $cardRender, array $cardElements, $product = null)
    {
        foreach ($cardElements as $element) {
            $type = Arr::get($element, 'element_type', '');
            switch ($type) {
                case 'image':
                    $cardRender->renderProductImage();
                    break;
                case 'title':
                    $cardRender->renderTitle();
                    break;
                case 'excerpt':
                    $cardRender->renderExcerpt();
                    break;
                case 'price':
                    $cardRender->renderPrices();
                    break;
                case 'rating':
                    // With Classic's Product Rating settings, core's rating block; without (an older
                    // core), the shop card's own rating, gated on the store's Show Rating In Shop.
                    if (is_array(Arr::get($element, '_part_settings'))) {
                        echo ProductCardLayouts::renderClassicRow($cardRender, $element); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered block markup
                    } elseif (method_exists($cardRender, 'renderStarRating')) {
                        $cardRender->renderStarRating();
                    }
                    break;
                case 'quick_view':
                    echo ProductCardLayouts::renderClassicRow($cardRender, $element); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered block markup
                    break;
                case 'button':
                    $cardRender->showBuyButton();
                    break;
                case 'swatches':
                    echo ProductAttributeSwatches::render($product, $element, 'elementor-repeater-item-' . Arr::get($element, '_id', '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    break;
            }
        }
    }
}
