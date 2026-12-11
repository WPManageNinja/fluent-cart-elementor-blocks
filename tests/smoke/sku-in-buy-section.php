<?php
/**
 * Product SKU widget, as core's SKU block. Inside a Buy Section: the section's product, one SKU per variant that its
 * picker switches. Standalone: as before, or pinned to a variant of its product, which shows on load (a single SKU,
 * kept hidden when empty so a pick can fill it). Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke sku-in-buy-section
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCart\App\Services\Renderer\ProductRenderer;

FceTest::requireLive('tests/smoke/sku-in-buy-section.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/sku-in-buy-section');

// A product whose variants have SKUs (pinned), another with SKUs (the section's), and a variant without a SKU.
$pinnedProduct = null;
$section = null;
$noSku = null;
foreach (\FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(150)->get() as $candidate) {
    $candidate->loadMissing(['detail', 'variants']);
    $withSku = $candidate->variants->filter(function ($variant) {
        return $variant->sku !== '' && $variant->sku !== null;
    });
    if (!$noSku && $candidate->variants->count() > $withSku->count()) {
        $noSku = $candidate->variants->first(function ($variant) {
            return $variant->sku === '' || $variant->sku === null;
        });
    }
    if ($withSku->count() > 1 && !$pinnedProduct) {
        $pinnedProduct = $candidate;
    } elseif ($withSku->count() > 1 && !$section && (new ProductRenderer($candidate))->canRenderBuySection()) {
        $section = $candidate;
    }
}
$test->check($pinnedProduct && $section, 'found two products whose variants have SKUs');
if (!$pinnedProduct || !$section) {
    $test->finish();
}

// A variant other than the one the product starts on.
$start = ProductRenderer::startingVariant($pinnedProduct);
$pin = $pinnedProduct->variants->first(function ($variant) use ($start) {
    return $variant->id != $start->id && $variant->sku;
});

function fceSkuElement(array $settings, array $extra = []): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcsku', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_sku', 'settings' => $settings, 'elements' => []] + $extra);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

function fceSkuInSection($product, array $settings): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fcskus', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_buy_section',
        'settings' => ['source' => 'custom', 'product_id' => $product->ID],
        'elements' => [['id' => 'fcskuc', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => [
            ['id' => 'fcskuw', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_sku', 'settings' => $settings, 'elements' => []],
        ]]],
    ]);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

function fceCoreSku($product, $variant = null, $label = '', $showLabel = true): string
{
    ob_start();
    (new ProductRenderer($product))->renderSku('', $showLabel, $label, $variant, (bool) $variant);

    return (string) ob_get_clean();
}

// Standalone without a variant: the markup saved widgets always had.
$base = ['source' => 'custom', 'product_id' => $pinnedProduct->ID];
$html = fceSkuElement($base + ['show_label' => 'yes', 'custom_label' => 'Code:']);
$test->check(strpos($html, '<div class="fluentcart-product-sku" data-product-id="' . $pinnedProduct->ID . '">' . fceCoreSku($pinnedProduct, null, 'Code:') . '</div>') !== false, 'standalone, no variant: the same markup as before');

// Pinned: that variant's SKU, once, marked so page load leaves it.
$html = fceSkuElement($base + ['variant_id' => (string) $pin->id]);
$test->check(strpos($html, '<div class="fluentcart-product-sku" data-product-id="' . $pinnedProduct->ID . '" data-fct-pinned-variant="' . $pin->id . '">' . fceCoreSku($pinnedProduct, $pin) . '</div>') !== false, 'pinned: the pinned variant\'s SKU, marked as pinned');
$test->check(strpos($html, 'fluent-cart-product-variation-content') === false, 'pinned: one SKU, not one per variant');

// A variant of another product is ignored.
$html = fceSkuElement($base + ['variant_id' => (string) $section->variants->first()->id]);
$test->check(strpos($html, 'data-fct-pinned-variant') === false && strpos($html, fceCoreSku($pinnedProduct)) !== false, 'a variant of another product is ignored');

if ($noSku) {
    $owner = \FluentCart\App\Models\Product::with(['detail', 'variants'])->find($noSku->post_id);
    $html = fceSkuElement(['source' => 'custom', 'product_id' => $owner->ID, 'variant_id' => (string) $noSku->id]);
    $test->check((bool) preg_match('#data-fct-pinned-variant="' . $noSku->id . '"><div class="fct-product-sku" style="display:none" data-product-id="' . $owner->ID . '"#', $html), 'pinned to a variant without a SKU: a hidden SKU a pick can fill');
} else {
    echo "  (no variant without a SKU here)\n";
}

// In a Buy Section: the section's product, whatever the widget's own product and variant.
$html = fceSkuInSection($section, $base + ['variant_id' => (string) $pin->id, 'custom_label' => 'Code:']);
$test->check(strpos($html, fceCoreSku($section, null, 'Code:')) !== false, 'in a Buy Section: one SKU per variant of the section\'s product');
$test->check(strpos($html, 'data-fct-pinned-variant') === false && strpos($html, 'data-product-id="' . $pinnedProduct->ID . '"') === false, 'in a Buy Section the widget\'s own product and variant do not apply');
$test->check((bool) preg_match('#class="fct_buy_section".*data-fluent-cart-product-sku#s', $html), 'it prints inside the section root');

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$control = (array) $types['fluentcart_product_sku']->get_controls('variant_id');
$test->same([$control['type'] ?? '', $control['condition'] ?? []], ['fluent_product_variation_select', ['source' => 'custom']], 'a variation picker for a picked product');
$test->same($control['product_control'] ?? '', 'product_id', 'the picker offers only variations of the widget\'s product');

// Editor: rendered alone, the editor script says it sits in a section and which product that shows.
$editor = \Elementor\Plugin::$instance->editor;
$editor->set_edit_mode(true);
$html = fceSkuElement($base + ['variant_id' => (string) $pin->id], ['fctParents' => ['buy_section' => $section->ID, 'current' => $section->ID]]);
$test->check(strpos($html, fceCoreSku($section)) !== false, 'editor re-render in a section: the section\'s product');
$html = fceSkuElement($base + ['variant_id' => (string) $pin->id], ['fctParents' => ['product_gallery' => $section->ID, 'current' => $section->ID]]);
$test->check(strpos($html, 'data-fct-pinned-variant="' . $pin->id . '"') !== false, 'editor re-render outside a section: its pinned variant');
$test->check(strpos($html, 'fluent-cart-placeholder') === false, 'editor: no notice for a variant of the product');
$html = fceSkuElement($base + ['variant_id' => (string) $section->variants->first()->id]);
$test->check(strpos($html, 'fluent-cart-placeholder') !== false && strpos($html, fceCoreSku($pinnedProduct)) !== false, 'editor: a variant of another product shows a notice and the starting variant');
$editor->set_edit_mode(false);

$test->finish();
