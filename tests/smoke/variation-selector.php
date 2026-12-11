<?php
/**
 * Variation Selector widget: core's picker inside a Buy Section, for the section's product, with core's part
 * colours and sizes on its root. Nothing outside a section on the storefront; a notice and a preview in the editor.
 * Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke variation-selector
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCart\App\Services\Renderer\ProductRenderer;

FceTest::requireLive('tests/smoke/variation-selector.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/variation-selector');

if (!method_exists(ElementorIntegration::class, 'canNestBuySection') || !ElementorIntegration::canNestBuySection()) {
    echo "  (skipped: no nested Buy Section here)\n";
    $test->finish();
    exit(0);
}

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$test->check(isset($types['fluentcart_variation_selector']), 'Variation Selector is registered');
if (!isset($types['fluentcart_variation_selector'])) {
    $test->finish();
}

// Two products with a picker: the section's, and another as the page's.
$found = [];
foreach (\FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(60)->get() as $candidate) {
    $candidate->loadMissing(['detail', 'variants']);
    ob_start();
    (new ProductRenderer($candidate))->renderVariationDisplay();
    if (strpos((string) ob_get_clean(), 'data-fluent-cart-product-variant') !== false || $candidate->detail->variation_type === 'advanced_variations') {
        $found[] = $candidate;
    }
    if (count($found) === 2) {
        break;
    }
}
$test->check(count($found) === 2, 'found two products with variations');
if (count($found) < 2) {
    $test->finish();
}
list($product, $page) = $found;

$GLOBALS['post'] = get_post($page->ID);
setup_postdata($GLOBALS['post']);

function fceVsHtml($product, array $settings): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fcvs1', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_buy_section',
        'settings' => ['source' => 'custom', 'product_id' => $product->ID],
        'elements' => [['id' => 'fcvsc', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => [
            ['id' => 'fcvsw', 'elType' => 'widget', 'widgetType' => 'fluentcart_variation_selector', 'settings' => $settings, 'elements' => []],
        ]]],
    ]);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

function fceVsRoot(string $html): string
{
    return preg_match('#<div class="fct-product-variations-block"[^>]*>#', $html, $m) ? $m[0] : '';
}

$html = fceVsHtml($product, []);
$root = fceVsRoot($html);
$test->check($root === '<div class="fct-product-variations-block" data-product-id="' . $product->ID . '">', 'in a Buy Section: core\'s root for the section\'s product, no style without settings');
$test->check((bool) preg_match('#class="fct_buy_section".*fct-product-variations-block.*(data-fluent-cart-product-variant|fct-attribute-selector|fct-advanced)#s', $html), 'the picker prints inside the section root');

// With the picker, an Add to Cart with no variant of its own is the section's button for its starting variant.
$element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
    'id' => 'fcvs3', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_buy_section',
    'settings' => ['source' => 'custom', 'product_id' => $product->ID],
    'elements' => [['id' => 'fcvsc3', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => [
        ['id' => 'fcvsw3', 'elType' => 'widget', 'widgetType' => 'fluentcart_variation_selector', 'settings' => [], 'elements' => []],
        ['id' => 'fcvsb3', 'elType' => 'widget', 'widgetType' => 'fluent_cart_add_to_cart', 'settings' => ['variant_id' => '', 'text' => 'Add'], 'elements' => []],
    ]]],
]);
ob_start();
$element->print_element();
$html = preg_replace('/-\d+(?=(-tab)?")/', '', (string) ob_get_clean());
ob_start();
(new ProductRenderer($product))->renderAddToCartButton(['add_to_cart_text' => 'Add']);
$button = trim(preg_replace('/-\d+(?=(-tab)?")/', '', (string) ob_get_clean()));
$test->check($button !== '' && strpos($html, $button) !== false, 'picker + Add to Cart without a variant: the section\'s button for its starting variant');
$test->check((bool) preg_match('#class="fct_buy_section".*fct-product-variations-block.*data-fluent-cart-add-to-cart-button#s', $html), 'the picker and the button share the section root, so a pick changes the button');

$before = did_action('fluent_cart/advanced_variation/enqueue_assets');
$root = fceVsRoot(fceVsHtml($product, [
    'button_color'          => '#1f1d1a',
    'button_bg_color'       => 'rgba(250, 248, 245, 0.9)',
    'selected_bg_color'     => 'var(--e-global-color-primary)',
    'selected_border_color' => 'red;}body{x:y',
    'label_color'           => '#8a8379',
    'button_font_size'      => ['unit' => 'px', 'size' => 14],
    'label_font_size'       => ['unit' => 'em', 'size' => '0.75'],
]));
$test->check(did_action('fluent_cart/advanced_variation/enqueue_assets') > $before, 'it fires the advanced-variation asset hook');
foreach ([
    '--fct-vb-button-color:#1f1d1a;',
    '--fct-vb-button-size:14px;',
    '--fct-vb-button-bg-color:rgba(250, 248, 245, 0.9);',
    '--fct-vb-selected-bg-color:var(--e-global-color-primary);',
    '--fct-vb-label-color:#8a8379;',
    '--fct-vb-label-size:0.75em;',
] as $var) {
    $test->check(strpos($root, $var) !== false, "part style {$var} is on the root's style attribute");
}
$test->check(strpos($root, 'selected-border') === false && strpos($root, 'body{') === false, 'a value that is not a colour is dropped');

foreach (array_keys($types['fluentcart_variation_selector']->get_controls()) as $id) {
    if (preg_match('/_color$/', $id)) {
        $test->same((string) ($types['fluentcart_variation_selector']->get_controls($id)['default'] ?? ''), '', "{$id} has no colour of its own");
    }
}

// Outside a Buy Section: nothing on the storefront; a notice and a preview in the editor.
$alone = function (array $extra = []) {
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcvs2', 'elType' => 'widget', 'widgetType' => 'fluentcart_variation_selector', 'settings' => [], 'elements' => []] + $extra);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
};
$html = $alone();
$test->check(strpos($html, 'fct-product-variations-block') === false && strpos($html, 'fluent-cart-placeholder') === false, 'outside a Buy Section it prints nothing on the storefront');
$editor = \Elementor\Plugin::$instance->editor;
$editor->set_edit_mode(true);
$html = $alone();
$test->check(strpos($html, 'fct-buy-section-child-notice') !== false && strpos($html, 'data-product-id="' . $page->ID . '"') !== false, 'editor, alone: the notice and a preview of the page\'s product');
$html = $alone(['fctParents' => ['buy_section' => $product->ID, 'current' => $product->ID]]);
$test->check(strpos($html, 'fct-product-variations-block" data-product-id="' . $product->ID . '"') !== false, 'editor re-render: it previews the product the editor sends for its section');
$editor->set_edit_mode(false);

wp_reset_postdata();

$test->finish();
