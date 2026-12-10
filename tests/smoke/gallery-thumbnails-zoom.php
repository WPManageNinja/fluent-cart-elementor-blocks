<?php
/**
 * The Thumbnails and Enable image zoom settings of the Product Gallery and Product
 * Info widgets reach core's gallery markup, and the defaults keep today's markup.
 * Reads only; nothing is saved.
 *
 * Usage:  bash tests/bin/run-all.sh smoke gallery-thumbnails-zoom
 */

require __DIR__ . '/../lib/assert.php';

FceTest::requireLive('tests/smoke/gallery-thumbnails-zoom.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/gallery-thumbnails-zoom');

$productId = (int) \FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->value('ID');
$test->check($productId > 0, "found a product to render ({$productId})");

global $post;
$post = get_post($productId);
setup_postdata($post);

$render = function ($widgetType, $settings) {
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id'         => substr(md5($widgetType . wp_json_encode($settings)), 0, 7),
        'elType'     => 'widget',
        'widgetType' => $widgetType,
        'settings'   => $settings,
    ]);
    ob_start();
    $element->print_element();
    return (string) ob_get_clean();
};

foreach (['fluentcart_product_gallery', 'fluentcart_product_info'] as $widgetType) {
    $html = $render($widgetType, []);
    $test->check(strpos($html, 'thumb-mode-all') !== false, "{$widgetType}: default shows all thumbnails");
    $test->check(strpos($html, 'data-enable-zoom') === false, "{$widgetType}: default keeps zoom on with no zoom attribute");

    // A value saved by the old Thumbnail Mode control (horizontal / vertical) must not filter thumbnails.
    $html = $render($widgetType, ['thumbnail_mode' => 'horizontal']);
    $test->check(strpos($html, 'thumb-mode-all') !== false, "{$widgetType}: an old saved thumbnail_mode still shows all thumbnails");

    $html = $render($widgetType, ['thumbnails' => 'by-variants']);
    $test->check(strpos($html, 'thumb-mode-by-variants') !== false && strpos($html, 'data-thumbnail-mode="by-variants"') !== false, "{$widgetType}: Selected variation only reaches the markup");

    $html = $render($widgetType, ['thumbnails' => 'other']);
    $test->check(strpos($html, 'thumb-mode-all') !== false, "{$widgetType}: an unknown Thumbnails value falls back to all");

    $html = $render($widgetType, ['enable_image_zoom' => '']);
    $test->check(strpos($html, 'data-enable-zoom="no"') !== false, "{$widgetType}: zoom off reaches the markup");
}

wp_reset_postdata();

$test->finish();
