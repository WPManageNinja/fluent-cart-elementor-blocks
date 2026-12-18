<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use FluentCart\App\Hooks\Handlers\BlockEditors\HandPickedProducts\InnerBlocks\InnerBlocks;
use FluentCart\App\Models\AttributeGroup;
use FluentCart\App\Models\AttributeTerm;
use FluentCart\App\Modules\Data\ProductDataSetup;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductCardLayoutPresets;
use FluentCart\App\Services\Renderer\ProductCardRender;
use FluentCart\App\Services\Filter\ShopAttributeFilter;
use FluentCart\App\Services\Renderer\RenderHelper;
use FluentCart\App\Vite;
use FluentCart\Api\Taxonomy;
use FluentCart\Framework\Support\Str;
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

        // Elementor's own multiple select, one option per term, as the Bricks element; saved as "groupId:termId".
        $this->add_control('attribute_terms', [
            'label'       => esc_html__('Product attributes', 'fluent-cart-elementor-blocks'),
            'type'        => Controls_Manager::SELECT2,
            'multiple'    => true,
            'label_block' => true,
            'separator'   => 'before',
            'options'     => self::attributeTermOptions(),
            'default'     => [],
            'description' => sprintf(
                /* translators: 1: most attributes, 2: most terms per attribute */
                esc_html__('A pick shows when one variation has a chosen term of every chosen attribute. Up to %1$d attributes, %2$d terms each.', 'fluent-cart-elementor-blocks'),
                ShopAttributeFilter::maxGroups(),
                ShopAttributeFilter::maxTerms()
            ),
        ]);

        // One field per public product taxonomy, a plugin's too, as the block and the Bricks element.
        foreach (self::taxonomyFields() as $taxonomy => $field) {
            $this->add_control('taxonomy_terms_' . $taxonomy, [
                'label'       => $field['label'],
                'type'        => Controls_Manager::SELECT2,
                'multiple'    => true,
                'label_block' => true,
                'options'     => $field['options'],
                'default'     => [],
            ]);
        }

        // Created: Within or Before, and the period, counted back from now; Any time is no condition.
        $this->add_control('created_operator', [
            'label'     => esc_html__('Created', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::SELECT,
            'separator' => 'before',
            'options'   => [
                'in'     => esc_html__('Within', 'fluent-cart-elementor-blocks'),
                'not-in' => esc_html__('Before', 'fluent-cart-elementor-blocks'),
            ],
            'default'   => 'in',
        ]);

        $periods = [
            '-1 day'    => esc_html__('Last 24 hours', 'fluent-cart-elementor-blocks'),
            '-7 days'   => esc_html__('Last 7 days', 'fluent-cart-elementor-blocks'),
            '-30 days'  => esc_html__('Last 30 days', 'fluent-cart-elementor-blocks'),
            '-3 months' => esc_html__('Last 3 months', 'fluent-cart-elementor-blocks'),
        ];
        $this->add_control('created_period', [
            'label'   => esc_html__('Created period', 'fluent-cart-elementor-blocks'),
            'type'    => Controls_Manager::SELECT,
            // Core's periods, in its order.
            'options' => ['' => esc_html__('Any time', 'fluent-cart-elementor-blocks')] + array_intersect_key($periods, array_flip(InnerBlocks::CREATED_PERIODS)),
            'default' => '',
        ]);

        $this->end_controls_section();
    }

    /**
     * Every term as "groupId:termId" => "Attribute: Term", in the attribute library's order. A repeated attribute name
     * carries its ID. Read once a request: Elementor builds the controls on the page too.
     */
    private static function attributeTermOptions(): array
    {
        static $options = null;
        if ($options !== null) {
            return $options;
        }

        $rows = AttributeTerm::query()->from('fct_atts_terms as attr_term')
            ->join('fct_atts_groups as attr_group', 'attr_group.id', '=', 'attr_term.group_id')
            ->orderBy('attr_group.serial', 'ASC')
            ->orderBy('attr_group.id', 'ASC')
            ->orderBy('attr_term.serial', 'ASC')
            ->orderBy('attr_term.id', 'ASC')
            ->get(['attr_term.id as term_id', 'attr_term.title as term_title', 'attr_group.id as group_id', 'attr_group.title as group_title'])
            ->all();

        $titles = array_count_values(array_map('strval', AttributeGroup::query()->pluck('title')->all()));
        $options = [];
        foreach ($rows as $row) {
            $group = (string) $row->group_title;
            if (($titles[$group] ?? 0) > 1) {
                $group .= ' (#' . (int) $row->group_id . ')';
            }
            $options[(int) $row->group_id . ':' . (int) $row->term_id] = $group . ': ' . $row->term_title;
        }

        return $options;
    }

    /**
     * Each public product taxonomy with every term, named as the block names it. Keys are "term-{id}": number keys
     * would come out sorted by ID in the editor, not in the term tree's order. Read once a request.
     */
    private static function taxonomyFields(): array
    {
        static $fields = null;
        if ($fields === null) {
            $fields = [];
            foreach (Taxonomy::getTaxonomies() as $taxonomy) {
                $options = [];
                foreach (self::uniqueLabels(self::flattenTerms(Taxonomy::getFormattedTerms($taxonomy, false, null, 'value', 'label'))) as $id => $label) {
                    $options['term-' . $id] = $label;
                }
                $fields[$taxonomy] = ['label' => Str::headline($taxonomy), 'options' => $options];
            }
        }

        return $fields;
    }

    /** A term tree as id => "Parent › Child". */
    private static function flattenTerms(array $terms, array $parents = []): array
    {
        $options = [];
        foreach ($terms as $term) {
            $names = array_merge($parents, [html_entity_decode((string) ($term['label'] ?? ''), ENT_QUOTES)]);
            $options[(string) ($term['value'] ?? '')] = implode(' › ', $names);
            $options += self::flattenTerms((array) ($term['children'] ?? []), $names);
        }

        return $options;
    }

    /**
     * As the block's term names: a repeated name gets its ID, and the ID again while the name is still taken,
     * as "A (2)" can be another term's own name.
     */
    private static function uniqueLabels(array $options): array
    {
        $names = array_map('strval', array_values($options));
        $counts = array_count_values($names);
        $taken = [];
        $unique = [];
        foreach ($options as $value => $own) {
            $own = (string) $own;
            $label = $counts[$own] > 1 ? $own . ' (' . $value . ')' : $own;
            while (isset($taken[$label]) || ($label !== $own && in_array($label, $names, true))) {
                $label .= ' (' . $value . ')';
            }
            $taken[$label] = true;
            $unique[$value] = $label;
        }

        return $unique;
    }

    /** Saved "groupId:termId" values as the block's selection, "attr_{groupId}" => term IDs; core keeps the limits. */
    private static function attributeSelection($values): array
    {
        $selection = [];
        foreach ((array) $values as $value) {
            if (is_string($value) && preg_match('/^([1-9]\d*):([1-9]\d*)$/', $value, $match)) {
                $selection['attr_' . $match[1]][] = (int) $match[2];
            }
        }

        return $selection;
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
            'attribute_terms' => self::attributeSelection($settings['attribute_terms'] ?? []),
            'taxonomy_terms'  => self::taxonomySelection($settings),
            // Core keeps a known period only, and Within unless Before ("not-in") is chosen.
            'created'         => ['operator' => $settings['created_operator'] ?? '', 'value' => $settings['created_period'] ?? ''],
        ];
    }

    /** Each taxonomy field's "term-{id}" values as taxonomy => term IDs; core keeps known taxonomies only. */
    private static function taxonomySelection(array $settings): array
    {
        $selection = [];
        foreach (Taxonomy::getTaxonomies() as $taxonomy) {
            foreach ((array) ($settings['taxonomy_terms_' . $taxonomy] ?? []) as $value) {
                if (is_string($value) && preg_match('/^term-([1-9]\d*)$/', $value, $match)) {
                    $selection[$taxonomy][] = $match[1];
                }
            }
        }

        return $selection;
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
