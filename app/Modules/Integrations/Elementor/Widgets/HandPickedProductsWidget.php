<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use FluentCart\App\Hooks\Handlers\BlockEditors\HandPickedProducts\InnerBlocks\InnerBlocks;
use FluentCart\App\Modules\Data\ProductDataSetup;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductCardLayoutPresets;
use FluentCart\App\Services\Renderer\ProductCardRender;
use FluentCart\App\Services\Filter\ShopAttributeFilter;
use FluentCart\App\Services\Renderer\RenderHelper;
use FluentCart\App\Services\URL;
use FluentCart\App\Vite;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Controls\AttributeTermsControl;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Controls\ProductSelectControl;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The core Hand-Picked Products block for Elementor: the picked products as core's Classic cards in core's grid.
 * Core decides which picks show (published, picked order, the block's filters, the limit).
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

        $this->registerSettingsControls();
        $this->registerFilterControls();
    }

    // The block's Settings: Products per page, then each device's Up to (px) and Columns, widest first. Core's own
    // devices and widths, not Elementor's breakpoints, so the grid matches the block.
    private function registerSettingsControls()
    {
        $this->start_controls_section('settings_section', [
            'label' => esc_html__('Settings', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ]);

        // Empty is the block's default, shown in the field.
        $this->add_control('limit', $this->numberControl(esc_html__('Products per page', 'fluent-cart-elementor-blocks'), 1, InnerBlocks::MAX_PRODUCTS, self::DEFAULT_LIMIT));

        $this->add_control('width_mode', [
            'label'   => esc_html__('Width', 'fluent-cart-elementor-blocks'),
            'type'    => Controls_Manager::SELECT,
            'options' => [
                'fill'  => esc_html__('Fill', 'fluent-cart-elementor-blocks'),
                'fixed' => esc_html__('Fixed', 'fluent-cart-elementor-blocks'),
            ],
            'default' => 'fill',
        ]);

        // The block's help for each choice.
        foreach (['fill' => __('The widget fills the available width.', 'fluent-cart-elementor-blocks'), 'fixed' => __('The widget keeps this width and stays centred.', 'fluent-cart-elementor-blocks')] as $mode => $help) {
            $this->add_control('width_' . $mode . '_help', [
                'type'            => Controls_Manager::RAW_HTML,
                'raw'             => esc_html($help),
                'content_classes' => 'elementor-control-field-description',
                'condition'       => ['width_mode' => $mode],
            ]);
        }

        // Empty until typed, as the block's; Fixed with no width stays full width.
        $this->add_control('fixed_width', [
            'label'     => esc_html__('Width (px)', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::NUMBER,
            'min'       => InnerBlocks::FIXED_WIDTH['min'],
            'max'       => InnerBlocks::FIXED_WIDTH['max'],
            'step'      => 1,
            'condition' => ['width_mode' => 'fixed'],
        ]);

        $this->add_control('responsive_heading', [
            'label'     => esc_html__('Responsive', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::HEADING,
            'separator' => 'before',
        ]);

        $names = [
            'large'   => esc_html__('Large desktop', 'fluent-cart-elementor-blocks'),
            'desktop' => esc_html__('Desktop', 'fluent-cart-elementor-blocks'),
            'tablet'  => esc_html__('Tablet', 'fluent-cart-elementor-blocks'),
            'mobile'  => esc_html__('Mobile', 'fluent-cart-elementor-blocks'),
        ];
        foreach (InnerBlocks::DEVICE_COLUMNS as $device => $setting) {
            $this->add_control($device . '_heading', [
                'label' => $names[$device] ?? $device,
                'type'  => Controls_Manager::HEADING,
            ]);

            if (isset(InnerBlocks::STANDARD_WIDTHS[$device])) {
                $this->add_control($device . '_width', $this->numberControl(esc_html__('Up to (px)', 'fluent-cart-elementor-blocks'), InnerBlocks::MIN_WIDTH, InnerBlocks::MAX_WIDTH, InnerBlocks::STANDARD_WIDTHS[$device]));
            } else {
                // Large desktop is every screen wider than Desktop; the editor script follows the Desktop width.
                /* translators: %s: the Desktop width in px */
                $wider = __('Wider than %spx', 'fluent-cart-elementor-blocks');
                $this->add_control($device . '_wider', [
                    'type'            => Controls_Manager::RAW_HTML,
                    'raw'             => sprintf(
                        '<span class="fct-hp-wider" data-template="%s" data-standard="%s" data-min="%d" data-max="%d">%s</span>',
                        esc_attr($wider),
                        esc_attr(wp_json_encode(InnerBlocks::STANDARD_WIDTHS)),
                        InnerBlocks::MIN_WIDTH,
                        InnerBlocks::MAX_WIDTH,
                        esc_html(sprintf($wider, InnerBlocks::STANDARD_WIDTHS['desktop']))
                    ),
                    'content_classes' => 'elementor-control-field-description',
                ]);
            }

            $this->add_control($setting['attribute'], $this->numberControl(esc_html__('Columns', 'fluent-cart-elementor-blocks'), 1, InnerBlocks::MAX_COLUMNS, $setting['default']));
        }

        // As the block: out of order, the page uses the standard widths. The editor script shows it then.
        $this->add_control('width_order_note', [
            'type'            => Controls_Manager::RAW_HTML,
            'raw'             => '<span class="fct-hp-width-order">' . esc_html__('Each width must be smaller than the one above it.', 'fluent-cart-elementor-blocks') . '</span>',
            'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
        ]);

        $this->end_controls_section();
    }

    // The block's Filters.
    private function registerFilterControls()
    {
        $this->start_controls_section('filters_section', [
            'label' => esc_html__('Filters', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('on_sale', [
            'label' => esc_html__('Show only products on sale', 'fluent-cart-elementor-blocks'),
            'type'  => Controls_Manager::SWITCHER,
        ]);

        $names = [
            'in-stock'     => esc_html__('In stock', 'fluent-cart-elementor-blocks'),
            'out-of-stock' => esc_html__('Out of stock', 'fluent-cart-elementor-blocks'),
        ];
        $options = [];
        foreach (InnerBlocks::STOCK_STATUSES as $status) {
            $options[$status] = $names[$status] ?? $status;
        }
        $this->add_control('stock_status', [
            'label'       => esc_html__('Stock status', 'fluent-cart-elementor-blocks'),
            'type'        => Controls_Manager::SELECT2,
            'multiple'    => true,
            'label_block' => true,
            'options'     => $options,
            'default'     => [],
            'description' => esc_html__('Leave empty to show every stock status.', 'fluent-cart-elementor-blocks'),
        ]);

        $this->add_control('price_heading', [
            'label'     => esc_html__('Price range', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::HEADING,
            'separator' => 'before',
        ]);

        // In the store currency, to the cent; empty is no limit, shown as Auto, as the block's.
        foreach (['price_min' => esc_html__('Min price', 'fluent-cart-elementor-blocks'), 'price_max' => esc_html__('Max price', 'fluent-cart-elementor-blocks')] as $key => $label) {
            $this->add_control($key, [
                'label'       => $label,
                'type'        => Controls_Manager::NUMBER,
                'min'         => 0,
                'max'         => 9999999999.99,
                'step'        => 0.01,
                'placeholder' => esc_html__('Auto', 'fluent-cart-elementor-blocks'),
            ]);
        }

        // As the block: no pick can show then. The editor script shows it only while Max is below Min.
        $this->add_control('price_order_note', [
            'type'            => Controls_Manager::RAW_HTML,
            'raw'             => '<span class="fct-hp-price-order">' . esc_html__('Max must not be lower than Min, or no pick can show.', 'fluent-cart-elementor-blocks') . '</span>',
            'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
        ]);

        // The block's grouped picker, in a control of its own; saved as the block's selection, as JSON.
        $this->add_control('attribute_terms', [
            'label'      => esc_html__('Product attributes', 'fluent-cart-elementor-blocks'),
            'type'       => AttributeTermsControl::TYPE,
            'separator'  => 'before',
            'limits'     => ['groups' => ShopAttributeFilter::maxGroups(), 'terms' => ShopAttributeFilter::maxTerms()],
            'manage_url' => URL::getDashboardUrl('products/attributes'),
            'strings'    => self::attributeStrings(),
        ]);

        $this->end_controls_section();
    }

    /** The attribute picker's text, keyed by the English it shows. */
    private static function attributeStrings(): array
    {
        return [
            'Product attributes' => __('Product attributes', 'fluent-cart-elementor-blocks'),
            'Search attributes' => __('Search attributes', 'fluent-cart-elementor-blocks'),
            'Manage attributes' => __('Manage attributes', 'fluent-cart-elementor-blocks'),
            'Load more attributes' => __('Load more attributes', 'fluent-cart-elementor-blocks'),
            'Loading…' => __('Loading…', 'fluent-cart-elementor-blocks'),
            'No attributes match your search.' => __('No attributes match your search.', 'fluent-cart-elementor-blocks'),
            'No attributes yet.' => __('No attributes yet.', 'fluent-cart-elementor-blocks'),
            'Unknown term' => __('Unknown term', 'fluent-cart-elementor-blocks'),
            'The attributes could not be loaded. Reload the editor to try again.' => __('The attributes could not be loaded. Reload the editor to try again.', 'fluent-cart-elementor-blocks'),
            /* translators: %s: term name */
            'Remove %s' => __('Remove %s', 'fluent-cart-elementor-blocks'),
            /* translators: %d: how many terms an attribute has */
            '%d term' => __('%d term', 'fluent-cart-elementor-blocks'),
            /* translators: %d: how many terms an attribute has */
            '%d terms' => __('%d terms', 'fluent-cart-elementor-blocks'),
            /* translators: %d: how many products have the term */
            '%d product' => __('%d product', 'fluent-cart-elementor-blocks'),
            /* translators: %d: how many products have the term */
            '%d products' => __('%d products', 'fluent-cart-elementor-blocks'),
            /* translators: %s: attribute name */
            'Show %s terms' => __('Show %s terms', 'fluent-cart-elementor-blocks'),
            /* translators: %s: attribute name */
            'Hide %s terms' => __('Hide %s terms', 'fluent-cart-elementor-blocks'),
            /* translators: %d: most terms the shop keeps per attribute */
            'Over %d terms: choose them one by one.' => __('Over %d terms: choose them one by one.', 'fluent-cart-elementor-blocks'),
            /* translators: %d: most attributes the shop keeps */
            'Up to %d attributes. Remove one to add another.' => __('Up to %d attributes. Remove one to add another.', 'fluent-cart-elementor-blocks'),
            /* translators: %d: most terms the shop keeps per attribute */
            'Up to %d terms per attribute.' => __('Up to %d terms per attribute.', 'fluent-cart-elementor-blocks'),
        ];
    }

    private function numberControl(string $label, int $min, int $max, int $default): array
    {
        return [
            'label'       => $label,
            'type'        => Controls_Manager::NUMBER,
            'min'         => $min,
            'max'         => $max,
            'step'        => 1,
            'placeholder' => (string) $default,
        ];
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

        // Core keeps the count within 1 and its maximum, as the block's.
        $limit = $settings['limit'] ?? '';
        $limit = is_numeric($limit) ? (int) $limit : self::DEFAULT_LIMIT;
        $products = InnerBlocks::products($productIds, $limit, InnerBlocks::filters(self::filters($settings)));
        if (!$products) {
            return ['status' => 'placeholder', 'message' => InnerBlocks::products($productIds, $limit)
                ? __('None of the picked products match the filters.', 'fluent-cart-elementor-blocks')
                : __('None of the picked products are published.', 'fluent-cart-elementor-blocks')];
        }

        self::enqueueAssets();
        // The cards' swatches and ratings batch their queries over these products.
        ProductDataSetup::setProductsCache($products);

        $gridId = RenderHelper::uniqueId('fct-hand-picked-grid');

        ob_start();
        // Width > Fixed, as core writes it on the block's wrapper.
        $widthStyle = InnerBlocks::blockWidthStyle([
            'width_mode'  => $settings['width_mode'] ?? '',
            'fixed_width' => $settings['fixed_width'] ?? '',
        ]);
        echo '<div class="fct-hand-picked-products"' . ($widthStyle ? ' style="' . esc_attr($widthStyle) . '"' : '') . '>';
        // The block's columns per device; only whole numbers and this id go in.
        echo '<style>' . InnerBlocks::gridStyle(self::gridContext($settings), $gridId) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core builds it from integers and the id
        echo '<div id="' . esc_attr($gridId) . '" class="fct-hand-picked-products-grid">';
        foreach ($products as $product) {
            // Core's Classic card, the card the block draws.
            (new ProductCardRender($product, ['card_layout' => 'classic']))->render();
        }
        echo '</div></div>';

        return ['status' => 'ready', 'html' => (string) ob_get_clean()];
    }

    /** The Settings as the block's context, for core's grid style; an emptied field is left to its default. */
    private static function gridContext(array $settings): array
    {
        $context = [];
        foreach (InnerBlocks::gridAttributes() as $attribute) {
            $value = $settings[$attribute] ?? '';
            if ($value !== '' && $value !== null) {
                $context['fluent-cart/' . $attribute] = $value;
            }
        }

        return $context;
    }

    /** The Filters, as core's filters() reads them. */
    private static function filters(array $settings): array
    {
        $statuses = $settings['stock_status'] ?? [];

        return [
            // Elementor's switch saves 'yes' or ''; only 'yes' is on.
            'on_sale'      => ($settings['on_sale'] ?? '') === 'yes',
            'stock_status' => is_array($statuses) ? array_values($statuses) : [],
            // In the store currency; core turns them into cents, and empty or 0 is no limit.
            'price_min'    => $settings['price_min'] ?? '',
            'price_max'    => $settings['price_max'] ?? '',
            // Saved as JSON of the block's selection; core keeps the shop's format and limits.
            'attribute_terms' => (array) json_decode((string) ($settings['attribute_terms'] ?? ''), true),
        ];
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
