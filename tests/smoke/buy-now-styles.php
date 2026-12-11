<?php
/**
 * A standalone Buy Now loads core's Buy Now stylesheet. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke buy-now-styles
 */

require __DIR__ . '/../lib/assert.php';

FceTest::requireLive('tests/smoke/buy-now-styles.php', ['\Elementor\Plugin', '\FluentCart\App\Models\ProductVariation']);

$test = new FceTest('smoke/buy-now-styles');

$variant = \FluentCart\App\Models\ProductVariation::query()->where('payment_type', 'onetime')->orderBy('id', 'DESC')->first();
$test->check((bool) $variant, 'found a one-time variant');
if (!$variant) {
    $test->finish();
}

wp_dequeue_style('fluentcart-direct-checkout-btn-css');
$element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcbns', 'elType' => 'widget', 'widgetType' => 'fluent_cart_buy_now', 'settings' => ['variant_id' => $variant->id], 'elements' => []]);
ob_start();
$element->print_element();
$html = (string) ob_get_clean();
$test->check(strpos($html, 'data-fluent-cart-direct-checkout-button') !== false, 'the standalone Buy Now renders');
$test->check(wp_style_is('fluentcart-direct-checkout-btn-css', 'enqueued'), 'the standalone Buy Now loads core\'s Buy Now stylesheet');


$test->finish();
