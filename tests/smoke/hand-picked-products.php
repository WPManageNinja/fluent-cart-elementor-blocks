<?php
/**
 * Hand-Picked Products: the picks of core's block, as core's Classic cards in core's grid, on the page and in the
 * editor. Core decides which picks show (published, picked order, the limit). Reads only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke hand-picked-products
 */

require __DIR__ . '/../lib/assert.php';

use FluentCart\App\Hooks\Handlers\BlockEditors\HandPickedProducts\InnerBlocks\InnerBlocks;
use FluentCart\App\Models\Product;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\HandPickedProductsWidget;

FceTest::requireLive('tests/smoke/hand-picked-products.php', ['\Elementor\Plugin', ElementorIntegration::class]);

$test = new FceTest('smoke/hand-picked-products');

if (!ElementorIntegration::canShowHandPicked()) {
    echo "  (skipped: this FluentCart has no Hand-Picked Products block)\n";
    $test->finish();
    // finish() only exits on a failure.
    exit(0);
}

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$widget = $types['fluent_cart_hand_picked_products'] ?? null;
$test->check($widget instanceof HandPickedProductsWidget, 'the Hand-Picked Products widget is registered');
$test->same($widget ? [$widget->get_title(), $widget->get_categories(), in_array('fluent', $widget->get_keywords(), true)] : null, ['Hand-Picked Products', ['fluent-cart'], true], 'in the FluentCart category, found by "fluent"');

// The widget on a page, as Elementor prints it.
function fceHandPickedHtml(array $settings): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fchp1', 'elType' => 'widget', 'widgetType' => 'fluent_cart_hand_picked_products', 'settings' => $settings,
    ]);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

// The products of the cards, in page order.
function fceCards(string $html): array
{
    preg_match_all('#<article[^>]*class="[^"]*fct-product-card[^"]*"[^>]*>.*?data-product-id="(\d+)".*?</article>#s', $html, $m);

    return array_map('intval', $m[1]);
}

$published = array_map('intval', Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(12)->pluck('ID')->all());
// An unpublished product, or else a page: neither is a published product.
$draft = (int) Product::query()->where('post_status', '!=', 'publish')->value('ID') ?: (int) (get_posts(['post_type' => 'page', 'numberposts' => 1, 'fields' => 'ids', 'post_status' => 'any'])[0] ?? 0);

if (count($published) < 3) {
    $test->check(false, 'the store has at least three published products');
    $test->finish();
}
[$a, $b, $c] = $published;
$ids = function (array $list) { return array_map('strval', $list); };

// The picker saves product IDs as strings, in the picked order.
$html = fceHandPickedHtml(['product_ids' => $ids([$c, $a, $b])]);
$test->same(fceCards($html), [$c, $a, $b], 'the cards come in the picked order');
$test->same(fceCards($html), array_map(function ($product) { return (int) $product->ID; }, InnerBlocks::products([$c, $a, $b], 9)), 'the same picks as core');
$test->check(strpos($html, 'class="fct-hand-picked-products"') !== false && strpos($html, 'class="fct-hand-picked-products-grid"') !== false, 'the cards sit in the block\'s wrapper and grid');
$test->check(strpos($html, '--fct-hand-picked-columns:4') !== false && strpos($html, '(max-width:767px)') !== false, 'the grid has the block\'s default columns per device');
$test->same(substr_count($html, 'data-fct-product-card'), 3, 'each pick is one core product card');

if (count($published) >= 10) {
    $test->same(count(fceCards(fceHandPickedHtml(['product_ids' => $ids(array_slice($published, 0, 10))]))), 9, 'ten picks show the block\'s default of 9');
}
if ($draft) {
    $test->same(fceCards(fceHandPickedHtml(['product_ids' => $ids([$draft, $a])])), [$a], 'a pick that is not a published product is left out');
    $test->same(trim(fceHandPickedHtml(['product_ids' => $ids([$draft])])), '', 'no published pick: nothing on the page');
}
$test->same(trim(fceHandPickedHtml([])), '', 'nothing picked: nothing on the page');
$test->same(fceCards(fceHandPickedHtml(['product_ids' => $ids([$a, $a, $b])])), [$a, $b], 'a product picked twice shows once');

// The editor gets a note instead of nothing.
$empty = HandPickedProductsWidget::buildHtml([]);
$test->check($empty['status'] === 'placeholder' && $empty['message'] !== '', 'the editor has a note when nothing is picked');
if ($draft) {
    $gone = HandPickedProductsWidget::buildHtml(['product_ids' => $ids([$draft])]);
    $test->check($gone['status'] === 'placeholder' && $gone['message'] !== $empty['message'], 'the editor has its own note when no pick is published');
}

// Elementor must not cache the cards: prices, stock and later the filters change without an edit.
$dynamic = new ReflectionMethod(HandPickedProductsWidget::class, 'is_dynamic_content');
$dynamic->setAccessible(true);
$test->same($widget ? $dynamic->invoke($widget) : null, true, 'the widget is not cached by Elementor');

$test->finish();
