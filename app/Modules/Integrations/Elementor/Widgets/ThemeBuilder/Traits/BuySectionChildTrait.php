<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits;

use Elementor\Controls_Manager;
use FluentCart\App\Services\Renderer\RenderHelper;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;

if (!defined('ABSPATH')) {
    exit;
}

// Parts of a Buy Section, which gives them its product, with core's per-part colours and sizes.
trait BuySectionChildTrait
{
    /**
     * The section's product. Outside a section: null on the storefront. The editor renders a widget alone, so there
     * it prints the notice and previews the section's product (else the page's), and the editor CSS shows the one
     * that fits where it sits.
     *
     * @return \FluentCart\App\Models\Product|null
     */
    protected function buySectionProduct(string $notice)
    {
        $product = RenderHelper::parentProduct('buy_section');
        if (!$product && \Elementor\Plugin::$instance->editor->is_edit_mode()) {
            $this->renderPlaceholder($notice, 'fct-buy-section-child-notice');
            $product = $this->editorParentProduct('buy_section') ?: fluent_cart_get_current_product() ?: $this->getPreviewProduct();
        }

        if ($product) {
            $product->loadMissing(['detail', 'variants']);
        }

        return $product;
    }

    // Elementor sets the background in its own CSS; core needs .fct-has-background (not WordPress's, which themes may style) to keep the store colours off it.
    protected function backgroundClass(array $settings)
    {
        $type = isset($settings['button_background_background']) ? $settings['button_background_background'] : '';
        $hasColor = !empty($settings['button_background_color']) || !empty($settings['__globals__']['button_background_color']) || !empty($settings['button_background_image']['url']);

        return ($type === 'gradient' || ($type === 'classic' && $hasColor)) ? 'fct-has-background' : '';
    }

    /**
     * For widgets that also work alone (Add to Cart, Buy Now): the section's product inside a Buy Section, else
     * null. In the editor, rendered alone, the editor script says whether it sits in one.
     *
     * @return \FluentCart\App\Models\Product|null
     */
    protected function enclosingBuySectionProduct()
    {
        // A core without parent products has no nested Buy Section either.
        if (!ElementorIntegration::canNestBuySection()) {
            return null;
        }

        $product = RenderHelper::parentProduct('buy_section');
        if (!$product) {
            $parents = $this->get_data('fctParents');
            if (!\Elementor\Plugin::$instance->editor->is_edit_mode() || !is_array($parents) || !array_key_exists('buy_section', $parents)) {
                return null;
            }
            $product = $this->editorParentProduct('buy_section') ?: fluent_cart_get_current_product() ?: $this->getPreviewProduct();
        }

        if ($product) {
            $product->loadMissing(['detail', 'variants']);
        }

        return $product;
    }

    // As core's standalone SKU, Stock and Package blocks: a variant of the picked product to start on.
    protected function registerPinnedVariantControls()
    {
        $this->add_control('variant_id', [
            'label'       => esc_html__('Variation', 'fluent-cart-elementor-blocks'),
            'type'        => 'fluent_product_variation_select',
            'label_block' => true,
            'default'     => '',
            'product_control' => 'product_id',
            'placeholder' => esc_html__('Search for a variation...', 'fluent-cart-elementor-blocks'),
            'description' => esc_html__('A variation of the selected product, shown on load. A shopper\'s pick still changes it.', 'fluent-cart-elementor-blocks'),
            'condition'   => ['source' => 'custom'],
        ]);

        if (ElementorIntegration::canNestBuySection()) {
            $this->add_control('section_note', [
                'type'            => Controls_Manager::RAW_HTML,
                'raw'             => esc_html__('In a Buy Section it shows the section\'s product and follows its variation picker.', 'fluent-cart-elementor-blocks'),
                'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
            ]);
        }
    }

    /**
     * The pinned variant, when it belongs to the product.
     *
     * @return \FluentCart\App\Models\ProductVariation|null
     */
    protected function pinnedVariant($product, array $settings)
    {
        $variantId = ($settings['source'] ?? '') === 'custom' ? absint($settings['variant_id'] ?? 0) : 0;
        $variant = $variantId ? $product->variants->firstWhere('id', $variantId) : null;

        // The storefront shows the starting variation; the editor says why the saved one is not used.
        if ($variantId && !$variant) {
            $this->renderPlaceholder(__('The selected variation is not a variation of this product. Pick one again.', 'fluent-cart-elementor-blocks'));
        }

        return $variant;
    }

    /**
     * Core's part colours and sizes ({part}_color, {part}_font_size). No CSS selectors: core's stylesheet matches
     * the variables in the root's style attribute, so render() prints them there.
     *
     * @param array $colors [key => label]
     * @param array $sizes  [key => label]
     */
    protected function registerPartStyleControls(array $colors, array $sizes)
    {
        $this->start_controls_section('parts_style_section', [
            'label' => esc_html__('Parts', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        foreach ($colors as $key => $label) {
            $this->add_control($key, [
                'label'   => $label,
                'type'    => Controls_Manager::COLOR,
                'default' => '',
            ]);
        }

        foreach ($sizes as $key => $label) {
            $this->add_control($key, [
                'label'      => $label,
                'type'       => Controls_Manager::SLIDER,
                'size_units' => ['px', 'em', 'rem'],
                'range'      => ['px' => ['min' => 8, 'max' => 64]],
            ]);
        }

        $this->end_controls_section();
    }

    // As core's RenderHelper::partStyleVars(), also taking Elementor's rgba() and global colours.
    protected function partStyleVars(string $prefix, array $parts): string
    {
        $settings = $this->get_settings_for_display();
        $vars = '';
        foreach ($parts as $part) {
            $name = '--' . $prefix . '-' . str_replace('_', '-', $part);

            $color = trim((string) ($settings[$part . '_color'] ?? ''));
            if (preg_match('/^(#[0-9a-f]{3,8}|(rgb|hsl)a?\([0-9\s.,%deg\/]+\)|var\(--e-global-color-[a-z0-9-]+\))$/i', $color)) {
                $vars .= $name . '-color:' . $color . ';';
            }

            $size = $settings[$part . '_font_size'] ?? null;
            if (is_array($size) && is_numeric($size['size'] ?? '') && in_array($size['unit'] ?? '', ['px', 'em', 'rem'], true)) {
                $vars .= $name . '-size:' . (float) $size['size'] . $size['unit'] . ';';
            }
        }

        return $vars;
    }
}
