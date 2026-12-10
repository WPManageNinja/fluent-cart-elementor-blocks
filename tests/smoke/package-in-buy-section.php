<?php
/**
 * Product Package Description widget, as core's Package Description block. Inside a Buy Section: the section's
 * product. Standalone: as before, or pinned to a variant of its product, whose package shows on load. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke package-in-buy-section
 */

require __DIR__ . '/../lib/assert.php';

use FluentCart\App\Services\Renderer\PackageDescriptionRenderer;
use FluentCart\App\Services\Renderer\ProductRenderer;

FceTest::requireLive('tests/smoke/package-in-buy-section.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/package-in-buy-section');

// Two products with several packaged variants: one pinned, one the section's.
$product = null;
$section = null;
foreach (\FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(300)->get() as $candidate) {
    $candidate->loadMissing(['detail', 'variants']);
    $packaged = $candidate->variants->filter(function ($variant) {
        return $variant->fulfillment_type === 'physical' && !empty(($variant->other_info ?: [])['package_slug']);
    });
    if ($packaged->count() < 2) {
        continue;
    }
    if (!$product) {
        $product = $candidate;
    } elseif (!$section && (new ProductRenderer($candidate))->canRenderBuySection()) {
        $section = $candidate;
        break;
    }
}
$test->check($product && $section, 'found two products with several packaged variants');
if (!$product || !$section) {
    $test->finish();
}

$start = ProductRenderer::startingVariant($product);
$pin = $product->variants->first(function ($variant) use ($start) {
    return $variant->id != $start->id;
});

function fcePkgElement(array $settings, array $extra = []): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcpkg', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_package_description', 'settings' => $settings, 'elements' => []] + $extra);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

function fcePkgInSection($product, array $settings): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fcpkgs', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_buy_section',
        'settings' => ['source' => 'custom', 'product_id' => $product->ID],
        'elements' => [['id' => 'fcpkgc', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => [
            ['id' => 'fcpkgw', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_package_description', 'settings' => $settings, 'elements' => []],
        ]]],
    ]);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

function fceCorePkg($product, $start = null, array $show = [true, true, true, true]): string
{
    ob_start();
    (new PackageDescriptionRenderer($product))->renderPackageDescription('', $show[0], $show[1], $show[2], $show[3], null, $start);

    return (string) ob_get_clean();
}

// Standalone without a variant: the markup saved widgets always had (the old ProductRenderer shim).
$base = ['source' => 'custom', 'product_id' => $product->ID];
ob_start();
(new ProductRenderer($product))->renderPackageDescription('', true, false, true, true);
$before = '<div class="fluentcart-product-package-description" data-product-id="' . $product->ID . '">' . ob_get_clean() . '</div>';
$html = fcePkgElement($base + ['show_dimensions' => '']);
$test->check(strpos($html, $before) !== false, 'standalone, no variant: the same markup as before');
$test->check(strpos($html, fceCorePkg($product, null, [true, false, true, true])) !== false, 'the toggles reach core\'s renderer');

// Pinned: every variant's package, the pinned one shown, marked so page load leaves it.
$html = fcePkgElement($base + ['variant_id' => (string) $pin->id]);
$test->check(strpos($html, '<div class="fluentcart-product-package-description" data-product-id="' . $product->ID . '" data-fct-pinned-variant="' . $pin->id . '">' . fceCorePkg($product, $pin) . '</div>') !== false, 'pinned: the pinned variant\'s package shows, marked as pinned');
$test->check((bool) preg_match('#class="fct-package-description fluent-cart-product-variation-content" data-fluent-cart-package-description data-product-id="' . $product->ID . '" data-variation-id="' . $pin->id . '"#', $html), 'pinned: that variant\'s package is the one not hidden');

$html = fcePkgElement($base + ['variant_id' => (string) $section->variants->first()->id]);
$test->check(strpos($html, 'data-fct-pinned-variant') === false && strpos($html, fceCorePkg($product)) !== false, 'a variant of another product is ignored');

$html = fcePkgInSection($section, $base + ['variant_id' => (string) $pin->id]);
$test->check(strpos($html, fceCorePkg($section)) !== false, 'in a Buy Section: the section\'s product');
$test->check(strpos($html, 'data-fct-pinned-variant') === false && strpos($html, 'data-product-id="' . $product->ID . '"') === false, 'in a Buy Section the widget\'s own product and variant do not apply');
$test->check((bool) preg_match('#class="fct_buy_section".*data-fluent-cart-package-description#s', $html), 'it prints inside the section root');

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$control = (array) $types['fluentcart_product_package_description']->get_controls('variant_id');
$test->same([$control['type'] ?? '', $control['condition'] ?? []], ['fluent_product_variation_select', ['source' => 'custom']], 'a variation picker for a picked product');

$editor = \Elementor\Plugin::$instance->editor;
$editor->set_edit_mode(true);
$html = fcePkgElement($base + ['variant_id' => (string) $pin->id], ['fctParents' => ['buy_section' => $section->ID, 'current' => $section->ID]]);
$test->check(strpos($html, fceCorePkg($section)) !== false, 'editor re-render in a section: the section\'s product');
$html = fcePkgElement($base + ['variant_id' => (string) $pin->id], ['fctParents' => ['product_gallery' => $section->ID, 'current' => $section->ID]]);
$test->check(strpos($html, 'data-fct-pinned-variant="' . $pin->id . '"') !== false, 'editor re-render outside a section: its pinned variant');
$editor->set_edit_mode(false);

$test->finish();
