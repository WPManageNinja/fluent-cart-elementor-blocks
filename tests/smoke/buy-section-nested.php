<?php
/**
 * Buy Section as a nested widget: empty, it prints today's section; with widgets inside, core's section root around
 * them, rendered with the section's product. It sits in a Product Gallery, takes any widget, and a section inside
 * another prints nothing. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke buy-section-nested
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductBuySectionWidget;
use FluentCart\App\Services\Renderer\RenderHelper;

FceTest::requireLive('tests/smoke/buy-section-nested.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/buy-section-nested');

if (!method_exists(ElementorIntegration::class, 'canNestBuySection')) {
    $test->check(false, 'ElementorIntegration::canNestBuySection() exists');
    $test->finish();
}
if (!ElementorIntegration::canNestBuySection()) {
    echo "  (skipped: this FluentCart has no RenderHelper::renderWithProduct(), or Elementor has no nested widgets)\n";
    $test->finish();
    exit(0);
}

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$test->check(isset($types['fluentcart_product_buy_section']) && $types['fluentcart_product_buy_section'] instanceof \Elementor\Modules\NestedElements\Base\Widget_Nested_Base, 'Buy Section is a nested widget');

// The section's product, and a different one as the page's.
$section = null;
$page = null;
foreach (\FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(40)->get() as $candidate) {
    $candidate->loadMissing(['detail', 'variants']);
    if (!(new \FluentCart\App\Services\Renderer\ProductRenderer($candidate))->canRenderBuySection()) {
        continue;
    }
    if (!$section) {
        $section = $candidate;
    } elseif (!$page) {
        $page = $candidate;
    }
}
$test->check($section && $page, 'found two products with a buy section');
if (!$section || !$page) {
    $test->finish();
}

global $post;
$post = get_post($page->ID);
setup_postdata($post);

function fceBsWidget(string $type, array $settings = [], string $id = 'fcbsw1', array $elements = []): array
{
    return ['id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => $elements];
}

function fceBsContainer(array $widgets, string $id = 'fcbsc1'): array
{
    return ['id' => $id, 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => $widgets];
}

function fceBsHtml(array $data, bool $flat = false): string
{
    if ($flat) {
        $widget = new ProductBuySectionWidget($data, (new ProductBuySectionWidget())->get_default_args());
    } else {
        $widget = \Elementor\Plugin::$instance->elements_manager->create_element_instance($data);
    }
    ob_start();
    $widget->print_element();

    return (string) ob_get_clean();
}

// Core numbers repeated ids (onetime-2-tab, fct-product-qty-input-3) per render; compare without the number.
function fceBsSameIds(string $html): string
{
    return preg_replace('/-\d+(?=(-tab)?")/', '', $html);
}

// Empty = today's section, saved before (no children) or dropped fresh (one empty container).
foreach ([[], ['source' => 'custom', 'product_id' => $section->ID]] as $settings) {
    $flat = fceBsSameIds(fceBsHtml(fceBsWidget('fluentcart_product_buy_section', $settings), true));
    $test->check(strpos($flat, 'fct_buy_section') !== false, 'the flat section prints core\'s section (' . wp_json_encode($settings) . ')');
    $test->same(fceBsSameIds(fceBsHtml(fceBsWidget('fluentcart_product_buy_section', $settings))), $flat, 'a section saved with no children prints today\'s markup (' . wp_json_encode($settings) . ')');
    $test->same(fceBsSameIds(fceBsHtml(fceBsWidget('fluentcart_product_buy_section', $settings, 'fcbsw1', [fceBsContainer([])]))), $flat, 'a section with an empty container prints today\'s markup (' . wp_json_encode($settings) . ')');
}

// Pro's variation selector assets come with the section, flat or nested, as core's block.
foreach ([true, false] as $flat) {
    $before = did_action('fluent_cart/advanced_variation/enqueue_assets');
    fceBsHtml(fceBsWidget('fluentcart_product_buy_section'), $flat);
    $test->check(did_action('fluent_cart/advanced_variation/enqueue_assets') > $before, ($flat ? 'flat' : 'nested') . ' section fires the advanced-variation asset hook');
}
$before = did_action('fluent_cart/advanced_variation/enqueue_assets');
fceBsHtml(fceBsWidget('fluentcart_product_buy_section', [], 'fcbsw1', [fceBsContainer([fceBsWidget('heading', ['title' => 'Hi'], 'fcbsh')])]));
$test->check(did_action('fluent_cart/advanced_variation/enqueue_assets') > $before, 'a section with widgets fires the advanced-variation asset hook');

// With widgets inside: core's root, the widgets inside it with the section's product.
$seen = [];
$probe = function ($widget) use (&$seen) {
    if ($widget->get_name() === 'fluentcart_product_title') {
        $parent = RenderHelper::parentProduct('buy_section');
        $seen[] = [$parent ? (int) $parent->ID : 0, (int) get_the_ID()];
    }
};
add_action('elementor/widget/before_render_content', $probe);
$html = fceBsHtml(fceBsWidget('fluentcart_product_buy_section', ['source' => 'custom', 'product_id' => $section->ID], 'fcbsw1', [fceBsContainer([fceBsWidget('heading', ['title' => 'Any widget'], 'fcbsh'), fceBsWidget('fluentcart_product_title', [], 'fcbst')])]));
remove_action('elementor/widget/before_render_content', $probe);
$test->check(strpos($html, 'data-fluent-cart-product-pricing-section data-product-id="' . $section->ID . '" class="fct_buy_section"') !== false, 'the root is core\'s section for the section\'s product');
$test->same(substr_count($html, 'data-fluent-cart-product-pricing-section'), 1, 'one section root');
$test->check(strpos($html, 'fct-product-variations') === false && strpos($html, 'fct-product-buttons-wrap') === false, 'no layout of its own once it has widgets');
$test->check((bool) preg_match('#class="fct_buy_section".*Any widget.*fluentcart-product-title">' . preg_quote(esc_html($section->post_title), '#') . '<#s', $html), 'any widget, and Product Title with the section\'s product, inside the root');
$test->same($seen, [[(int) $section->ID, (int) $section->ID]], 'inside the section, parentProduct() and the current post are the section\'s product');
$test->same(RenderHelper::parentProduct('buy_section'), null, 'after the section, parentProduct() is empty again');
$test->same((int) get_the_ID(), (int) $page->ID, 'after the section, the page\'s post is back');

// In a Product Gallery: the section (Current Product) takes the gallery's product; Gallery Controls in it keeps the gallery's.
if (isset($types['fluentcart_gallery_controls'])) {
    $html = fceBsHtml(fceBsWidget('fluentcart_product_gallery', ['source' => 'custom', 'product_id' => $section->ID], 'fcgal', [fceBsContainer([
        fceBsWidget('fluentcart_gallery_content', [], 'fcgc'),
        fceBsWidget('fluentcart_product_buy_section', [], 'fcbsw2', [fceBsContainer([fceBsWidget('fluentcart_gallery_controls', [], 'fcgct')], 'fcbsc2')]),
    ], 'fcgalc')]));
    $test->check(strpos($html, 'data-product-id="' . $section->ID . '" class="fct_buy_section"') !== false, 'in a gallery, a Current Product section is the gallery\'s product');
    $test->check((bool) preg_match('#data-fct-product-gallery.*class="fct_buy_section".*<div class="fct-gallery-thumb-controls#s', $html), 'Gallery Controls in the section prints inside the section, inside the gallery wrapper');
}

// A section in another one prints nothing; core does the same.
$html = fceBsHtml(fceBsWidget('fluentcart_product_buy_section', [], 'fcbsw1', [fceBsContainer([fceBsWidget('fluentcart_product_buy_section', [], 'fcbsw3')])]));
$test->same(substr_count($html, 'class="fct_buy_section"'), 1, 'a Buy Section inside another prints nothing');

// Editor: a slot for the container instead of the children; the widgets preview the section's product.
$editor = \Elementor\Plugin::$instance->editor;
$editor->set_edit_mode(true);
$html = fceBsHtml(fceBsWidget('fluentcart_product_buy_section', [], 'fcbsw1', [fceBsContainer([fceBsWidget('fluentcart_product_title', [], 'fcbst')])]));
$test->check((bool) preg_match('#class="fct_buy_section">\s*<div class="fct-buy-section-elementor-children"></div>#', $html) && strpos($html, 'fluentcart-product-title') === false, 'editor: a section with widgets prints the slot for its container inside the root');
$html = fceBsHtml(fceBsWidget('fluentcart_product_buy_section', [], 'fcbsw1', [fceBsContainer([])]));
$test->check(strpos($html, 'fct-buy-section-elementor-children') !== false && strpos($html, 'fct-product-buttons-wrap') !== false, 'editor: an empty section shows today\'s section and the slot');
$raw = \Elementor\Plugin::$instance->elements_manager->create_element_instance(fceBsWidget('fluentcart_product_buy_section', ['source' => 'custom', 'product_id' => $section->ID], 'fcbsw1', [fceBsContainer([fceBsWidget('fluentcart_product_title', [], 'fcbst')])]))->get_raw_data(true);
$test->check(strpos($raw['elements'][0]['elements'][0]['htmlCache'], esc_html($section->post_title)) !== false, 'editor load: Product Title in the section previews the section\'s product');
$html = fceBsHtml(fceBsWidget('fluentcart_product_buy_section') + ['fctParents' => ['buy_section' => 0, 'current' => 0]]);
$test->check(strpos($html, 'cannot go inside another Buy Section') !== false && strpos($html, 'fct_buy_section') === false, 'editor: a section the editor says is inside another shows a notice only');
$editor->set_edit_mode(false);

wp_reset_postdata();

$test->finish();
