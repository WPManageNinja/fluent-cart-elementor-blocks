<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor;


use FluentCart\App\Helpers\Helper;
use FluentCart\App\Services\Renderer\MiniCartRenderer;
use FluentCart\App\Services\Renderer\ProductCardRender;
use FluentCart\Framework\Support\Arr;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Controls\AttributeTermsControl;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Controls\ProductSelectControl;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Controls\ProductVariationSelectControl;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Controls\ReviewLayoutPresetControl;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Renderers\ElementorShopAppRenderer;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support\ProductAttributeSwatches;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support\ProductCardLayouts;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support\ProFeature;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support\ReviewSupport;
use FluentCartElementorBlocks\App\Services\Badges\BadgeRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\AddToCartWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\BuyNowWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\CartWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\CheckoutWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\CurrencySwitcherWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\CustomerDashboardButtonWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\CustomerDashboardWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\HandPickedProductsWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\MiniCartWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ProductCardWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ProductCarouselWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ProductCategoriesListWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ReceiptWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\SearchBarWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ShopAppWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\StoreLogoWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\TabsWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductTitleWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductGalleryWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductGalleryNestedWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\GalleryContentWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\GalleryControlsWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductPriceWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductStockWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductExcerptWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductBuySectionWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductBuySectionNestedWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\VariationSelectorWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\VariationPriceWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\QuantityWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\BundleItemsWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductContentWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductInfoWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductSkuWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductPackageDescriptionWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\RelatedProductsWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductRatingWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductReviewSummaryWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\WriteAReviewButtonWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductReviewFormWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductReviewListWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductReviewsWidget;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Documents\FluentCartProduct;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Documents\FluentCartProductPost;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Conditions\FluentCartCondition;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Conditions\FluentCartArchiveCondition;
use FluentCartElementorBlocks\App\Utils\Enqueuer\Enqueue;

class ElementorIntegration
{
    public function register()
    {
        if (!defined('ELEMENTOR_VERSION')) {
            return;
        }

        \add_action('elementor/elements/categories_registered', [$this, 'registerCategories']);
        \add_action('elementor/widgets/register', [$this, 'registerWidgets']);
        \add_action('elementor/controls/register', [$this, 'registerControls']);
        \add_action('elementor/editor/after_enqueue_scripts', [$this, 'enqueueEditorScripts']);

        // Short Codes dropdown in the panel WYSIWYG toolbar (Order Receipt's
        // Message control). Elementor clones the base 'elementorwpeditor'
        // config into every panel WYSIWYG, so registering on that base editor
        // is the supported way in; the TinyMCE plugin hides the button unless
        // the edited widget is the Order Receipt.
        // Priority 11 is load-bearing: Elementor's get_wp_editor_config() runs
        // remove_all_filters('mce_buttons', 10) / ('mce_external_plugins', 10)
        // before printing the base editor — priority-10 callbacks never fire.
        \add_filter('mce_external_plugins', [$this, 'registerShortCodeTinyMcePlugin'], 11, 2);
        \add_filter('mce_buttons', [$this, 'registerShortCodeTinyMceButton'], 11, 2);
        \add_action('elementor/frontend/after_enqueue_scripts', [$this, 'enqueueFrontendScripts']);
        \add_action('elementor/preview/enqueue_styles', [$this, 'enqueuePreviewStyles']);
        \add_action('elementor/widget/before_render_content', [$this, 'maybeEnqueueSingleProductSync']);
        \add_action('elementor/widget/before_render_content', [$this, 'maybeEnqueueAdvancedVariation']);

        \add_filter('fluent_cart/products_views/preload_collection_elementor', [$this, 'preloadProductCollectionsAjax'], 10, 2);

        // FluentCart core provides a fallback template for product taxonomy
        // archives (category/brand pages) and asks builder integrations first
        // via this filter before loading it. Defer whenever an Elementor Pro
        // Theme Builder archive template claims the current request, so the
        // designer's layout wins and core's fallback covers everything else.
        // Same contract the Divi addon implements.
        \add_filter('fluent_cart/template/disable_taxonomy_fallback', [$this, 'deferToThemeBuilderArchive']);

        // Theme Builder integration (requires Elementor Pro or ProElements).
        // Deferred to after_setup_theme: this method runs on fluentcart_loaded
        // (inside plugins_loaded), and ProElements — which shares the ElementorPro
        // namespace but sorts after fluent-cart* in the plugin load order — has not
        // registered its autoloader yet at that point. after_setup_theme runs after
        // every plugin has loaded, and before any of the hooks below fire
        // (elementor/documents/register earliest at init 0, register_conditions on wp_loaded).
        \add_action('after_setup_theme', [$this, 'registerThemeBuilderIntegration']);
    }

    /**
     * Wire the Elementor Pro Theme Builder integration.
     */
    public function registerThemeBuilderIntegration()
    {
        if (!class_exists('\ElementorPro\Modules\ThemeBuilder\Module')) {
            return;
        }

        \add_action('elementor/documents/register', [$this, 'registerDocuments']);
        \add_action('elementor/theme/register_conditions', [$this, 'registerConditions']);
        \add_filter('elementor/theme/need_override_location', [$this, 'themeTemplateInclude'], 10, 2);
        // \add_filter('elementor_pro/utils/get_public_post_types', [$this, 'removeFluentProductsFromGenericConditions']);

        // Disable FluentCart core's auto single product rendering when a Theme Builder template is active
        \add_filter('fluent_cart/disable_auto_single_product_page', [$this, 'maybeDisableAutoSingleProduct']);
        // Core appends reviews to the product content; a Theme Builder single template places its own reviews widget.
        \add_filter('fluent_cart/product/append_reviews_to_content', [$this, 'maybeSkipReviewAppendForSingleTemplate'], 10, 2);
    }

    public function registerCategories($elements_manager)
    {
        $elements_manager->add_category('fluent-cart', [
            'title' => esc_html__('FluentCart', 'fluent-cart-elementor-blocks'),
            'icon' => 'fa fa-shopping-cart',
        ]);

        // Product widgets live here; product documents re-declare it, other pages need it too.
        $elements_manager->add_category('fluent-cart-product', [
            'title' => esc_html__('FluentCart Product', 'fluent-cart-elementor-blocks'),
            'icon'  => 'fa fa-shopping-cart',
        ]);
    }

    public function registerWidgets($widgets_manager)
    {
        $widgets_manager->register(new AddToCartWidget());
        $widgets_manager->register(new BuyNowWidget());
        $widgets_manager->register(new MiniCartWidget());
        $widgets_manager->register(new CartWidget());
        $widgets_manager->register(new ShopAppWidget());
        $widgets_manager->register(new ProductCardWidget());
        $widgets_manager->register(new ProductCarouselWidget());
        $widgets_manager->register(new ProductCategoriesListWidget());
        $widgets_manager->register(new CheckoutWidget());
        $widgets_manager->register(new ReceiptWidget());
        $widgets_manager->register(new CustomerDashboardButtonWidget());
        $widgets_manager->register(new CustomerDashboardWidget());
        $widgets_manager->register(new SearchBarWidget());
        $widgets_manager->register(new StoreLogoWidget());

        if (static::canShowTabs()) {
            $widgets_manager->register(new TabsWidget());
        }

        if (static::canShowHandPicked()) {
            $widgets_manager->register(new HandPickedProductsWidget());
        }

        // Needs a core with multi-currency
        if (class_exists('\FluentCart\App\Modules\MultiCurrency\Services\CurrencySwitcher')) {
            $widgets_manager->register(new CurrencySwitcherWidget());
        }

        // Theme Builder product widgets
        $widgets_manager->register(new ProductTitleWidget());
        if (static::canNestGallery()) {
            $widgets_manager->register(new ProductGalleryNestedWidget());
            $widgets_manager->register(new GalleryContentWidget());
            $widgets_manager->register(new GalleryControlsWidget());
        } else {
            $widgets_manager->register(new ProductGalleryWidget());
        }
        $widgets_manager->register(new ProductPriceWidget());
        $widgets_manager->register(new ProductStockWidget());
        $widgets_manager->register(new ProductSkuWidget());
        $widgets_manager->register(new ProductPackageDescriptionWidget());
        $widgets_manager->register(new ProductExcerptWidget());
        if (static::canNestBuySection()) {
            $widgets_manager->register(new ProductBuySectionNestedWidget());
            $widgets_manager->register(new VariationSelectorWidget());
            $widgets_manager->register(new VariationPriceWidget());
            $widgets_manager->register(new QuantityWidget());
            $widgets_manager->register(new BundleItemsWidget());
        } else {
            $widgets_manager->register(new ProductBuySectionWidget());
        }
        $widgets_manager->register(new ProductContentWidget());
        $widgets_manager->register(new ProductInfoWidget());
        $widgets_manager->register(new RelatedProductsWidget());

        // Only once core has the reviews feature (FluentCart 1.7.0): these
        // widgets build their panels from core's review classes, and on an
        // older core that would fatal in the editor — see
        // ReviewSupport::coreHasReviews().
        if (ReviewSupport::coreHasReviews()) {
            $widgets_manager->register(new ProductRatingWidget());
            $widgets_manager->register(new ProductReviewSummaryWidget());
            $widgets_manager->register(new WriteAReviewButtonWidget());
            $widgets_manager->register(new ProductReviewFormWidget());
            $widgets_manager->register(new ProductReviewListWidget());
            $widgets_manager->register(new ProductReviewsWidget());
        }
    }

    public function registerControls($controls_manager)
    {
        $controls_manager->register(new ProductVariationSelectControl());
        $controls_manager->register(new ProductSelectControl());

        if (static::canShowHandPicked()) {
            $controls_manager->register(new AttributeTermsControl());
        }

        // The layout picker reads core's presets; same gate as the widgets.
        if (ReviewSupport::coreHasReviews()) {
            $controls_manager->register(new ReviewLayoutPresetControl());
        }
    }

    /**
     * Let Elementor Pro's Theme Builder handle the archive when it has an
     * applicable archive document for the current request (Pro's conditions
     * manager resolves each document's display conditions against the request,
     * so an unrelated archive template never triggers this). Uses the same
     * FluentCart fallback opt-out contract as the Divi integration.
     *
     * @param bool $disable
     * @return bool
     */
    public function deferToThemeBuilderArchive($disable)
    {
        if ($disable || !class_exists('\ElementorPro\Modules\ThemeBuilder\Module')) {
            return $disable;
        }

        // Only act on FluentCart's own taxonomy archives — any other request
        // is none of this adapter's business, whatever core asks about.
        $taxonomies = get_object_taxonomies('fluent-products');
        if (empty($taxonomies) || !is_tax($taxonomies)) {
            return $disable;
        }

        $documents = \ElementorPro\Modules\ThemeBuilder\Module::instance()
            ->get_conditions_manager()
            ->get_documents_for_location('archive');

        if (!empty($documents)) {
            return true;
        }

        return $disable;
    }

    public function preloadProductCollectionsAjax($view, $args)
    {
        $products = Arr::get($args, 'products', []);
        $clientId = Arr::get($args, 'client_id', '');

        $cardElements = get_transient('fc_el_collection_' . $clientId);
        if (!$cardElements) {
            return $view;
        }

        // Re-apply the widget's Sale/Sold Out overlays on paginated pages. Page 1
        // wraps the render inline; here we read the settings cached under the same
        // client id and register the same image-block closures around the loop, so
        // the cards keep both the configured layout AND their badges.
        $badgeSettings = get_transient('fc_el_badges_' . $clientId);
        $badgeHooks = is_array($badgeSettings) ? BadgeRenderer::cardBadgeClosures($badgeSettings, true) : null;
        if ($badgeHooks) {
            \add_action('fluent_cart/product/group/before_image_block', $badgeHooks['before'], 10, 1);
            \add_action('fluent_cart/product/group/after_image_block', $badgeHooks['after'], 10, 1);
        }

        // Page 1 staggers its cards when the widget's Masonry is on; its later pages do the same.
        $cardClass = get_transient('fc_el_masonry_' . $clientId) ? 'fct-product-card fct-card-masonry' : 'fct-product-card';

        ob_start();
        $isFirst = true;

        foreach ($products as $product) {
            $product->setAppends(['view_url', 'has_subscription']);
            $cardRender = new ProductCardRender($product, []);

            $providerAttr = '';
            if ($isFirst) {
                $providerAttr = 'data-template-provider="elementor" data-fluent-client-id="' . esc_attr($clientId) . '"';
                $isFirst = false;
            }
            ?>
            <article data-fluent-cart-shop-app-single-product data-fct-product-card="" class="<?php echo esc_attr($cardClass); ?>" <?php echo $providerAttr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> aria-label="<?php echo esc_attr(sprintf(
                    /* translators: %s: product name. */
                    __('%s product card', 'fluent-cart-elementor-blocks'),
                    $product->post_title
                ));
                ?>">
                <?php ElementorShopAppRenderer::renderCardElements($cardRender, $cardElements, $product); ?>
            </article>
            <?php
        }

        BadgeRenderer::removeCardBadgeHooks($badgeHooks);

        return ob_get_clean();
    }

    /**
     * A version that changes when the file does.
     *
     * Falls back to the plugin's version if the file cannot be read, which is
     * the behaviour this replaces - never worse than it was.
     *
     * @param string $relativePath
     * @return string
     */
    protected static function assetVersion(string $relativePath): string
    {
        // This file is four directories below the plugin's root; there is no
        // path constant to ask, only a URL one.
        $path = dirname(__FILE__, 5) . '/' . $relativePath;
        $stamp = file_exists($path) ? filemtime($path) : false;

        return $stamp ? (string) $stamp : FLUENTCART_ELEMENTOR_BLOCKS_VERSION;
    }

    public function enqueueEditorScripts()
    {
        // The Tabs widget's nested-element type for the editor.
        if (static::canShowTabs()) {
            Enqueue::script(
                'fluent-cart-elementor-tabs-editor',
                'elementor/tabs-editor.js',
                ['elementor-editor', 'jquery'],
                FLUENTCART_ELEMENTOR_BLOCKS_VERSION,
                true
            );
        }

        // Product Gallery's nested-element type for the editor.
        if (static::canNestGallery()) {
            Enqueue::script(
                'fluent-cart-elementor-gallery-editor',
                'elementor/gallery-editor.js',
                ['elementor-editor', 'jquery'],
                FLUENTCART_ELEMENTOR_BLOCKS_VERSION,
                true
            );
        }

        // Hand-Picked Products' notes on the widths and prices. Versioned by its file: a cached older copy would not
        // know a newer note and would leave it showing.
        if (static::canShowHandPicked()) {
            Enqueue::script(
                'fluent-cart-elementor-hand-picked-products-editor',
                'elementor/hand-picked-products-editor.js',
                ['elementor-editor', 'jquery'],
                static::assetVersion('assets/hand-picked-products-editor.js'),
                true
            );
            // The Product attributes picker. After the editor script that sets the REST root and nonce it reads.
            Enqueue::script(
                'fluent-cart-elementor-attribute-terms-control',
                'elementor/attribute-terms-control.js',
                ['elementor-editor', 'jquery', 'fluent-cart-elementor-editor'],
                static::assetVersion('assets/attribute-terms-control.js'),
                true
            );
        }

        $svgIcon = '<svg width="300" height="300" viewBox="0 0 300 300" fill="none" xmlns="http://www.w3.org/2000/svg"><rect width="300" height="300" rx="30" fill="#00009F"/><path d="M136.561 205.944H47.1367L61.1704 173.491C65.2906 163.963 74.6784 157.795 85.0589 157.795H191.584L184.338 174.551C176.098 193.607 157.322 205.944 136.561 205.944Z" fill="white"/><path d="M210.643 142.439H84.8574L92.1035 125.683C100.344 106.627 119.12 94.2905 139.881 94.2905H248.565L234.531 126.743C230.411 136.271 221.023 142.439 210.643 142.439Z" fill="white"/></svg>';
        $svgBase64 = base64_encode($svgIcon);

        // Versioned by the file rather than by the plugin. The panel's
        // stylesheet changes between releases far more often than the version
        // constant does, and a browser holding the previous copy does not
        // render a stale panel - it renders an unstyled one, because the rules
        // a new control needs are simply not in the file it kept.
        wp_enqueue_style(
            'fluent-cart-elementor-editor-css',
            FLUENTCART_ELEMENTOR_BLOCKS_URL . 'assets/css/elementor-editor.css',
            [],
            static::assetVersion('assets/css/elementor-editor.css')
        );

        wp_register_style('fluent-cart-elementor-editor-badge', false, [], FLUENTCART_VERSION);
        wp_enqueue_style('fluent-cart-elementor-editor-badge');
        wp_add_inline_style('fluent-cart-elementor-editor-badge', '
            .elementor-element .icon .fluent-cart-widget-icon::after {
                content: "";
                position: absolute;
                top: 4px;
                right: 4px;
                width: 16px;
                height: 16px;
                background: url("data:image/svg+xml;base64,' . $svgBase64 . '") center / contain no-repeat;
            }
        ');

        // A $ coin in exchange arrows, drawn as a mask so it takes the panel's icon colour
        $currencyIcon = 'url("data:image/svg+xml;base64,' . base64_encode(CurrencySwitcherWidget::ICON_SVG) . '") center / contain no-repeat';
        wp_add_inline_style('fluent-cart-elementor-editor-badge', '
            .fluent-cart-currency-switcher-widget-icon::before {
                content: "";
                display: inline-block;
                width: 1em;
                height: 1em;
                background-color: currentColor;
                mask: ' . $currencyIcon . ';
                -webkit-mask: ' . $currencyIcon . ';
            }
        ');

        // Pro widgets' tiles carry the admin's amber Pro crown while Pro is inactive
        if (!CurrencySwitcherWidget::isAvailable()) {
            wp_add_inline_style('fluent-cart-elementor-editor-badge', ProFeature::tileCrownCss(['fluent_cart_currency_switcher']));
        }

        $restInfo = Helper::getRestInfo();

        Enqueue::script(
            'fluent-cart-elementor-editor',
            'elementor/product-variation-select-control.js',
            ['elementor-editor', 'jquery'],
            FLUENTCART_VERSION,
            true
        );

        Enqueue::script(
            'fluent-cart-elementor-product-select',
            'elementor/product-select-control.js',
            ['elementor-editor', 'jquery'],
            FLUENTCART_VERSION,
            true
        );

        // Disables the controls a widget has marked as needing Pro. The
        // stylesheet dims them; only this takes them out of the tab order.
        Enqueue::script(
            'fluent-cart-elementor-pro-feature-guard',
            'elementor/pro-feature-guard.js',
            ['elementor-editor'],
            FLUENTCART_VERSION,
            true
        );

        // Quick-pick chips under a swatch row's Label Name. Reads its names from fluentCartElementor.i18n.
        Enqueue::script(
            'fluent-cart-elementor-swatch-label-chips',
            'elementor/swatch-label-chips.js',
            ['elementor-editor', 'fluent-cart-elementor-editor'],
            FLUENTCART_VERSION,
            true
        );

        // The Attributes picker keeps the order you pick, as Gutenberg's list.
        Enqueue::script(
            'fluent-cart-elementor-swatch-pick-order',
            'elementor/swatch-pick-order.js',
            ['elementor-editor', 'jquery'],
            FLUENTCART_VERSION,
            true
        );

        // The sample card under each swatch tab's switch. Reads its strings from fluentCartElementor.i18n.
        Enqueue::script(
            'fluent-cart-elementor-swatch-sample-card',
            'elementor/swatch-sample-card.js',
            ['elementor-editor', 'fluent-cart-elementor-editor'],
            FLUENTCART_VERSION,
            true
        );

        Enqueue::script(
            'fluent-cart-elementor-review-layout-picker',
            'elementor/review-layout-picker.js',
            ['elementor-editor', 'jquery'],
            FLUENTCART_VERSION,
            true
        );

        \wp_localize_script('fluent-cart-elementor-editor', 'fluentCartElementor', [
            'restUrl' => \trailingslashit($restInfo['url']),
            'nonce' => $restInfo['nonce'],
            // Strings for the Select2-based product/variation controls. Elementor
            // renders panel UI from the PHP control definitions, so these are the
            // only editor strings JavaScript builds itself — translate them here
            // and hand them over, the same way core feeds its JS through
            // wp_localize_script rather than wp_set_script_translations.
            'i18n'    => [
                'searchProducts'  => \__('Search for products...', 'fluent-cart-elementor-blocks'),
                'searchVariation' => \__('Search for a variation...', 'fluent-cart-elementor-blocks'),
                'unknownProduct'  => \__('Unknown Product', 'fluent-cart-elementor-blocks'),
                // Quick picks for a swatch row's Label Name, as in the Gutenberg swatches settings.
                'labelPresetsTitle' => \__('Suggested labels', 'fluent-cart-elementor-blocks'),
                'labelPresets'      => [
                    \__('Pack', 'fluent-cart-elementor-blocks'),
                    \__('Plan', 'fluent-cart-elementor-blocks'),
                    \__('Size', 'fluent-cart-elementor-blocks'),
                    \__('Bundle', 'fluent-cart-elementor-blocks'),
                ],
                // The sample card under each swatch tab's switch (swatch-sample-card.js), as Gutenberg's.
                'swatchSample'      => [
                    'cardPreview'  => \__('Card preview', 'fluent-cart-elementor-blocks'),
                    'off'          => \__('Off: no options on the card.', 'fluent-cart-elementor-blocks'),
                    'tee'          => \__('Classic Tee', 'fluent-cart-elementor-blocks'),
                    'pods'         => \__('Espresso Pods', 'fluent-cart-elementor-blocks'),
                    'color'        => \__('Color', 'fluent-cart-elementor-blocks'),
                    'size'         => \__('Size', 'fluent-cart-elementor-blocks'),
                    'option'       => \__('Option', 'fluent-cart-elementor-blocks'),
                    'colors'       => [
                        \__('Navy', 'fluent-cart-elementor-blocks'),
                        \__('Mustard', 'fluent-cart-elementor-blocks'),
                        \__('Sage', 'fluent-cart-elementor-blocks'),
                        \__('Rust', 'fluent-cart-elementor-blocks'),
                        \__('Sand', 'fluent-cart-elementor-blocks'),
                        \__('Plum', 'fluent-cart-elementor-blocks'),
                    ],
                    /* translators: %s is a pack size, e.g. 6 */
                    'podsCount'    => \__('%s pods', 'fluent-cart-elementor-blocks'),
                    'sampler'      => \__('Sampler', 'fluent-cart-elementor-blocks'),
                    /* translators: %s is an attribute value, e.g. XL */
                    'soldOut'      => \__('%s, sold out', 'fluent-cart-elementor-blocks'),
                    /* translators: %s is how many more options the card has */
                    'more'         => \__('%s more', 'fluent-cart-elementor-blocks'),
                    /* translators: %s is the picked value of each row, e.g. Navy · S */
                    'selected'     => \__('Selected: %s', 'fluent-cart-elementor-blocks'),
                ],
            ],
        ]);

        // Data for the Short Codes toolbar dropdown (Order Receipt Message).
        \wp_localize_script('fluent-cart-elementor-editor', 'fceReceiptShortCodes', [
            'buttonLabel' => \__('Short Codes', 'fluent-cart-elementor-blocks'),
            'groups' => $this->receiptShortCodeGroups(),
        ]);

        // The {{:}} button face styling lives in the TinyMCE plugin itself
        // (inline on the element in onPostRender) — stylesheet rules proved
        // unreliable against the skin's per-state colors.
    }

    /**
     * TinyMCE external plugin for the Short Codes dropdown. Registered only on
     * Elementor's base panel editor — never on regular wp-admin editors.
     *
     * @param array  $plugins
     * @param string $editorId
     * @return array
     */
    public function registerShortCodeTinyMcePlugin($plugins, $editorId = '')
    {
        if ($editorId !== 'elementorwpeditor') {
            return $plugins;
        }

        $plugins = (array) $plugins;

        // TinyMCE loads this URL as-is (no wp_enqueue versioning), so carry
        // the plugin version explicitly — otherwise browsers keep the cached
        // copy across releases.
        $plugins['fce_shortcodes'] = \add_query_arg(
            'ver',
            FLUENTCART_ELEMENTOR_BLOCKS_VERSION,
            FLUENTCART_ELEMENTOR_BLOCKS_URL . 'assets/js/receipt-shortcode-picker.js'
        );

        return $plugins;
    }

    /**
     * Add the Short Codes button to the base panel editor's toolbar.
     *
     * @param array  $buttons
     * @param string $editorId
     * @return array
     */
    public function registerShortCodeTinyMceButton($buttons, $editorId = '')
    {
        if ($editorId !== 'elementorwpeditor') {
            return $buttons;
        }

        // Right after the Paragraph (format) dropdown — appended last, the
        // narrow panel toolbar wraps the button onto its own row.
        $buttons = (array) $buttons;
        $position = \array_search('formatselect', $buttons, true);

        if ($position === false) {
            \array_unshift($buttons, 'fce_shortcodes');
        } else {
            \array_splice($buttons, $position + 1, 0, ['fce_shortcodes']);
        }

        return $buttons;
    }

    /**
     * Short-code groups for the dropdown, from core's canonical registry (the
     * same list the email composer offers, respecting the
     * fluent_cart/editor_shortcodes filter).
     *
     * @return array<int, array{title: string, codes: array<int, array{code: string, label: string}>}>
     */
    private function receiptShortCodeGroups()
    {
        if (!\class_exists('\FluentCart\App\Helpers\EditorShortCodeHelper')) {
            return [];
        }

        try {
            $registry = \FluentCart\App\Helpers\EditorShortCodeHelper::getEmailNotificationShortcodes();
        } catch (\Throwable $e) {
            return [];
        }

        $groups = [];

        foreach ((array) $registry as $group) {
            $codes = isset($group['shortcodes']) && \is_array($group['shortcodes']) ? $group['shortcodes'] : [];
            if (!$codes) {
                continue;
            }

            $items = [];
            foreach ($codes as $code => $label) {
                $items[] = ['code' => (string) $code, 'label' => (string) $label];
            }

            $groups[] = [
                'title' => isset($group['title']) ? (string) $group['title'] : '',
                'codes' => $items,
            ];
        }

        return $groups;
    }

    /**
     * Frontend scripts loaded on every page where Elementor is active.
     *
     * Bridges Elementor's popup/show event to FluentCart core's re-init API.
     * Required because Elementor re-renders popup HTML via innerHTML after
     * popup/show fires, wiping any JS listeners SingleProduct.js bound at
     * that moment.
     */
    public function enqueueFrontendScripts()
    {
        Enqueue::script(
            'fluentcart-elementor-popup-integration',
            'elementor/popup-integration.js',
            ['jquery'],
            FLUENTCART_VERSION,
            true
        );
    }

    // The widget fills its container's width: core's tabs size themselves from it, so in a row container or one with
    // Align Items it would shrink to nothing (Elementor's own nested widgets do the same). An open tab's content is
    // an Elementor container, so it keeps its own display (flex or grid), not core's block.
    const TABS_CONTAINER_CSS = '.elementor-widget-fluent_cart_tabs { width: 100%; }'
        . ' .fct-tabs > .fct-tab.is-active > .fct-tab__content.e-con { display: var(--display, block); }';

    // The Tabs widget uses core's Tabs block look and script, and Elementor's nested widgets.
    public static function canShowTabs(): bool
    {
        return class_exists('\FluentCart\App\Hooks\Handlers\BlockEditors\Tabs\TabsBlockEditor')
            && class_exists('\Elementor\Modules\NestedElements\Base\Widget_Nested_Base');
    }

    // Hand-Picked Products draws the picks through core's Hand-Picked Products block.
    public static function canShowHandPicked(): bool
    {
        return method_exists('\FluentCart\App\Hooks\Handlers\BlockEditors\HandPickedProducts\InnerBlocks\InnerBlocks', 'gridStyle');
    }

    // Product Gallery takes Gallery Content and Controls: needs core's parent product (#3982) and Elementor's nested
    // widgets, which need its Flexbox Container. Otherwise the gallery stays the flat widget it was.
    public static function canNestGallery(): bool
    {
        return method_exists('\FluentCart\App\Services\Renderer\RenderHelper', 'renderWithProduct')
            && method_exists('\FluentCart\App\Services\Renderer\ProductRenderer', 'renderGalleryThumb')
            && class_exists('\Elementor\Modules\NestedElements\Base\Widget_Nested_Base')
            && \Elementor\Plugin::$instance->experiments->is_feature_active('nested-elements');
    }

    // Buy Section takes widgets, as core's block: the same needs as the gallery's, and core's section wrapper.
    public static function canNestBuySection(): bool
    {
        return static::canNestGallery()
            && method_exists('\FluentCart\App\Services\Renderer\ProductRenderer', 'renderBuySectionWrapperStart');
    }

    // In the editor a gallery or Buy Section part renders alone, with a notice and a preview: the notice shows
    // outside its parent, the preview inside. The parent's slot for its container takes no room in its layout.
    const GALLERY_EDITOR_CSS = '.elementor-widget-fluentcart_product_gallery .fct-gallery-child-notice { display: none; }'
        . ' .fct-gallery-child-notice ~ :not(.elementor-widget-fluentcart_product_gallery *) { display: none; }'
        . ' .elementor-widget-fluentcart_product_buy_section .fct-buy-section-child-notice { display: none; }'
        . ' .fct-buy-section-child-notice ~ :not(.elementor-widget-fluentcart_product_buy_section *) { display: none; }'
        . ' [data-fct-product-gallery] > .fct-gallery-elementor-children { display: contents; }'
        . ' [data-fluent-cart-product-pricing-section] > .fct-buy-section-elementor-children { display: contents; }';

    public function enqueuePreviewStyles()
    {
        if (static::canNestGallery()) {
            wp_register_style('fluent-cart-elementor-gallery-editor', false, [], FLUENTCART_ELEMENTOR_BLOCKS_VERSION);
            wp_enqueue_style('fluent-cart-elementor-gallery-editor');
            wp_add_inline_style('fluent-cart-elementor-gallery-editor', static::GALLERY_EDITOR_CSS);
        }

        // Tabs in the canvas look like the page: core's look; the editor script picks the open tab. Each tab's
        // title and container sit together in the markup, so above 600 px (the widget's width, as core) a grid lines
        // the titles up as one row that scrolls sideways, the open container below, as wide as the widget.
        if (static::canShowTabs()) {
            \FluentCart\App\Vite::enqueueStyle('fluent-cart-tabs', 'public/tabs/style/tabs.scss');
            wp_register_style('fluent-cart-elementor-tabs-editor', false, [], FLUENTCART_ELEMENTOR_BLOCKS_VERSION);
            wp_enqueue_style('fluent-cart-elementor-tabs-editor');
            wp_add_inline_style('fluent-cart-elementor-tabs-editor', static::TABS_CONTAINER_CSS . '
                .fct-tabs--editor > .fct-tab > .fct-tab__header { cursor: pointer; }
                .elementor-widget-fluent_cart_tabs { container-type: inline-size; }
                @container (min-width: 601px) {
                    .fct-tabs.fct-tabs--editor { display: grid; grid-template-columns: repeat(var(--fct-tabs-count, 1), max-content) 1fr; column-gap: 16px; overflow-x: auto; scrollbar-width: thin; min-height: min-content; }
                    .fct-tabs.fct-tabs--editor > .fct-tab { display: contents; }
                    .fct-tabs.fct-tabs--editor > .fct-tab > .fct-tab__header { grid-row: 1; display: flex; align-items: center; gap: 8px; padding: 10px 4px; white-space: nowrap; border-bottom: 2px solid transparent; }
                    .fct-tabs.fct-tabs--editor > .fct-tab > .fct-tab__header::after { content: none; }
                    .fct-tabs.fct-tabs--editor > .fct-tab > .fct-tab__content { grid-row: 2; grid-column: 1 / -1; position: sticky; inset-inline-start: 0; box-sizing: border-box; width: 100cqw; box-shadow: inset 0 1px 0 color-mix(in srgb, currentColor 20%, transparent); }
                }
            ');
        }

        // Hand-Picked Products: core's grid styles; it re-renders over AJAX, so its own enqueue comes too late.
        if (static::canShowHandPicked()) {
            HandPickedProductsWidget::enqueueAssets();
        }

        do_action('fluent_cart/advanced_variation/enqueue_assets');

        // Widgets re-render over AJAX in the preview, so their own enqueue comes too late.
        ProductAttributeSwatches::enqueueAssets();
        if (ProductCardLayouts::available()) {
            \FluentCart\App\Services\Renderer\ProductCardLayoutPresets::enqueueAssets();
        }

        // Product Carousel loading-skeleton styles for the editor preview (shown
        // when no products are selected yet). Editor-preview only — never enqueued
        // on the front end.
        wp_enqueue_style(
            'fluent-cart-elementor-carousel-skeleton',
            FLUENTCART_ELEMENTOR_BLOCKS_URL . 'assets/css/carousel-skeleton.css',
            [],
            FLUENTCART_ELEMENTOR_BLOCKS_VERSION
        );

        // Core's storefront review styles, which draw the section itself: the
        // summary in its 320px column beside the list, the grid and slider
        // arrangements, the card. A widget asks for these through
        // get_style_depends(), and the editor preview is a separate document
        // that never asks -- so without this the canvas stacked the summary
        // above a single column of full-width rows while the published page
        // laid them out side by side.
        //
        // Before the preset stylesheet, so the file that adds to core's card
        // still comes after it.
        AssetLoader::loadSingleProductAssets();

        // The review layout presets' own stylesheet.
        //
        // The front end gets it from ProductReviewsWidget::get_style_depends().
        // The editor preview is a separate document and Elementor never asks a
        // widget what it depends on while building it, so without this the
        // canvas draws every preset unstyled while the published page draws it
        // correctly.
        ReviewSupport::enqueuePresetStyles();

        // WordPress's own block stylesheet, for the review layout presets.
        //
        // A preset builds the section from core blocks, and WordPress loads the
        // file that lays them out only when it finds blocks in post_content. It
        // finds none on an Elementor page either way, but the front end is
        // covered by the widget declaring it through get_style_depends(); the
        // editor preview is a separate document that never asks a widget what
        // it depends on, so without this the canvas stacks the summary and the
        // list while the published page shows them side by side.
        wp_enqueue_style('wp-block-library');
    }

    public function maybeEnqueueAdvancedVariation($widget)
    {
        static $enqueued = false;
        if ($enqueued) {
            return;
        }

        $targetWidgets = [
            'fluent_cart_shop_app',
            'fluent_cart_product_card',
            'fluent_cart_product_carousel',
            'fluentcart_product_info',
        ];

        if (!in_array($widget->get_name(), $targetWidgets, true)) {
            return;
        }

        $enqueued = true;
        do_action('fluent_cart/advanced_variation/enqueue_assets');
    }

    /**
     * Enqueue the single-product sync bridge only when a FluentCart product
     * widget is actually rendering on the page.
     */
    public function maybeEnqueueSingleProductSync($widget)
    {
        static $enqueued = false;
        if ($enqueued) {
            return;
        }

        $syncWidgets = [
            'fluentcart_product_info',
            'fluentcart_product_buy_section',
            'fluentcart_product_gallery',
            'fluentcart_product_sku',
            'fluentcart_product_stock',
            'fluentcart_product_package_description',
            'fluentcart_product_price',
        ];

        $isRelevant = in_array($widget->get_name(), $syncWidgets, true);

        // Standardized on the fluent_cart_elementor/ prefix — the same one the
        // template library filters use. The hook shipped under the old
        // fluent_cart/elementor/ name in 1.0.2, so keep that firing (deprecated)
        // until a major version bump so existing consumers are not silently
        // dropped.
        $shouldEnqueue = \apply_filters('fluent_cart_elementor/enqueue_single_product_sync', $isRelevant, $widget);
        $shouldEnqueue = \apply_filters_deprecated(
            'fluent_cart/elementor/enqueue_single_product_sync',
            [$shouldEnqueue, $widget],
            '1.0.3',
            'fluent_cart_elementor/enqueue_single_product_sync'
        );

        if (!$shouldEnqueue) {
            return;
        }

        $enqueued = true;
        Enqueue::script(
            'fluentcart-elementor-single-product-sync',
            'elementor/single-product-sync.js',
            [],
            FLUENTCART_VERSION,
            true
        );
    }

    /**
     * Register document types for Theme Builder.
     */
    public function registerDocuments($documents_manager)
    {
        $documents_manager->register_document_type('fluentcart-product-post', FluentCartProductPost::class);
        $documents_manager->register_document_type('fluentcart-product', FluentCartProduct::class);
    }

    /**
     * Register conditions for Theme Builder.
     */
    public function registerConditions($conditions_manager)
    {
        $condition = new FluentCartCondition();

        $conditions_manager->get_condition('general')->register_sub_condition($condition);

        // FluentCart taxonomy archives under the Archive group — Pro's own
        // "Products Archive" condition is WooCommerce-only and never matches
        // FluentCart's product-categories / product-brands URLs.
        $archiveGroup = $conditions_manager->get_condition('archive');
        if ($archiveGroup) {
            $archiveGroup->register_sub_condition(new FluentCartArchiveCondition());
        }
    }

    /**
     * Tell Elementor Pro to override the template for single fluent-products pages.
     */
    public function themeTemplateInclude($need_override, $location)
    {
        if (is_singular('fluent-products') && $location === 'single') {
            return true;
        }

        return $need_override;
    }

    /**
     * Remove fluent-products from the generic Singular conditions to avoid duplication,
     * since we have our own dedicated FluentCart condition.
     */
    public function removeFluentProductsFromGenericConditions($post_types)
    {
        unset($post_types['fluent-products']);

        return $post_types;
    }

    /**
     * Disable FluentCart core's auto single product page rendering
     * when an Elementor Pro Theme Builder template is active.
     */
    public function maybeDisableAutoSingleProduct($disable)
    {
        if (!is_singular('fluent-products')) {
            return $disable;
        }

        $module = \ElementorPro\Modules\ThemeBuilder\Module::instance();
        $documents = $module->get_conditions_manager()->get_documents_for_location('single');

        return !empty($documents) ? true : $disable;
    }

    public function maybeSkipReviewAppendForSingleTemplate($append, $postId)
    {
        if (!$append || !is_singular('fluent-products') || !class_exists('\ElementorPro\Modules\ThemeBuilder\Module')) {
            return $append;
        }

        $documents = \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->get_documents_for_location('single');

        return empty($documents);
    }
}
