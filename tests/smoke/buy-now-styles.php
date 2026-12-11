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

// A background set in the widget marks the button .fct-has-background (not WordPress's has-background, which themes may style), so core's store colours step aside (core #4011).
$render = function ($widgetType, $settings) use ($variant) {
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcbg' . wp_rand(), 'elType' => 'widget', 'widgetType' => $widgetType, 'settings' => ['variant_id' => (string) $variant->id] + $settings, 'elements' => []]);
    ob_start();
    $element->print_element();
    return (string) ob_get_clean();
};
$hasBackground = function ($html, $class = 'fct-has-background') {
    return (bool) preg_match('/<(a|button)[^>]*class="[^"]*wp-element-button[^"]*(?<![\w-])' . $class . '(?![\w-])/', $html);
};
$cases = [
    'no background'       => [[], false],
    'classic colour'      => [['button_background_background' => 'classic', 'button_background_color' => '#000000'], true],
    'classic, no colour'  => [['button_background_background' => 'classic'], false],
    'gradient'            => [['button_background_background' => 'gradient'], true],
    'global colour'       => [['button_background_background' => 'classic', '__globals__' => ['button_background_color' => 'globals/colors?id=primary']], true],
];
foreach (['fluent_cart_add_to_cart' => 'Add to Cart', 'fluent_cart_buy_now' => 'Buy Now'] as $widgetType => $name) {
    foreach ($cases as $label => $case) {
        $html = $render($widgetType, $case[0]);
        $test->check($hasBackground($html) === $case[1], $name . ', ' . $label . ': fct-has-background ' . ($case[1] ? 'present' : 'absent'));
        $test->check(!$hasBackground($html, 'has-background'), $name . ', ' . $label . ': no WordPress has-background');
    }
}

$test->finish();
