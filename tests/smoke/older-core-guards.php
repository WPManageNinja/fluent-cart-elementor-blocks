<?php
/**
 * Badges and the checkout preview run on core without startingVariant() / stockAllowsSale() (2.3.4 and older).
 * Reads only: test products are built in memory.
 *
 * Usage:  bash tests/bin/run-all.sh smoke older-core-guards
 */

require __DIR__ . '/../lib/assert.php';

FceTest::requireLive('tests/smoke/older-core-guards.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

use FluentCart\App\Models\Product;
use FluentCart\App\Models\ProductDetail;
use FluentCart\App\Models\ProductVariation;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support\InlineCheckoutPreview;
use FluentCartElementorBlocks\App\Services\Badges\BadgeState;

$test = new FceTest('smoke/older-core-guards');
$oldCore = !method_exists(ProductRenderer::class, 'startingVariant');

$variant = function ($id, $serial) {
    $variation = new ProductVariation();
    $variation->forceFill([
        'id' => $id, 'post_id' => 999990, 'serial_index' => $serial, 'item_status' => 'active',
        'manage_stock' => 0, 'available' => 5, 'stock_status' => 'in-stock',
        'item_price' => 1000, 'compare_price' => 0, 'payment_type' => 'onetime',
    ]);
    return $variation;
};

$product = function (array $variants, $stockColumn = 'in-stock') {
    $detail = new ProductDetail();
    $detail->forceFill([
        'post_id' => 999990, 'variation_type' => 'simple_variations',
        'manage_stock' => 0, 'stock_availability' => $stockColumn, 'default_variation_id' => null,
    ]);
    $model = new Product();
    $model->forceFill(['ID' => 999990, 'post_status' => 'publish']);
    $model->setRelation('detail', $detail);
    $model->setRelation('variants', $model->newCollection($variants));
    return $model;
};

// Product stock off with a stale out-of-stock column: the product still sells, so no Sold Out badge.
$stale = $product([$variant(901, 1)], 'out-of-stock');
$test->check(BadgeState::isOutOfStock($stale) === false, 'product stock off + out-of-stock column: no Sold Out badge');
$test->check(is_array(BadgeState::saleState($stale)), 'the badge state runs');

if ($oldCore) {
    // Loaded out of order, no stored default: start on the lowest serial index, as the storefront does.
    $unordered = $product([$variant(902, 2), $variant(901, 1)]);
    $start = BadgeState::startingVariant($unordered);
    $test->check($start && (int) $start->id === 901, 'old core: the starting variant follows the variation order');
}

// No chosen variation: the preview cart holds the newest product's starting variant, and the checkout renders.
$newest = Product::query()->where('post_status', 'publish')->orderBy('ID', 'desc')->first();
$expected = $newest ? BadgeState::startingVariant($newest) : null;
$cartOf = new ReflectionMethod(InlineCheckoutPreview::class, 'cart');
$cartOf->setAccessible(true);
$cart = $cartOf->invoke(null, []);
$item = $cart ? ((array) $cart->cart_data)[0] ?? [] : [];
$test->check($expected && (int) ($item['object_id'] ?? 0) === (int) $expected->id, 'the checkout preview uses the starting variant of the newest product');

$html = InlineCheckoutPreview::render([]);
$test->check(strpos($html, 'fluent_cart_order_btn') !== false, 'the checkout preview renders the checkout, not an empty cart');

$test->finish();
