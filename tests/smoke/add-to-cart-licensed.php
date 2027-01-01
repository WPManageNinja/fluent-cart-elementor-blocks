<?php
/**
 * When core prints no Add To Cart, the Add To Cart widget prints nothing, so Elementor drops the whole widget box on
 * the live page, and the editor shows why. Newer cores print none for a licensed simple product; an older core still
 * prints it, so those checks skip. A sold-out licensed product keeps core's "Not Available" button.
 * The test product is made inside a transaction and rolled back.
 *
 * Usage:  bash tests/bin/run-all.sh smoke add-to-cart-licensed
 */

require __DIR__ . '/../lib/assert.php';

use FluentCart\App\Models\Product;
use FluentCart\App\Models\ProductDetail;
use FluentCart\App\Models\ProductMeta;
use FluentCart\App\Models\ProductVariation;
use FluentCart\App\Services\Renderer\ProductRenderer;

FceTest::requireLive('tests/smoke/add-to-cart-licensed.php', ['\Elementor\Plugin', Product::class]);

$test = new FceTest('smoke/add-to-cart-licensed');

const FCE_ADD_TO_CART = 'data-fluent-cart-add-to-cart-button';

global $wpdb;
$inTransaction = $wpdb->query('START TRANSACTION') !== false;
$test->check($inTransaction, 'the run is inside a transaction');
if (!$inTransaction) {
    $test->finish();
}

$editor = \Elementor\Plugin::$instance->editor;

try {
    $productId = (int) wp_insert_post(['post_type' => 'fluent-products', 'post_status' => 'publish', 'post_title' => 'FCE licensed product'], true);
    ProductDetail::query()->create(['post_id' => $productId, 'fulfillment_type' => 'digital', 'variation_type' => 'simple', 'stock_availability' => 'in-stock', 'manage_stock' => 0, 'other_info' => [], 'default_media' => []]);
    $variant = ProductVariation::query()->create([
        'post_id' => $productId, 'variation_title' => 'Default', 'serial_index' => 0, 'payment_type' => 'onetime', 'fulfillment_type' => 'digital',
        'item_status' => 'active', 'item_price' => 2900, 'manage_stock' => 0, 'stock_status' => 'in-stock', 'other_info' => ['payment_type' => 'onetime'],
    ]);
    $license = ProductMeta::query()->create(['object_id' => $productId, 'meta_key' => 'license_settings', 'meta_value' => ['enabled' => 'yes']]);
    $test->check($productId > 0 && $variant->id > 0, 'created a licensed simple product');

    $standalone = ['variant_id' => (string) $variant->id, 'text' => 'Add To Cart'];
    $widget = function (array $settings) {
        $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcatc1', 'elType' => 'widget', 'widgetType' => 'fluent_cart_add_to_cart', 'settings' => $settings, 'elements' => []]);
        ob_start();
        $element->print_element();
        return (string) ob_get_clean();
    };
    $inSection = function () use ($productId) {
        $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
            'id' => 'fcats', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_buy_section',
            'settings' => ['source' => 'custom', 'product_id' => $productId],
            'elements' => [['id' => 'fcatc', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => [
                ['id' => 'fcatc2', 'elType' => 'widget', 'widgetType' => 'fluent_cart_add_to_cart', 'settings' => ['text' => 'Add To Cart'], 'elements' => []],
            ]]],
        ]);
        ob_start();
        $element->print_element();
        return (string) ob_get_clean();
    };
    $inEditor = function (array $settings) use ($widget, $editor) {
        $editor->set_edit_mode(true);
        try {
            return $widget($settings);
        } finally {
            $editor->set_edit_mode(false);
        }
    };
    // Core's own answer for the product: an older core still prints the button for a licensed product.
    $coreButton = function () use ($productId, $variant) {
        ob_start();
        (new ProductRenderer(Product::query()->find($productId), ['default_variation_id' => $variant->id]))->renderAddToCartButtonBlock(['variant_ids' => [$variant->id]]);
        return trim((string) ob_get_clean());
    };

    // Licensing on.
    if ($coreButton() === '') {
        $test->same(trim($widget($standalone)), '', 'L1: on the live page the standalone widget prints nothing, so Elementor drops its box');

        $html = $inSection();
        $test->check(strpos($html, FCE_ADD_TO_CART) === false, 'L2: in a Buy Section there is no Add To Cart button');
        $test->check(strpos($html, 'data-id="fcatc2"') === false, 'L3: in a Buy Section the widget box is dropped');

        $html = $inEditor($standalone);
        $test->check(strpos($html, FCE_ADD_TO_CART) === false, 'L4: the editor shows no Add To Cart button');
        $test->check(strpos($html, 'prints nothing') !== false, 'L5: the editor says why the widget prints nothing');
    } else {
        echo "  (skipped L1-L5: this core still prints Add To Cart for a licensed simple product)\n";
        $html = $widget($standalone);
        $test->check(strpos($html, FCE_ADD_TO_CART) !== false && strpos($html, 'data-id="fcatc1"') !== false, 'L0: where core still prints the button, the widget prints it in its box');
    }

    // Sold out keeps core's disabled "Not Available" button.
    ProductVariation::query()->where('id', $variant->id)->update(['manage_stock' => 1, 'available' => 0, 'stock_status' => 'out-of-stock']);
    $html = $widget($standalone);
    $test->check(strpos($html, FCE_ADD_TO_CART) !== false && strpos($html, 'Not Available') !== false, 'L6: a sold-out licensed product shows the disabled Not Available button');
    ProductVariation::query()->where('id', $variant->id)->update(['manage_stock' => 0, 'available' => 0, 'stock_status' => 'in-stock']);

    // Licensing off keeps the button and the widget box.
    ProductMeta::query()->where('id', $license->id)->update(['meta_value' => wp_json_encode(['enabled' => 'no'])]);
    $html = $widget($standalone);
    $test->check(strpos($html, FCE_ADD_TO_CART) !== false && strpos($html, 'data-id="fcatc1"') !== false, 'L7: with licensing off the widget prints its box and the button');

    // Any core: when a store rule hides Add To Cart, core prints nothing and so must the widget.
    add_filter('fluent_cart/product/show_add_to_cart_button', '__return_false');
    try {
        if ($coreButton() === '') {
            $test->same(trim($widget($standalone)), '', 'G1: with Add To Cart hidden by core, the standalone widget prints nothing');
            $test->check(strpos($inSection(), 'data-id="fcatc2"') === false, 'G2: with Add To Cart hidden by core, the widget in a Buy Section is dropped');
            $test->check(strpos($inEditor($standalone), 'prints nothing') !== false, 'G3: with Add To Cart hidden by core, the editor says why');
        } else {
            echo "  (skipped G1-G3: this core has no show_add_to_cart_button filter)\n";
        }
    } finally {
        remove_filter('fluent_cart/product/show_add_to_cart_button', '__return_false');
    }
} finally {
    $wpdb->query('ROLLBACK');
}

// Ask the table: get_post() would answer from the object cache.
$test->same((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID = %d", $productId ?? 0)), 0, 'the rollback removed the test product');
$test->finish();
