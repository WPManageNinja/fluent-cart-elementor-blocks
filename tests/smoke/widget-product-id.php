<?php
/**
 * Every standalone widget the single-product sync script updates prints its product id on its own wrapper,
 * so the script can tell products apart even when core's markup carries no id.
 * Reads only: renders widgets for the latest published product.
 *
 * Usage:  bash tests/bin/run-all.sh smoke widget-product-id
 */

require __DIR__ . '/../lib/assert.php';

FceTest::requireLive('tests/smoke/widget-product-id.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/widget-product-id');

// A product with a SKU, so the SKU widget prints something.
$productId = (int) \FluentCart\App\Models\ProductVariation::query()
    ->whereNotNull('sku')->where('sku', '!=', '')->orderBy('id', 'DESC')->value('post_id');
$test->check($productId > 0 && get_post_status($productId) === 'publish', "found a published product with a SKU ({$productId})");

global $post;
$post = get_post($productId);
setup_postdata($post);

foreach (['sku', 'stock', 'package_description', 'price', 'gallery', 'info'] as $type) {
    $name = 'fluentcart_product_' . $type;
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id'         => substr(md5($name), 0, 7),
        'elType'     => 'widget',
        'widgetType' => $name,
        'settings'   => [],
    ]);
    ob_start();
    $element->print_element();
    $html = (string) ob_get_clean();

    // Package and stock print nothing on a product without that data.
    if (in_array($type, ['stock', 'package_description'], true) && strpos($html, 'fluentcart-product-' . $type) === false) {
        continue;
    }
    $test->check(
        strpos($html, 'fluentcart-product-' . str_replace('_', '-', $type) . '" data-product-id="' . $productId . '"') !== false,
        "{$type} widget wrapper names product {$productId}"
    );
}

$test->finish();
