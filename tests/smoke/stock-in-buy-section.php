<?php
/**
 * Product Stock widget, as core's Stock block. Inside a Buy Section: the section's product. Standalone: as before, or
 * pinned to a variant of its product, whose stock shows on load. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke stock-in-buy-section
 */

require __DIR__ . '/../lib/assert.php';

use FluentCart\App\Services\Renderer\ProductRenderer;

FceTest::requireLive('tests/smoke/stock-in-buy-section.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/stock-in-buy-section');

if (!\FluentCart\Api\ModuleSettings::isActive('stock_management')) {
    echo "  (skipped: the stock module is off)\n";
    $test->finish();
    exit(0);
}

// A stock-managed product with a sold-out variant it does not start on, and another stock-managed one (the section's).
$product = null;
$soldOut = null;
$section = null;
foreach (\FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(200)->get() as $candidate) {
    $candidate->loadMissing(['detail', 'variants']);
    if (!$candidate->detail || !$candidate->detail->manage_stock || $candidate->variants->count() < 2) {
        continue;
    }
    $start = ProductRenderer::startingVariant($candidate);
    $other = $candidate->variants->first(function ($variant) use ($start, $candidate) {
        return $variant->id != $start->id && !$candidate->stockAllowsSale($variant);
    });
    if (!$product && $other && $candidate->stockAllowsSale($start)) {
        $product = $candidate;
        $soldOut = $other;
    } elseif (!$section && (new ProductRenderer($candidate))->canRenderBuySection()) {
        $section = $candidate;
    }
}
$test->check($product && $section, 'found a product with a sold-out variant it does not start on, and a section product');
if (!$product || !$section) {
    $test->finish();
}

function fceStockElement(array $settings, array $extra = []): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcstk', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_stock', 'settings' => $settings, 'elements' => []] + $extra);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

function fceStockInSection($product, array $settings): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fcstks', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_buy_section',
        'settings' => ['source' => 'custom', 'product_id' => $product->ID],
        'elements' => [['id' => 'fcstkc', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => [
            ['id' => 'fcstkw', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_stock', 'settings' => $settings, 'elements' => []],
        ]]],
    ]);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

function fceCoreStock($product, array $config = []): string
{
    ob_start();
    (new ProductRenderer($product, $config))->renderStockAvailability();

    return (string) ob_get_clean();
}

// Standalone without a variant: the markup saved widgets always had, the starting variant's stock.
$base = ['source' => 'custom', 'product_id' => $product->ID];
$html = fceStockElement($base);
$test->check(strpos($html, '<div class="fluentcart-product-stock" data-product-id="' . $product->ID . '">' . fceCoreStock($product) . '</div>') !== false, 'standalone, no variant: the same markup as before');
$test->check(strpos($html, 'fct_status_badge_in-stock') !== false, 'it starts on a variant in stock');

// Pinned to the sold-out variant: its stock, marked so page load leaves it.
$html = fceStockElement($base + ['variant_id' => (string) $soldOut->id]);
$test->check(strpos($html, '<div class="fluentcart-product-stock" data-product-id="' . $product->ID . '" data-fct-pinned-variant="' . $soldOut->id . '">' . fceCoreStock($product, ['default_variation_id' => $soldOut->id]) . '</div>') !== false, 'pinned: the pinned variant\'s stock, marked as pinned');
$test->check(strpos($html, 'fct_status_badge_out-of-stock') !== false, 'pinned to a sold-out variant: out of stock');

$html = fceStockElement($base + ['variant_id' => (string) $section->variants->first()->id]);
$test->check(strpos($html, 'data-fct-pinned-variant') === false && strpos($html, 'fct_status_badge_in-stock') !== false, 'a variant of another product is ignored');

// In a Buy Section: the section's product, whatever the widget's own product and variant.
$html = fceStockInSection($section, $base + ['variant_id' => (string) $soldOut->id]);
$test->check(strpos($html, fceCoreStock($section)) !== false, 'in a Buy Section: the section\'s product');
$test->check(strpos($html, 'data-fct-pinned-variant') === false && strpos($html, 'data-product-id="' . $product->ID . '"') === false, 'in a Buy Section the widget\'s own product and variant do not apply');
$test->check((bool) preg_match('#class="fct_buy_section".*data-fluent-cart-product-stock#s', $html), 'it prints inside the section root');

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$control = (array) $types['fluentcart_product_stock']->get_controls('variant_id');
$test->same([$control['type'] ?? '', $control['condition'] ?? []], ['fluent_product_variation_select', ['source' => 'custom']], 'a variation picker for a picked product');

$editor = \Elementor\Plugin::$instance->editor;
$editor->set_edit_mode(true);
$html = fceStockElement($base + ['variant_id' => (string) $soldOut->id], ['fctParents' => ['buy_section' => $section->ID, 'current' => $section->ID]]);
$test->check(strpos($html, fceCoreStock($section)) !== false, 'editor re-render in a section: the section\'s product');
$html = fceStockElement($base + ['variant_id' => (string) $soldOut->id], ['fctParents' => ['product_gallery' => $section->ID, 'current' => $section->ID]]);
$test->check(strpos($html, 'data-fct-pinned-variant="' . $soldOut->id . '"') !== false, 'editor re-render outside a section: its pinned variant');
$editor->set_edit_mode(false);

$test->finish();
