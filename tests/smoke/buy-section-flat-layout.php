<?php
/**
 * The flat Buy Section (Flexbox Container off, or a core without nested Buy Section) keeps a layout saved by the
 * nested one: its widgets print inside core's section root, not the default section. Empty, it prints today's
 * section. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke buy-section-flat-layout
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductBuySectionWidget;

FceTest::requireLive('tests/smoke/buy-section-flat-layout.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/buy-section-flat-layout');

function fceFlatWidget(string $type, array $settings = [], string $id = 'fcflw1', array $elements = []): array
{
    return ['id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => $elements];
}

function fceFlatContainer(array $widgets, string $type = 'container', string $id = 'fcflc1'): array
{
    return ['id' => $id, 'elType' => $type, 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => $widgets];
}

function fceFlatHtml(array $settings, ?array $elements = null): string
{
    $data = fceFlatWidget('fluentcart_product_buy_section', $settings);
    if ($elements === null) {
        unset($data['elements']);
    } else {
        $data['elements'] = $elements;
    }
    $widget = new ProductBuySectionWidget($data, (new ProductBuySectionWidget())->get_default_args());
    ob_start();
    $widget->print_element();

    // Core numbers repeated ids (onetime-2-tab, fct-product-qty-input-3) per render; compare without the number.
    return preg_replace('/-\d+(?=(-tab)?")/', '', (string) ob_get_clean());
}

// A product whose section prints.
$section = null;
foreach (\FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(40)->get() as $candidate) {
    if (strpos(fceFlatHtml(['source' => 'custom', 'product_id' => $candidate->ID]), 'class="fct_buy_section"') !== false) {
        $section = $candidate;
        break;
    }
}
$test->check((bool) $section, 'found a product with a buy section');
if (!$section) {
    $test->finish();
}
$settings = ['source' => 'custom', 'product_id' => $section->ID];

// Without core's parent product (older core) Product Title shows the current post.
global $post;
$post = get_post($section->ID);
setup_postdata($post);
$default = fceFlatHtml($settings);

// Empty: today's section, whether saved with no children or one empty container.
$test->same(fceFlatHtml($settings, []), $default, 'no children prints today\'s section');
$test->same(fceFlatHtml($settings, [fceFlatContainer([])]), $default, 'an empty container prints today\'s section');
$test->same(fceFlatHtml($settings, [fceFlatContainer([], 'fce-no-such-type')]), $default, 'an empty unregistered container prints today\'s section');

// A saved layout: its widgets in order inside core's root; with Flexbox Container off the container type is missing.
$hasTitleProduct = method_exists('\FluentCart\App\Services\Renderer\RenderHelper', 'renderWithProduct');
foreach (['container', 'fce-no-such-type'] as $type) {
    $html = fceFlatHtml($settings, [fceFlatContainer([fceFlatWidget('heading', ['title' => 'Any widget'], 'fcflh'), fceFlatWidget('fluentcart_product_title', [], 'fcflt')], $type)]);
    $test->check(strpos($html, 'data-fluent-cart-product-pricing-section data-product-id="' . $section->ID . '" class="fct_buy_section"') !== false, "{$type}: the root is core's section for the section's product");
    $test->same(substr_count($html, 'data-fluent-cart-product-pricing-section'), 1, "{$type}: one section root");
    $test->check(strpos($html, 'fct-product-buttons-wrap') === false, "{$type}: not the default section");
    $test->check((bool) preg_match('#class="fct_buy_section".*Any widget.*fluentcart-product-title"#s', $html), "{$type}: the saved widgets print in order inside the root");
    if ($hasTitleProduct) {
        $test->check(strpos($html, 'fluentcart-product-title">' . esc_html($section->post_title) . '<') !== false, "{$type}: Product Title shows the section's product");
    }
}

wp_reset_postdata();

$test->finish();
