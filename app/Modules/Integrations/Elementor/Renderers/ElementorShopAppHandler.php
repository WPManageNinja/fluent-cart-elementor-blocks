<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Renderers;

use FluentCart\Api\Resource\ShopResource;
use FluentCart\Api\Taxonomy;
use FluentCart\App\Helpers\Helper;
use FluentCart\App\Hooks\Handlers\ShortCodes\ShopAppHandler;
use FluentCart\Framework\Support\Arr;

class ElementorShopAppHandler extends ShopAppHandler
{
    protected $cardElements = [];

    protected $shopLayout = [];

    protected $clientId = '';

    protected $badgeSettings = [];

    protected $layoutOptions = [];

    protected $masonry = false;

    public function setCardElements(array $cardElements)
    {
        $this->cardElements = $cardElements;
        $this->clientId = 'el_' . md5(wp_json_encode($cardElements) . wp_unique_id());
    }

    public function setShopLayout(array $shopLayout)
    {
        $this->shopLayout = $shopLayout;
    }

    public function setBadgeSettings(array $badgeSettings)
    {
        $this->badgeSettings = $badgeSettings;
    }

    /** Whether the Classic cards stagger (the Masonry switch), for every page of the grid. */
    public function setMasonry(bool $masonry)
    {
        $this->masonry = $masonry;
    }

    /** A layout card's switches (ProductCardLayouts::cardOptions()), for every page of the grid. */
    public function setLayoutOptions(array $layoutOptions)
    {
        $this->layoutOptions = $layoutOptions;
    }

    public function renderView()
    {
        ob_start();
        (new ElementorShopAppRenderer(
            $this->getProducts(),
            $this->buildRendererConfig()
        ))->render();
        return ob_get_clean();
    }

    private function getProducts()
    {
        $params = $this->buildQueryConfig();
        $products = ShopResource::get($params);

        return [
            'products' => ($products['products']->setCollection(
                $products['products']->getCollection()->transform(function ($product) {
                    $product->setAppends(['view_url', 'has_subscription']);
                    return $product;
                })
            )),
            'total' => $products['total']
        ];
    }

    private function buildQueryConfig()
    {
        $paginatorMethod = $this->shortcodeAttributes['paginator'] === 'numbers' ? 'simple' : 'cursor';

        $defaultFilters = $this->shortcodeAttributes['default_filters'];
        $customFilters = $this->shortcodeAttributes['custom_filters'];

        $filters = $this->shortcodeAttributes['filters'];
        $enableFilters = Arr::get($filters, 'enabled', false) === true;

        $allowOutOfStock = Arr::get($defaultFilters, 'enabled', false) === true &&
            Arr::get($defaultFilters, 'allow_out_of_stock', false) === true;

        if (Arr::get($defaultFilters, 'enabled') != 1) {
            $defaultFilters = [];
        }

        $status = ["post_status" => ["column" => "post_status", "operator" => "in", "value" => ["publish"]]];

        $ownerTerms = Helper::parseTermIdsForFilter($defaultFilters);

        // URL term ids reach the query as term lists; replacing the taxonomy settings would drop show_empty and the label.
        $filters = array_merge($filters, array_diff_key($this->urlFilters, Taxonomy::getTaxonomies()));

        // Auto-scope to the queried term on a product taxonomy archive (parity
        // with the Divi module) — this is what makes the Product Category
        // template work as an archive template: it scopes the grid to the
        // current category/brand instead of listing the whole store.
        $archiveTaxonomy = $this->applyArchiveScope($ownerTerms, $filters, $customFilters);
        // The archive hides this filter, so a pick of it in an old link does not count.
        $urlTerms = Helper::parseTermIdsForFilter(array_diff_key($this->urlFilters, [$archiveTaxonomy => 1]));

        // Older cores ignore selected_taxonomy_filters, so they need one merged list.
        if (!method_exists(Taxonomy::class, 'withChildTerms')) {
            $ownerTerms = Helper::mergeTermIdsForFilter($ownerTerms, $urlTerms);
            $urlTerms = [];
        }

        return [
            "select"                   => '*',
            "with"                     => ['detail', 'variants', 'categories', 'licensesMeta'],
            "selected_status"          => true,
            "status"                   => $status,
            "shop_app_default_filters" => $defaultFilters,
            "default_filters"          => $defaultFilters,
            "taxonomy_filters"         => $ownerTerms,
            "selected_taxonomy_filters" => $urlTerms,
            "paginate"                 => $this->shortcodeAttributes['per_page'],
            "per_page"                 => $this->shortcodeAttributes['per_page'],
            'filters'                  => $filters,
            'paginate_using'           => $paginatorMethod,
            'pagination_type'          => $paginatorMethod,
            'allow_out_of_stock'       => $allowOutOfStock,
            'live_filter'              => $this->shortcodeAttributes['live_filter'],
            'enable_filters'           => $enableFilters,
            'custom_filters'           => $customFilters,
            // Core skips picks of it on later pages too.
            'archive_taxonomy'         => $archiveTaxonomy,
        ];
    }

    /**
     * When the shop is rendered on a product taxonomy archive (e.g. an
     * Elementor Theme Builder archive template for product-categories), scope
     * the grid to the queried term and hide that taxonomy's own sidebar filter.
     * Ports the Divi ShopApp module's applyArchiveScope so the Category (and
     * Shop) templates behave as archive templates.
     *
     * Only acts inside a real taxonomy archive (is_tax) — plain pages and the
     * main shop are untouched.
     *
     * @param array $ownerTerms  taxonomy slug => [term ids] (by ref)
     * @param array $filters     filter labels and settings keyed by taxonomy (by ref)
     * @param array|string $customFilters  the sidebar's filters; core draws its 'taxonomies' list (by ref)
     * @return string The archive's taxonomy, or '' when this is not a product archive.
     */
    private function applyArchiveScope(array &$ownerTerms, array &$filters, &$customFilters)
    {
        if (!is_tax(get_object_taxonomies('fluent-products'))) {
            return '';
        }

        $queried = get_queried_object();
        // Core's later pages know only getTaxonomies(), so another taxonomy would limit just the first page.
        $taxonomies = array_merge(['product-categories', 'product-brands'], Taxonomy::getTaxonomies());
        if (!($queried instanceof \WP_Term) || !in_array($queried->taxonomy, $taxonomies, true)) {
            return '';
        }

        // Like core, the archive's term replaces the widget's own limit in that taxonomy only.
        $ownerTerms[$queried->taxonomy] = [(int) $queried->term_id];

        // Hide the archive taxonomy's own filter — the archive already
        // constrains it, and picking a different term would AND with the
        // archive scope and return nothing. Price / the other taxonomies still
        // apply within the archive.
        unset($filters[$queried->taxonomy]);
        if (!empty($customFilters['taxonomies'])) {
            $customFilters['taxonomies'] = array_values(array_diff($customFilters['taxonomies'], [$queried->taxonomy]));
        }

        return $queried->taxonomy;
    }

    private function buildRendererConfig()
    {
        $config = $this->buildQueryConfig();
        $config['card_elements'] = $this->cardElements;
        $config['client_id'] = $this->clientId;
        $config['shop_layout'] = $this->shopLayout;
        $config['badge_settings'] = $this->badgeSettings;
        $config['view_mode'] = $this->shortcodeAttributes['view_mode'];
        $config['product_box_grid_size'] = $this->shortcodeAttributes['product_box_grid_size'];
        $config['price_format'] = $this->shortcodeAttributes['price_format'];
        // Core's handler already reset an unknown layout to ''.
        $config['card_layout'] = Arr::get($this->shortcodeAttributes, 'card_layout', '');
        $config['layout_options'] = $this->layoutOptions;
        $config['masonry'] = $this->masonry;
        $config['enable_wildcard_filter'] = $this->shortcodeAttributes['enable_wildcard_filter'];
        $config['enable_wildcard_for_post_content'] = $this->shortcodeAttributes['enable_wildcard_for_post_content'];
        return $config;
    }
}
