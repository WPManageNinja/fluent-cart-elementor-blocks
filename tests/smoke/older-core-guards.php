<?php
/**
 * Badges and the checkout preview run on core without startingVariant() / stockAllowsSale() (2.3.4 and older).
 * Reads only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke older-core-guards
 */

require __DIR__ . '/../lib/assert.php';

FceTest::requireLive('tests/smoke/older-core-guards.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

use FluentCart\App\Models\Product;
use FluentCartElementorBlocks\App\Services\Badges\BadgeState;

$test = new FceTest('smoke/older-core-guards');

$product = Product::query()->where('post_status', 'publish')->whereHas('variants')->with(['detail', 'variants'])->orderBy('ID', 'desc')->first();
$test->check($product !== null, 'a published product with variants exists');

if ($product) {
    $test->check(is_bool(BadgeState::isOutOfStock($product)), 'the sold-out check runs');
    $test->check(is_array(BadgeState::saleState($product)), 'the badge state runs');
    $start = BadgeState::startingVariant($product);
    $test->check($start && (int) $start->post_id === (int) $product->ID, 'the starting variant belongs to the product');
}

$test->finish();
