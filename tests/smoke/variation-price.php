<?php
/**
 * Variation Price widget: core's per-variation prices inside a Buy Section, for the section's product, with core's
 * part colours and sizes on each price's root. Nothing outside a section on the storefront; a notice and a preview
 * in the editor. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke variation-price
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCart\App\Services\Renderer\ProductRenderer;

FceTest::requireLive('tests/smoke/variation-price.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/variation-price');

if (!method_exists(ElementorIntegration::class, 'canNestBuySection') || !ElementorIntegration::canNestBuySection()) {
    echo "  (skipped: no nested Buy Section here)\n";
    $test->finish();
    exit(0);
}

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$test->check(isset($types['fluentcart_variation_price']), 'Variation Price is registered');
if (!isset($types['fluentcart_variation_price'])) {
    $test->finish();
}

// A product with several variants (the section's), and another as the page's.
$product = null;
$page = null;
foreach (\FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(60)->get() as $candidate) {
    $candidate->loadMissing(['detail', 'variants']);
    if (!$product && $candidate->variants->count() > 1) {
        $product = $candidate;
    } elseif (!$page) {
        $page = $candidate;
    }
    if ($product && $page) {
        break;
    }
}
$test->check($product && $page, 'found a product with several variants');
if (!$product || !$page) {
    $test->finish();
}

$GLOBALS['post'] = get_post($page->ID);
setup_postdata($GLOBALS['post']);

function fceVpHtml($product, array $settings): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fcvp1', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_buy_section',
        'settings' => ['source' => 'custom', 'product_id' => $product->ID],
        'elements' => [['id' => 'fcvpc', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => [
            ['id' => 'fcvpw', 'elType' => 'widget', 'widgetType' => 'fluentcart_variation_price', 'settings' => $settings, 'elements' => []],
        ]]],
    ]);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

ob_start();
(new ProductRenderer($product))->renderVariationPrice();
$core = trim((string) ob_get_clean());
$html = fceVpHtml($product, []);
$test->check($core !== '' && strpos($html, $core) !== false, 'in a Buy Section: core\'s variation prices for the section\'s product');
$test->check((bool) preg_match('#class="fct_buy_section".*class="fct-product-item-price fct-variation-price#s', $html), 'the prices print inside the section root');
$test->same(substr_count($html, 'data-product-id="' . $product->ID . '" data-variation-id='), $product->variants->count(), 'one price per variation, each naming its product and variation');

$html = fceVpHtml($product, [
    'compare_color'     => '#a39b90',
    'sale_color'        => 'rgb(200, 0, 0)',
    'terms_font_size'   => ['unit' => 'rem', 'size' => '0.9'],
    'suffix_color'      => 'expression(x)',
]);
$test->same(substr_count($html, 'style="--fct-vp-compare-color:#a39b90;--fct-vp-terms-size:0.9rem;--fct-vp-sale-color:rgb(200, 0, 0);"'), $product->variants->count(), 'part styles are on every price\'s root; a value that is not a colour is dropped');

// Core gives the price a top margin in a section; the block's margin replaces it, so this one must reach the price.
$margin = wp_json_encode($types['fluentcart_variation_price']->get_controls('price_margin')['selectors'] ?? []);
$test->check(strpos($margin, '.fct-variation-price') !== false && strpos($margin, 'margin:') !== false, 'Margin sets the price\'s own margin');

foreach (['compare_color', 'sale_color', 'terms_color', 'suffix_color', 'text_color'] as $id) {
    $test->same((string) ($types['fluentcart_variation_price']->get_controls($id)['default'] ?? ''), '', "{$id} has no colour of its own");
}

$alone = function (array $extra = []) {
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcvp2', 'elType' => 'widget', 'widgetType' => 'fluentcart_variation_price', 'settings' => [], 'elements' => []] + $extra);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
};
$html = $alone();
$test->check(strpos($html, 'fct-variation-price') === false && strpos($html, 'fluent-cart-placeholder') === false, 'outside a Buy Section it prints nothing on the storefront');
$editor = \Elementor\Plugin::$instance->editor;
$editor->set_edit_mode(true);
$html = $alone();
$test->check(strpos($html, 'fct-buy-section-child-notice') !== false && strpos($html, 'data-product-id="' . $page->ID . '"') !== false, 'editor, alone: the notice and a preview of the page\'s product');
$html = $alone(['fctParents' => ['buy_section' => $product->ID, 'current' => $product->ID]]);
$test->check(strpos($html, 'data-product-id="' . $product->ID . '" data-variation-id=') !== false, 'editor re-render: it previews the product the editor sends for its section');
$editor->set_edit_mode(false);

wp_reset_postdata();

$test->finish();
