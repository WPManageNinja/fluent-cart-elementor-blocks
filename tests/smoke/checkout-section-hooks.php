<?php
/**
 * The Checkout widget fires core's customer details and order summary hooks once each, in core's place.
 * Pro prints order bumps on them. The cart is unsaved; nothing is saved.
 *
 * Usage:  bash tests/bin/run-all.sh smoke checkout-section-hooks
 */

require __DIR__ . '/../lib/assert.php';

use FluentCart\App\Helpers\CartHelper;
use FluentCart\App\Models\ProductVariation;
use FluentCart\App\Services\Renderer\CheckoutRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Renderers\ElementorCheckoutRenderer;

FceTest::requireLive('tests/smoke/checkout-section-hooks.php', ['\Elementor\Plugin', ElementorCheckoutRenderer::class]);

$test = new FceTest('smoke/checkout-section-hooks');

$variation = ProductVariation::query()->where('item_status', 'active')->first();
$test->check((bool) $variation, 'found an active variation to check out');
if (!$variation) {
    $test->finish();
}

$cart = CartHelper::generateCartFromVariation($variation, 1);
$hooks = ['before_customer_details', 'after_customer_details', 'before_order_summary', 'after_order_summary'];
foreach ($hooks as $hook) {
    add_action('fluent_cart/' . $hook, function ($data) use ($hook, $cart) {
        echo ($data['cart'] ?? null) === $cart ? "<i data-qa=\"{$hook}\"></i>" : '';
    });
}

$widget = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
    'id'         => 'fcesh01',
    'elType'     => 'widget',
    'widgetType' => 'fluent_cart_checkout',
    'settings'   => [],
]);
$controls = $widget->get_controls();
$normalize = new ReflectionMethod($widget, 'normalizeCheckoutSettings');
$normalize->setAccessible(true);

$render = function (string $layout, array $hidden = []) use ($widget, $controls, $normalize, $cart) {
    $form = array_map(function ($row) use ($hidden) {
        return ['element_visibility' => in_array($row['element_type'], $hidden, true) ? '' : 'yes'] + $row;
    }, $controls['form_elements']['default']);

    return (new ElementorCheckoutRenderer($normalize->invoke($widget, [
        'layout_type'      => $layout,
        'form_elements'    => $form,
        'summary_elements' => $controls['summary_elements']['default'],
    ]), [], $cart))->render();
};
// The marks in page order; a mark that prints twice shows twice.
$marks = function (string $html, array $extra = []) use ($hooks) {
    $found = [];
    foreach (array_merge(array_map(function ($hook) {
        return 'data-qa="' . $hook . '"';
    }, $hooks), $extra) as $mark) {
        for ($at = strpos($html, $mark); $at !== false; $at = strpos($html, $mark, $at + 1)) {
            $found[$at] = str_replace(['data-qa="', '"'], '', $mark);
        }
    }
    ksort($found);

    return array_values($found);
};

// The email and payment methods are always there; the store can change the other fields and the section order.
$email = 'name="billing_email"';
$payment = 'data-fluent-cart-checkout-payment-methods';
$box = 'data-fluent-cart-checkout-page-cart-items-wrapper';
$form = ['before_customer_details', 'name=billing_email', 'after_customer_details', $payment];
$summary = ['before_order_summary', $box, 'after_order_summary'];

$test->same($marks($render('two-column'), [$email, $payment, $box]), array_merge($form, $summary), 'two columns: each hook fires once, around its section');
$test->same($marks($render('one-column'), [$email, $payment, $box]), array_merge($summary, $form), 'one column: each hook fires once, around its section');

foreach (['name_fields', 'create_account'] as $type) {
    $test->same($marks($render('two-column', [$type])), $hooks, "each hook still fires once with {$type} hidden");
}
// Older core has no contact fields of its own to print, so that page has no customer details at all.
if (method_exists(CheckoutRenderer::class, 'renderCustomFields')) {
    $test->same($marks($render('two-column', ['name_fields', 'create_account'])), $hooks, 'each hook still fires once with both hidden');
}

$test->finish();
