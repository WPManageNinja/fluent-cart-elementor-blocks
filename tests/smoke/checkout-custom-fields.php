<?php
/**
 * The Checkout widget prints the form sections and the store's custom checkout fields as core does: each once,
 * in the store's saved order.
 * Fields, cards and order come from filters and the cart is unsaved; nothing is saved.
 *
 * Usage:  bash tests/bin/run-all.sh smoke checkout-custom-fields
 */

require __DIR__ . '/../lib/assert.php';

use FluentCart\App\Helpers\CartHelper;
use FluentCart\App\Models\ProductVariation;
use FluentCart\App\Services\Renderer\CheckoutRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Renderers\DummyCheckoutRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Renderers\ElementorCheckoutRenderer;

FceTest::requireLive('tests/smoke/checkout-custom-fields.php', ['\Elementor\Plugin', ElementorCheckoutRenderer::class]);

$test = new FceTest('smoke/checkout-custom-fields');

if (!method_exists(CheckoutRenderer::class, 'renderCustomFields')) {
    echo "  (skipped: this FluentCart has no custom checkout fields)\n";
    $test->finish();
    return;
}

$fields = [];
$order = [];
add_filter('fluent_cart/checkout/custom_fields', function () use (&$fields) {
    return $fields;
}, PHP_INT_MAX);
add_filter('fluent_cart/checkout/custom_sections', function () {
    return [['id' => 'card_a', 'title' => 'Card A'], ['id' => 'card_b', 'title' => 'Card B']];
}, PHP_INT_MAX);
add_filter('pre_option_fluent_cart_checkout_section_order', function () use (&$order) {
    return $order;
});

$variation = ProductVariation::query()->where('item_status', 'active')->first();
$test->check((bool) $variation, 'found an active variation to check out');
if (!$variation) {
    $test->finish();
}
$cart = CartHelper::generateCartFromVariation($variation, 1);
add_filter('fluent_cart/checkout/render_cart', function () use ($cart) {
    return $cart;
});

$widget = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
    'id'         => 'fcecf01',
    'elType'     => 'widget',
    'widgetType' => 'fluent_cart_checkout',
    'settings'   => [],
]);
$default = $widget->get_controls()['form_elements']['default'];
$normalize = new ReflectionMethod($widget, 'normalizeCheckoutSettings');
$normalize->setAccessible(true);

$render = function (string $renderer, array $formElements, string $layout = 'two-column') use ($widget, $normalize) {
    return (new $renderer($normalize->invoke($widget, ['form_elements' => $formElements, 'layout_type' => $layout])))->render();
};

$marks = [
    'name'     => 'name="billing_email"',
    'contact'  => 'name="custom_fields[qa_contact]"',
    'address'  => 'id="billing_address_section_section"',
    'shipping' => 'class="fct_checkout_shipping_methods',
    'business' => 'name="custom_fields[qa_business]"',
    'terms'    => 'name="agree_terms"',
    'a'        => 'name="custom_fields[qa_a]"',
    'b'        => 'name="custom_fields[qa_b]"',
    'loose'    => 'name="custom_fields[qa_loose]"',
    'payment'  => 'class="fct_checkout_payment_methods',
    'button'   => 'fct_place_order_btn_wrap',
];
// The marks in page order; a mark that prints twice shows twice.
$sequence = function (string $html) use ($marks) {
    $found = [];
    foreach ($marks as $mark => $needle) {
        for ($at = strpos($html, $needle); $at !== false; $at = strpos($html, $needle, $at + 1)) {
            $found[$at] = $mark;
        }
    }
    ksort($found);

    return implode(' ', $found);
};
$without = function (array $types) use ($default) {
    return array_values(array_filter($default, function ($item) use ($types) {
        return !in_array($item['element_type'], $types, true);
    }));
};

$test->check(strpos($render(ElementorCheckoutRenderer::class, $default), 'custom_fields[') === false, 'a store without custom fields prints none');

foreach (['qa_contact' => 'basic_info', 'qa_business' => 'business_details', 'qa_a' => 'card_a', 'qa_b' => 'card_b', 'qa_loose' => ''] as $name => $section) {
    $fields[] = ['name' => $name, 'label' => $name, 'type' => 'text', 'required' => true, 'enabled' => true, 'section' => $section];
}

// What core prints for the same store, plus the elements core prints after its form sections.
$core = function () use ($cart, $sequence) {
    ob_start();
    (new CheckoutRenderer($cart))->renderFormSections();

    return $sequence(ob_get_clean()) . ' payment button';
};

$orders = [
    ['basic_info', 'business_details', 'address', 'agree_terms', 'card_a', 'card_b'],
    ['basic_info', 'business_details', 'card_a', 'address', 'card_b', 'agree_terms'],
    ['card_b', 'address', 'business_details', 'card_a', 'agree_terms', 'basic_info'],
];
$hidden = $default;
$hidden[0]['element_visibility'] = '';
// Page => [elements, marks core prints and the page does not].
$pages = [
    'the default page'                      => [$default, []],
    'a page with its elements turned round' => [array_reverse($default), []],
    'a page saved without business details' => [$without(['business_details']), []],
    'a page without an address'             => [$without(['address_fields']), ['address']],
    'a page without payment methods'        => [$without(['payment_methods']), ['payment']],
    'a page with only payment and button'   => [$without(['name_fields', 'create_account', 'address_fields', 'agree_terms', 'shipping_methods']), ['name', 'address', 'shipping', 'terms']],
    'a page with the name hidden'           => [$hidden, ['name']],
];
foreach ($orders as $number => $order) {
    $expected = $core();
    $test->same(array_diff(['name', 'contact', 'address', 'business', 'a', 'b', 'loose'], explode(' ', $expected)), [], "order {$number}: core prints every section");
    // Also covers the terms, which print only when the store turns them on.
    $types = array_map(function ($item) {
        return $item['section'] ?? $item['element_type'];
    }, $normalize->invoke($widget, ['form_elements' => $default])['form_elements']);
    $saved = str_replace(['basic_info', 'address'], ['name_fields', 'address_fields'], $order);
    $test->same(array_values(array_intersect($types, $saved)), $saved, "order {$number}: every section is in the saved order");
    foreach ($pages as $label => $page) {
        $want = implode(' ', array_diff(explode(' ', $expected), $page[1]));
        // Turned round, the button comes before the payment methods; core has no order for these two.
        $want = $label === 'a page with its elements turned round' ? str_replace('payment button', 'button payment', $want) : $want;
        foreach (['two-column', 'one-column'] as $layout) {
            if ($layout === 'one-column') {
                $want = str_replace('button payment', 'payment button', $want);
            }
            $test->same($sequence($render(ElementorCheckoutRenderer::class, $page[0], $layout)), $want, "order {$number}, {$layout}: {$label}");
        }
        $test->same($sequence($render(DummyCheckoutRenderer::class, $page[0], 'one-column')), $want, "order {$number}, editor preview: {$label}");
    }
}

// The preview always prints the account checkbox; the live page only when the store offers it.
$order = ['basic_info', 'card_b', 'business_details', 'address', 'card_a', 'agree_terms'];
$html = $render(DummyCheckoutRenderer::class, $default);
$account = strpos($html, 'name="allow_create_account"');
$test->check($account > strpos($html, $marks['contact']) && $account < strpos($html, $marks['b']), 'the account checkbox stays with the contact fields');

$test->finish();
