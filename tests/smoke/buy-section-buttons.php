<?php
/**
 * Add to Cart and Buy Now inside a Buy Section: the section's own buttons for its product, so they follow its
 * variation picker, with the widget's text and settings. Outside a section they keep their pinned variant. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke buy-section-buttons
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCart\App\Services\Renderer\ProductRenderer;

FceTest::requireLive('tests/smoke/buy-section-buttons.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/buy-section-buttons');

if (!method_exists(ElementorIntegration::class, 'canNestBuySection') || !ElementorIntegration::canNestBuySection()) {
    echo "  (skipped: no nested Buy Section here)\n";
    $test->finish();
    exit(0);
}

// The section's product (one-time, several variants) and another product whose variant the buttons pin.
$section = null;
$pinned = null;
foreach (\FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(80)->get() as $candidate) {
    $candidate->loadMissing(['detail', 'variants']);
    $onetime = $candidate->variants->where('payment_type', 'onetime');
    if (!$section && $onetime->count() > 1 && (new ProductRenderer($candidate))->canRenderBuySection()) {
        $section = $candidate;
    } elseif (!$pinned && $onetime->count()) {
        $pinned = $candidate;
    }
    if ($section && $pinned) {
        break;
    }
}
$test->check($section && $pinned, 'found a section product and a product to pin');
if (!$section || !$pinned) {
    $test->finish();
}
$pinnedVariant = $pinned->variants->where('payment_type', 'onetime')->first();

function fceBtnSameIds(string $html): string
{
    return preg_replace('/-\d+(?=(-tab)?")/', '', $html);
}

function fceBtnElement(string $type, array $settings, array $extra = []): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcbtn', 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => []] + $extra);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

function fceBtnInSection($product, array $widgets): string
{
    $children = [];
    foreach ($widgets as $n => $widget) {
        $children[] = ['id' => 'fcbtw' . $n, 'elType' => 'widget', 'widgetType' => $widget[0], 'settings' => $widget[1], 'elements' => []];
    }
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fcbts', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_buy_section',
        'settings' => ['source' => 'custom', 'product_id' => $product->ID],
        'elements' => [['id' => 'fcbtc', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => $children]],
    ]);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

function fceCoreButton($product, string $method, array $atts): string
{
    ob_start();
    (new ProductRenderer($product))->{$method}($atts);

    return trim(fceBtnSameIds((string) ob_get_clean()));
}

$pin = ['variant_id' => $pinnedVariant->id];
$html = fceBtnSameIds(fceBtnInSection($section, [
    ['fluent_cart_add_to_cart', $pin + ['text' => 'Put in bag']],
    ['fluent_cart_buy_now', $pin + ['text' => 'Buy it', 'enable_modal_checkout' => 'yes']],
]));
$test->check(strpos($html, fceCoreButton($section, 'renderAddToCartButton', ['add_to_cart_text' => 'Put in bag'])) !== false, 'Add to Cart in a section is the section\'s own button for its product, with the widget\'s text');
$test->check(strpos($html, fceCoreButton($section, 'renderBuyNowButton', ['buy_now_text' => 'Buy it', 'enable_modal_checkout' => true])) !== false, 'Buy Now in a section is the section\'s own button, with the widget\'s text and modal checkout');
$test->check(strpos($html, 'data-cart-id="' . $pinnedVariant->id . '"') === false, 'a pinned variant does not apply in a section');
$test->check((bool) preg_match('#class="fct_buy_section".*data-fluent-cart-add-to-cart-button.*data-fluent-cart-direct-checkout-button#s', $html), 'both print inside the section root');

$html = fceBtnSameIds(fceBtnInSection($section, [['fluent_cart_buy_now', $pin + ['text' => 'Buy it']]]));
$test->check(strpos($html, 'data-enable-modal-checkout') === false || \FluentCart\App\Helpers\Helper::isModalCheckoutEnabled(), 'Buy Now without modal checkout leaves it to the store setting');

// Outside a section: the pinned variant's button, as before.
ob_start();
(new ProductRenderer($pinned, ['default_variation_id' => $pinnedVariant->id]))->renderAddToCartButtonBlock(['variant_ids' => [$pinnedVariant->id], 'text' => 'Put in bag', 'is_shortcode' => true]);
$expected = trim((string) ob_get_clean());
$test->check(strpos(fceBtnElement('fluent_cart_add_to_cart', $pin + ['text' => 'Put in bag']), $expected) !== false, 'Add to Cart outside a section keeps its pinned variant\'s button');
ob_start();
(new ProductRenderer($pinned, ['default_variation_id' => $pinnedVariant->id]))->renderBuyNowButtonBlock(['variant_ids' => [$pinnedVariant->id], 'text' => 'Buy it', 'enable_modal_checkout' => false, 'is_shortcode' => true]);
$expected = trim((string) ob_get_clean());
$test->check(strpos(fceBtnElement('fluent_cart_buy_now', $pin + ['text' => 'Buy it', 'enable_modal_checkout' => '']), $expected) !== false, 'Buy Now outside a section keeps its pinned variant\'s button');

// The widgets' styles reach the section's buttons too; unset, the original look shows.
$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
foreach (['fluent_cart_add_to_cart' => '.fluent-cart-add-to-cart-button', 'fluent_cart_buy_now' => '.fluent-cart-direct-checkout-button'] as $type => $class) {
    $control = function ($id) use ($types, $type) {
        return (array) $types[$type]->get_controls($id);
    };
    $color = wp_json_encode($control('button_text_color')['selectors'] ?? []);
    $test->check(strpos($color, '.wp-block-button__link') !== false && strpos($color, $class) !== false, "{$type}: Text Color reaches the pinned button and the section's button");
    $test->check(strpos(wp_json_encode($control('button_background_color')['selectors'] ?? []), $class) !== false, "{$type}: Background reaches the section's button");
    $test->same((string) ($control('button_text_color')['default'] ?? ''), '', "{$type}: no colour of its own");
}

// Editor: rendered alone, the editor script says it sits in a section and which product that shows.
$editor = \Elementor\Plugin::$instance->editor;
$editor->set_edit_mode(true);
$html = fceBtnElement('fluent_cart_add_to_cart', $pin + ['text' => 'Put in bag'], ['fctParents' => ['buy_section' => $section->ID, 'current' => $section->ID]]);
$test->check(strpos($html, 'data-product-id="' . $section->ID . '" class="fluent-cart-add-to-cart-button') !== false, 'editor re-render in a section: Add to Cart previews the section\'s button');
$html = fceBtnElement('fluent_cart_buy_now', $pin + ['text' => 'Buy it'], ['fctParents' => ['product_gallery' => $section->ID, 'current' => $section->ID]]);
$test->check(strpos($html, 'data-cart-id="' . $pinnedVariant->id . '"') !== false, 'editor re-render outside a section (in a gallery): Buy Now keeps its pinned variant');
$editor->set_edit_mode(false);

$test->finish();
