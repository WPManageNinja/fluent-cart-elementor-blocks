<?php
/**
 * Product widgets show in the Elementor panel on every page, not only in product
 * documents, and their category is registered there. Reads only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke product-widgets-all-pages
 */

require __DIR__ . '/../lib/assert.php';

FceTest::requireLive('tests/smoke/product-widgets-all-pages.php', ['\Elementor\Plugin']);

$test = new FceTest('smoke/product-widgets-all-pages');

$elementor = \Elementor\Plugin::$instance;
$pageId = (int) get_posts(['post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids'])[0];
$test->check($pageId > 0, "found a normal page ({$pageId})");

$elementor->documents->switch_to_document($elementor->documents->get($pageId));
$test->check(!in_array($elementor->documents->get_current()::get_type(), ['fluentcart-product', 'fluentcart-product-post'], true), 'current document is a normal page');

$test->check(isset($elementor->elements_manager->get_categories()['fluent-cart-product']), 'fluent-cart-product category is registered on a normal page');

$widgetTypes = ['fluentcart_product_title', 'fluentcart_product_gallery', 'fluentcart_product_price', 'fluentcart_product_sku', 'fluentcart_product_buy_section'];
// Review widgets register only when core has reviews.
if (\FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support\ReviewSupport::coreHasReviews()) {
    $widgetTypes[] = 'fluentcart_product_reviews';
}

foreach ($widgetTypes as $widgetType) {
    $widget = $elementor->widgets_manager->get_widget_types($widgetType);
    $test->check($widget && $widget->show_in_panel(), "{$widgetType}: shows in the panel on a normal page");
}

$test->finish();
