<?php
/**
 * Bundle Items widget: core's bundle list inside a Buy Section, one root per variant naming its product, with core's
 * part colours and sizes on each root. Nothing for a product that is not a bundle; nothing outside a section on the
 * storefront, a notice and a preview in the editor. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke bundle-items
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCart\App\Services\Renderer\ProductRenderer;

FceTest::requireLive('tests/smoke/bundle-items.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/bundle-items');

if (!method_exists(ElementorIntegration::class, 'canNestBuySection') || !ElementorIntegration::canNestBuySection()) {
    echo "  (skipped: no nested Buy Section here)\n";
    $test->finish();
    exit(0);
}

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$test->check(isset($types['fluentcart_bundle_items']), 'Bundle Items is registered');
if (!isset($types['fluentcart_bundle_items'])) {
    $test->finish();
}

// A published bundle (the section's) and a product that is not one.
$bundle = null;
$plain = null;
foreach (\FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(400)->get() as $candidate) {
    $candidate->loadMissing(['detail', 'variants']);
    if (!$bundle && $candidate->isBundleProduct() && (new ProductRenderer($candidate))->canRenderBuySection()) {
        $bundle = $candidate;
    } elseif (!$plain && !$candidate->isBundleProduct() && $candidate->variants->count()) {
        $plain = $candidate;
    }
    if ($bundle && $plain) {
        break;
    }
}
if (!$bundle) {
    echo "  (skipped: no published bundle here)\n";
    $test->finish();
    exit(0);
}

function fceBiInSection($product, array $settings): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fcbis', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_buy_section',
        'settings' => ['source' => 'custom', 'product_id' => $product->ID],
        'elements' => [['id' => 'fcbic', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => [
            ['id' => 'fcbiw', 'elType' => 'widget', 'widgetType' => 'fluentcart_bundle_items', 'settings' => $settings, 'elements' => []],
        ]]],
    ]);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

ob_start();
(new ProductRenderer($bundle))->renderBundleItems();
$core = trim((string) ob_get_clean());
$html = fceBiInSection($bundle, []);
$test->check($core !== '' && strpos($html, $core) !== false, 'in a Buy Section: core\'s bundle list for the section\'s product');
$test->check((bool) preg_match('#class="fct_buy_section".*fct-bundle-items#s', $html), 'the list prints inside the section root');
$withItems = $bundle->variants->filter(function ($variant) {
    return count($variant->bundleChildren) > 0;
})->count();
$test->same(preg_match_all('/fct-bundle-items[^"]*" data-product-id="' . $bundle->ID . '" data-variation-id=/', $html), $withItems, 'one list per variant with items, each naming its product and variant');

$html = fceBiInSection($bundle, [
    'title_color'      => '#a39b90',
    'toggle_color'     => 'rgb(200, 0, 0)',
    'item_color'       => 'expression(x)',
    'item_font_size'   => ['unit' => 'rem', 'size' => '0.9'],
]);
$test->same(substr_count($html, 'style="--fct-bi-title-color:#a39b90;--fct-bi-item-size:0.9rem;--fct-bi-toggle-color:rgb(200, 0, 0);"'), $withItems, 'part styles are on every list\'s root; a value that is not a colour is dropped');

foreach (['title_color', 'item_color', 'toggle_color'] as $id) {
    $test->same((string) ($types['fluentcart_bundle_items']->get_controls($id)['default'] ?? ''), '', "{$id} has no colour of its own");
}

if ($plain) {
    $test->check(strpos(fceBiInSection($plain, []), 'fct-bundle-items') === false, 'a product that is not a bundle shows no list');
}

$alone = function (array $extra = []) {
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcbi2', 'elType' => 'widget', 'widgetType' => 'fluentcart_bundle_items', 'settings' => [], 'elements' => []] + $extra);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
};
$html = $alone();
$test->check(strpos($html, 'fct-bundle-items') === false && strpos($html, 'fluent-cart-placeholder') === false, 'outside a Buy Section it prints nothing on the storefront');
$editor = \Elementor\Plugin::$instance->editor;
$editor->set_edit_mode(true);
$html = $alone(['fctParents' => ['buy_section' => $bundle->ID, 'current' => $bundle->ID]]);
$test->check(strpos($html, 'fct-buy-section-child-notice') !== false && strpos($html, 'data-product-id="' . $bundle->ID . '" data-variation-id=') !== false, 'editor re-render: the notice, and a preview of the bundle the editor sends for its section');
$editor->set_edit_mode(false);

$test->finish();
