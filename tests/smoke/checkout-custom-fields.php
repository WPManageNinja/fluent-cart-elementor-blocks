<?php
/**
 * The Checkout widget prints the store's custom checkout fields once, in the store's saved card order.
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
    'business' => 'name="custom_fields[qa_business]"',
    'a'        => 'name="custom_fields[qa_a]"',
    'b'        => 'name="custom_fields[qa_b]"',
    'loose'    => 'name="custom_fields[qa_loose]"',
    'payment'  => 'fct_checkout_payment_methods',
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

$hidden = $default;
$hidden[0]['element_visibility'] = '';
$cards = ['basic_info', 'business_details', 'address', 'card_a', 'card_b', 'agree_terms'];
$cases = [
    'cards after the address'                 => [$cards, $default, 'name contact address a b business loose payment button'],
    'a card between name and address'         => [['basic_info', 'card_b', 'business_details', 'address', 'card_a', 'agree_terms'], $default, 'name contact b address a business loose payment button'],
    'a card before every built-in card'       => [['card_a', 'basic_info', 'business_details', 'address', 'card_b', 'agree_terms'], $default, 'a name contact address b business loose payment button'],
    'a card after the business details'       => [['basic_info', 'business_details', 'card_a', 'address', 'card_b', 'agree_terms'], $default, 'name contact a address b business loose payment button'],
    'the page has no address element'         => [$cards, $without(['address_fields']), 'name contact a b business loose payment button'],
    'the name element is hidden'              => [$cards, $hidden, 'address a b business contact loose payment button'],
    'the page has no payment element'         => [$cards, $without(['payment_methods']), 'name contact address a b business loose button'],
    'a widget saved without business details' => [$cards, $without(['business_details']), 'name contact address a b business loose payment button'],
    'the name element is on the page twice'   => [$cards, array_merge([$default[0]], $default), 'name contact name address a b business loose payment button'],
    'one column'                              => [$cards, $default, 'name contact address a b business loose payment button', 'one-column'],
];
foreach ($cases as $label => $case) {
    $order = $case[0];
    $layout = $case[3] ?? 'two-column';
    $test->same($sequence($render(ElementorCheckoutRenderer::class, $case[1], $layout)), $case[2], $label);
    $test->same($sequence($render(DummyCheckoutRenderer::class, $case[1], $layout)), $case[2], $label . ' (editor preview)');
}

// The preview always prints the account checkbox; the live page only when the store offers it.
$order = ['basic_info', 'card_b', 'business_details', 'address', 'card_a', 'agree_terms'];
$html = $render(DummyCheckoutRenderer::class, $default);
$account = strpos($html, 'name="allow_create_account"');
$test->check($account > strpos($html, $marks['contact']) && $account < strpos($html, $marks['b']), 'the account checkbox stays with the contact fields');

$test->finish();
