<?php
/**
 * The Checkout widget prints core's own total rows on page load, whatever total rows an older page saved,
 * and still lets the page hide the line items.
 * The cart is unsaved and the fee comes from a filter; nothing is saved.
 *
 * Usage:  bash tests/bin/run-all.sh smoke checkout-summary-rows
 */

require __DIR__ . '/../lib/assert.php';

use FluentCart\App\Helpers\CartHelper;
use FluentCart\App\Models\ProductVariation;
use FluentCart\App\Services\Renderer\CartSummaryRender;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Renderers\DummyCheckoutRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Renderers\ElementorCheckoutRenderer;

FceTest::requireLive('tests/smoke/checkout-summary-rows.php', ['\Elementor\Plugin', ElementorCheckoutRenderer::class]);

$test = new FceTest('smoke/checkout-summary-rows');

$variation = ProductVariation::query()->where('item_status', 'active')->first();
$test->check((bool) $variation, 'found an active variation to check out');
if (!$variation) {
    $test->finish();
}

add_filter('fluent_cart/cart/fees', function ($fees) {
    $fees[] = ['key' => 'qa_fee', 'label' => 'QA test fee', 'amount' => 100];
    return $fees;
});
$cart = CartHelper::generateCartFromVariation($variation, 1);
$cart->checkout_data = array_merge((array) $cart->checkout_data, [
    'upgrade_discount' => ['title' => 'QA upgrade', 'amount' => 10],
    'prorate_credit'   => ['title' => 'QA prorate', 'amount' => 10],
    'manual_discount'  => ['title' => 'QA manual', 'amount' => 10],
    'tax_data'         => ['tax_total' => 50, 'exclusive_tax_total' => 50],
]);

// The tax tooltip id is new on every print.
$footer = function (string $html) {
    preg_match_all('~<div class="fct_summary_items">.*?</ul>\s*</div>~s', $html, $found);
    return preg_replace('/fct-tax-summary-tooltip-[\w-]+/', 'tooltip', $found[0]);
};
ob_start();
(new CartSummaryRender($cart))->renderItemsFooter();
$core = $footer(ob_get_clean());
foreach (['QA test fee', 'QA upgrade', 'QA prorate', 'QA manual'] as $row) {
    $test->check(substr_count($core[0] ?? '', $row) > 0, "core prints {$row}");
}

$widget = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
    'id'         => 'fcesr01',
    'elType'     => 'widget',
    'widgetType' => 'fluent_cart_checkout',
    'settings'   => [],
]);
$control = $widget->get_controls()['summary_elements'];
$test->same(array_column($control['default'], 'element_type'), ['order_summary', 'order_bump'], 'a new widget lists only the line items and the order bump');

$pages = [
    'the default page'                         => [$control['default'], true],
    'a page saved with moved and hidden rows'  => [[
        ['element_type' => 'total', 'element_visibility' => 'yes'],
        ['element_type' => 'tax', 'element_visibility' => 'yes'],
        ['element_type' => 'subtotal', 'element_visibility' => ''],
        ['element_type' => 'coupon', 'element_visibility' => 'yes', 'coupon_label' => 'Old label', 'coupon_collapsible' => 'yes'],
        ['element_type' => 'order_summary', 'element_visibility' => 'yes'],
    ], true],
    'a page with the line items hidden'        => [[['element_type' => 'order_summary', 'element_visibility' => '']], false],
    'a page without summary elements'          => [[], false],
];
$previewRows = null;
foreach ($pages as $label => $page) {
    foreach (['two-column', 'one-column'] as $layout) {
        $settings = ['summary_elements' => $page[0], 'layout_type' => $layout];
        $html = (new ElementorCheckoutRenderer($settings, [], $cart))->render();
        $test->check($footer($html) === $core, "{$layout}, {$label}: core's total rows, once");
        $test->same(strpos($html, 'class="fct_line_items"') !== false, $page[1], "{$layout}, {$label}: line items " . ($page[1] ? 'shown' : 'hidden'));

        $html = (new DummyCheckoutRenderer($settings))->render();
        $rows = $footer($html);
        $previewRows = $previewRows ?? $rows;
        $test->check(count($rows) === 1 && $rows === $previewRows, "{$layout}, {$label}: the editor preview shows the same sample rows");
        $test->same(strpos($html, 'class="fct_line_items"') !== false, $page[1], "{$layout}, {$label}: editor preview line items " . ($page[1] ? 'shown' : 'hidden'));
    }
}
// Classes and sample amounts, because the labels are translated.
preg_match_all('~fct_coupon_row|<span class="fct_summary_value">(.*?)</span>~', $previewRows[0] ?? '', $found);
$test->same(array_map('strip_tags', $found[0]), ['$109.97', '$5.99', 'fct_coupon_row', '$9.00', '-$10.00', '$114.96'], "the editor preview uses core's order");

$test->finish();
