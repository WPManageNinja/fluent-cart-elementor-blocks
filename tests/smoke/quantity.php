<?php
/**
 * Quantity widget: core's quantity picker inside a Buy Section, for the section's product, with a unique input id
 * per widget, the label settings, core's part colours and the corner radius on its root. Nothing for a product
 * without a one-time price; nothing outside a section on the storefront, a notice and a preview in the editor.
 * Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke quantity
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCart\App\Services\Renderer\ProductRenderer;

FceTest::requireLive('tests/smoke/quantity.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/quantity');

if (!method_exists(ElementorIntegration::class, 'canNestBuySection') || !ElementorIntegration::canNestBuySection()) {
    echo "  (skipped: no nested Buy Section here)\n";
    $test->finish();
    exit(0);
}

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$test->check(isset($types['fluentcart_quantity']), 'Quantity is registered');
if (!isset($types['fluentcart_quantity'])) {
    $test->finish();
}

// A one-time product (the section's), a subscription-only one, and another as the page's.
$product = null;
$subscription = null;
$page = null;
foreach (\FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(120)->get() as $candidate) {
    $candidate->loadMissing(['detail', 'variants']);
    $onetime = $candidate->variants->where('payment_type', 'onetime')->count();
    if (!$product && $onetime && !$candidate->soldIndividually() && (new ProductRenderer($candidate))->canRenderBuySection()) {
        $product = $candidate;
    } elseif (!$subscription && $candidate->variants->count() && !$onetime) {
        $subscription = $candidate;
    } elseif (!$page) {
        $page = $candidate;
    }
}
$test->check($product && $page, 'found a one-time product and a page product');
if (!$product || !$page) {
    $test->finish();
}

$GLOBALS['post'] = get_post($page->ID);
setup_postdata($GLOBALS['post']);

function fceQtyInSection($product, array $widgets): string
{
    $children = [];
    foreach ($widgets as $n => $settings) {
        $children[] = ['id' => 'fcqtw' . $n, 'elType' => 'widget', 'widgetType' => 'fluentcart_quantity', 'settings' => $settings, 'elements' => []];
    }
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fcqts', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_buy_section',
        'settings' => ['source' => 'custom', 'product_id' => $product->ID],
        'elements' => [['id' => 'fcqtc', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => $children]],
    ]);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

function fceQtySameIds(string $html): string
{
    return preg_replace('/fct-product-qty-input-[\w-]+/', 'fct-product-qty-input', $html);
}

ob_start();
(new ProductRenderer($product))->renderQuantity(['is_block' => true, 'input_id' => 'fct-product-qty-input', 'show_label' => true, 'label' => 'Quantity']);
$core = trim(fceQtySameIds((string) ob_get_clean()));
$html = fceQtyInSection($product, [[], []]);
$test->check($core !== '' && strpos(fceQtySameIds($html), $core) !== false, 'in a Buy Section: core\'s quantity block for the section\'s product');
$test->check((bool) preg_match('#class="fct_buy_section".*data-fluent-cart-product-quantity-container#s', $html), 'it prints inside the section root');
$test->check(strpos($html, 'fct-quantity-block') !== false && strpos($html, 'fct-quantity-block" data-product-id="' . $product->ID . '"') !== false, 'the picker root names its product');
preg_match_all('/<input[^>]*\bid="([^"]+)"/', $html, $ids);
$test->check(count($ids[1]) === 2 && $ids[1][0] !== $ids[1][1], 'two Quantity widgets get two different input ids');
preg_match_all('/<label for="([^"]+)"/', $html, $fors);
$test->same($fors[1], $ids[1], 'each label points at its own input');

$html = fceQtyInSection($product, [['show_label' => '', 'label' => 'Ignored']]);
$test->check(strpos($html, 'quantity-title') === false, 'Show Label off: no label');
$html = fceQtyInSection($product, [['show_label' => 'yes', 'label' => 'How many?']]);
$test->check(strpos($html, 'How many?') !== false, 'the label text is the widget\'s');

$html = fceQtyInSection($product, [[
    'label_color'     => '#a39b90',
    'button_bg_color' => 'rgb(200, 0, 0)',
    'input_color'     => 'expression(x)',
    'label_font_size' => ['unit' => 'px', 'size' => '18'],
    'border_radius'   => ['unit' => 'px', 'size' => '8'],
]]);
$test->check(strpos($html, 'style="--fct-qty-label-color:#a39b90;--fct-qty-label-size:18px;--fct-qty-button-bg-color:rgb(200, 0, 0);--fct-input-radius:8px;"') !== false, 'part colours, label size and corner radius sit on the root; a value that is not a colour is dropped');

foreach (['label_color', 'input_color', 'button_color', 'button_bg_color', 'text_color'] as $id) {
    $test->same((string) ($types['fluentcart_quantity']->get_controls($id)['default'] ?? ''), '', "{$id} has no colour of its own");
}

if ($subscription) {
    $html = fceQtyInSection($subscription, [[]]);
    $test->check(strpos($html, 'data-fluent-cart-product-quantity-container') === false, 'a subscription-only product shows no quantity picker');
} else {
    echo "  (no subscription-only product here)\n";
}

$alone = function (array $extra = []) {
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcqt2', 'elType' => 'widget', 'widgetType' => 'fluentcart_quantity', 'settings' => [], 'elements' => []] + $extra);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
};
$html = $alone();
$test->check(strpos($html, 'fct-product-quantity') === false && strpos($html, 'fluent-cart-placeholder') === false, 'outside a Buy Section it prints nothing on the storefront');
$editor = \Elementor\Plugin::$instance->editor;
$editor->set_edit_mode(true);
$html = $alone(['fctParents' => ['buy_section' => $product->ID, 'current' => $product->ID]]);
$test->check(strpos($html, 'fct-buy-section-child-notice') !== false && strpos($html, 'fct-quantity-block" data-product-id="' . $product->ID . '"') !== false, 'editor re-render: the notice, and a preview of the product the editor sends for its section');
$editor->set_edit_mode(false);

wp_reset_postdata();

$test->finish();
