<?php
/**
 * Gallery Controls in a Product Gallery: its settings reach core's thumbnail strip (orientation, scrollable,
 * max thumbnails, variation-only thumbnails), its styles set core's variables, and it prints nothing outside a
 * gallery. Several Contents and Controls share one gallery. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke gallery-controls
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCart\App\Services\Renderer\ProductRenderer;

FceTest::requireLive('tests/smoke/gallery-controls.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/gallery-controls');

if (!ElementorIntegration::canNestGallery()) {
    echo "  (skipped: this FluentCart has no RenderHelper::renderWithProduct(), or Elementor has no nested widgets)\n";
    $test->finish();
    exit(0);
}

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$test->check(isset($types['fluentcart_gallery_controls']), 'Gallery Controls is registered');
if (!isset($types['fluentcart_gallery_controls'])) {
    $test->finish();
}

// A product with several thumbnails, and one with variations that have their own images.
$many = null;
$variable = null;
foreach (\FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(60)->get() as $candidate) {
    $candidate->loadMissing(['detail', 'variants']);
    ob_start();
    (new ProductRenderer($candidate))->renderGalleryThumbControls(null, '', 'by-variants');
    $strip = (string) ob_get_clean();
    if (!$many && substr_count($strip, 'fct-gallery-thumb-control-button') >= 3) {
        $many = $candidate;
    }
    if (!$variable && strpos($strip, 'data-thumbnail-mode="by-variants"') !== false) {
        $variable = $candidate;
    }
}
$test->check((bool) $many, 'found a product with three or more thumbnails' . ($many ? " ({$many->ID})" : ''));
$test->check((bool) $variable, 'found a product with variation images' . ($variable ? " ({$variable->ID})" : ''));
if (!$many || !$variable) {
    $test->finish();
}

function fceControlsGallery($product, array $children): string
{
    $widgets = [];
    foreach ($children as $n => $child) {
        $widgets[] = ['id' => 'fcgw' . $n, 'elType' => 'widget', 'widgetType' => $child[0], 'settings' => $child[1] ?? [], 'elements' => []];
    }
    $widget = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fcgal2', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_gallery',
        'settings' => ['source' => 'custom', 'product_id' => $product->ID],
        'elements' => [['id' => 'fcgalc2', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => $widgets]],
    ]);
    ob_start();
    $widget->print_element();

    return (string) ob_get_clean();
}

function fceStripRoot(string $html): string
{
    return preg_match('#<div class="fct-gallery-thumb-controls[^>]*>#s', $html, $m) ? $m[0] : '';
}

$root = fceStripRoot(fceControlsGallery($many, [['fluentcart_gallery_controls']]));
$test->check($root !== '', 'Gallery Controls prints the thumbnail strip in the gallery');
$test->check(strpos($root, 'is-vertical') === false && strpos($root, 'data-scrollable-thumbs="no"') !== false, 'by default: horizontal, not scrollable');
$test->check(strpos($root, 'data-thumbnail-mode') === false, 'by default: all images');

$root = fceStripRoot(fceControlsGallery($many, [['fluentcart_gallery_controls', ['orientation' => 'vertical', 'scrollable_thumbs' => 'yes']]]));
$test->check(strpos($root, 'class="fct-gallery-thumb-controls is-vertical"') !== false, 'Vertical adds is-vertical');
$test->check(strpos($root, 'data-scrollable-thumbs="yes"') !== false, 'Scrollable Thumbnails reaches the strip');

$root = fceStripRoot(fceControlsGallery($many, [['fluentcart_gallery_controls', ['orientation' => '" onmouseover="x', 'scrollable_thumbs' => 'maybe']]]));
$test->check(strpos($root, 'is-vertical') === false && strpos($root, 'onmouseover') === false && strpos($root, 'data-scrollable-thumbs="no"') !== false, 'unknown values fall back to horizontal and not scrollable');

$html = fceControlsGallery($many, [['fluentcart_gallery_controls', ['max_thumbnails' => 1]]]);
$test->check(strpos($html, 'fct-gallery-see-more-button') !== false, 'Max Thumbnails shows the See More button past the limit');
$html = fceControlsGallery($many, [['fluentcart_gallery_controls']]);
$test->check(strpos($html, 'fct-gallery-see-more-button') === false, 'no limit, no See More button');

$root = fceStripRoot(fceControlsGallery($variable, [['fluentcart_gallery_controls', ['thumbnails' => 'by-variants']]]));
$test->check(strpos($root, 'data-thumbnail-mode="by-variants"') !== false, 'Selected variation only reaches the strip');
$root = fceStripRoot(fceControlsGallery($variable, [['fluentcart_gallery_controls', ['thumbnails' => 'other']]]));
$test->check(strpos($root, 'data-thumbnail-mode') === false, 'an unknown Thumbnails value shows all images');

// Several parts in one gallery: one wrapper, every part inside it.
$html = fceControlsGallery($many, [['fluentcart_gallery_content'], ['fluentcart_gallery_controls'], ['fluentcart_gallery_content', ['enable_image_zoom' => '']], ['fluentcart_gallery_controls', ['orientation' => 'vertical']]]);
$test->same(substr_count($html, 'data-fct-product-gallery'), 1, 'two Contents and two Controls share one gallery wrapper');
$test->same(substr_count($html, 'class="fct-product-gallery-thumb'), 2, 'both Contents print');
$test->same(substr_count($html, '<div class="fct-gallery-thumb-controls'), 2, 'both Controls print');

// Outside a gallery, on the storefront: nothing.
$element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcgw9', 'elType' => 'widget', 'widgetType' => 'fluentcart_gallery_controls', 'settings' => [], 'elements' => []]);
$GLOBALS['post'] = get_post($many->ID);
setup_postdata($GLOBALS['post']);
ob_start();
$element->print_element();
$html = (string) ob_get_clean();
wp_reset_postdata();
$test->check(strpos($html, 'fct-gallery-thumb-controls') === false && strpos($html, 'fluent-cart-placeholder') === false, 'Gallery Controls outside a gallery prints nothing on the storefront');

// Editor: the strip previews the gallery's product, on load and when it re-renders alone, not the page's.
$variable->loadMissing(['detail', 'variants']);
ob_start();
(new ProductRenderer($variable))->renderGalleryThumbControls(null, 'data-scrollable-thumbs="no"', 'all');
$expected = trim((string) ob_get_clean());
$pageProduct = \FluentCart\App\Models\Product::query()->where('post_status', 'publish')->where('ID', '!=', $variable->ID)->orderBy('ID', 'DESC')->first();
$editor = \Elementor\Plugin::$instance->editor;
$editor->set_edit_mode(true);
$GLOBALS['post'] = get_post($pageProduct->ID);
setup_postdata($GLOBALS['post']);
$gallery = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
    'id' => 'fcgal3', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_gallery',
    'settings' => ['source' => 'custom', 'product_id' => $variable->ID],
    'elements' => [['id' => 'fcgalc3', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => [['id' => 'fcgw10', 'elType' => 'widget', 'widgetType' => 'fluentcart_gallery_controls', 'settings' => [], 'elements' => []]]]],
]);
$raw = $gallery->get_raw_data(true);
$test->check(strpos($raw['elements'][0]['elements'][0]['htmlCache'], $expected) !== false, 'editor load: Gallery Controls previews the gallery\'s custom product');
$element = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcgw11', 'elType' => 'widget', 'widgetType' => 'fluentcart_gallery_controls', 'settings' => [], 'elements' => [], 'fctParents' => ['product_gallery' => $variable->ID, 'current' => $variable->ID]]);
ob_start();
$element->print_element();
$test->check(strpos((string) ob_get_clean(), $expected) !== false, 'editor re-render: Gallery Controls previews the product the editor sends for its gallery');
$editor->set_edit_mode(false);
wp_reset_postdata();

// Style controls write core's variables onto the strip; colours default to none, so the store's show.
$controls = $types['fluentcart_gallery_controls'];
$selectors = function ($id) use ($controls) {
    $control = $controls->get_controls($id);
    return $control ? wp_json_encode($control['selectors'] ?? []) : '';
};
foreach ([
    'controls_thumb_size'          => '--fct-gallery-thumb-size',
    'controls_gap'                 => 'gap:',
    'controls_border_radius'       => '--fct-container-radius',
    'controls_border_color'        => '--fct-single-product-border-color',
    'controls_active_border_color' => '--fct-single-product-active-border-color',
] as $id => $property) {
    $test->check(strpos($selectors($id), '.fct-gallery-thumb-controls') !== false && strpos($selectors($id), $property) !== false, "{$id} sets {$property} on the strip");
}
foreach (['controls_border_color', 'controls_active_border_color'] as $id) {
    $test->same((string) ($controls->get_controls($id)['default'] ?? ''), '', "{$id} has no colour of its own");
}

$test->finish();
