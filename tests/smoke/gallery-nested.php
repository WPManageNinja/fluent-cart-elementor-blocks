<?php
/**
 * Product Gallery as a nested widget: with nothing inside it prints today's gallery; with widgets inside, core's
 * gallery wrapper around them, rendered with the gallery's product. Gallery Content prints the main image there,
 * and nothing outside a gallery. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke gallery-nested
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\ProductGalleryWidget;
use FluentCart\App\Services\Renderer\RenderHelper;

FceTest::requireLive('tests/smoke/gallery-nested.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/gallery-nested');

if (!method_exists(ElementorIntegration::class, 'canNestGallery')) {
    $test->check(false, 'ElementorIntegration::canNestGallery() exists');
    $test->finish();
}

if (!ElementorIntegration::canNestGallery()) {
    echo "  (skipped: this FluentCart has no RenderHelper::renderWithProduct(), or Elementor has no nested widgets)\n";
    $test->finish();
    exit(0);
}

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$test->check(isset($types['fluentcart_product_gallery']) && $types['fluentcart_product_gallery'] instanceof \Elementor\Modules\NestedElements\Base\Widget_Nested_Base, 'Product Gallery is a nested widget');
$test->check(isset($types['fluentcart_gallery_content']), 'Gallery Content is registered');

$products = \FluentCart\App\Models\Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(2)->get();
$current = $products[0];
$other = $products[1];

global $post;
$post = get_post($current->ID);
setup_postdata($post);

function fceGalleryHtml(array $settings, array $elements, array $flat = null): string
{
    $data = ['id' => 'fcgal1', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_gallery', 'settings' => $settings, 'elements' => $elements];
    if ($flat !== null) {
        $widget = new ProductGalleryWidget($data, (new ProductGalleryWidget())->get_default_args());
    } else {
        $widget = \Elementor\Plugin::$instance->elements_manager->create_element_instance($data);
    }
    ob_start();
    $widget->print_element();

    return (string) ob_get_clean();
}

function fceContainer(array $widgets): array
{
    return ['id' => 'fcgalc', 'elType' => 'container', 'isLocked' => true, 'settings' => ['content_width' => 'full'], 'elements' => $widgets];
}

function fceChild(string $type, array $settings = [], string $id = 'fcgch1'): array
{
    return ['id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => []];
}

function fceElementHtml(array $data): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance($data);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

// Empty = today's gallery, saved before (no children) or dropped fresh (one empty container).
foreach ([[], ['thumb_position' => 'left', 'thumbnails' => 'by-variants', 'enable_image_zoom' => '']] as $settings) {
    $flat = fceGalleryHtml($settings, [], []);
    $test->same(fceGalleryHtml($settings, []), $flat, 'a gallery saved with no children prints today\'s markup (' . wp_json_encode($settings) . ')');
    $test->same(fceGalleryHtml($settings, [fceContainer([])]), $flat, 'a gallery with an empty container prints today\'s markup (' . wp_json_encode($settings) . ')');
}

// With widgets inside: core's wrapper, no layout of its own, the children with the gallery's product.
$seen = [];
$probe = function ($widget) use (&$seen) {
    if ($widget->get_name() === 'fluentcart_gallery_content') {
        $parent = RenderHelper::parentProduct('product_gallery');
        $seen[] = [$parent ? (int) $parent->ID : 0, (int) get_the_ID()];
    }
};
add_action('elementor/widget/before_render_content', $probe);
$html = fceGalleryHtml(['source' => 'custom', 'product_id' => $other->ID, 'thumb_position' => 'left'], [fceContainer([fceChild('fluentcart_gallery_content')])]);
remove_action('elementor/widget/before_render_content', $probe);

$test->check(strpos($html, 'data-product-id="' . $other->ID . '"') !== false, 'the wrapper is for the gallery\'s own product');
$test->check(strpos($html, 'thumb-pos-') === false, 'the gallery\'s Thumbnail Position does not apply once it has widgets');
$test->check(strpos($html, 'data-all-gallery-images=') !== false && strpos($html, 'data-variant-first-media-map=') !== false, 'the wrapper carries the gallery data a layout without a strip needs');
$test->same(substr_count($html, 'data-fct-product-gallery'), 1, 'one gallery wrapper');
$test->check((bool) preg_match('#data-fct-product-gallery.*class="fct-product-gallery-thumb"#s', $html), 'Gallery Content prints the main image inside the wrapper');
$test->check(strpos($html, 'aria-label="' . esc_attr($other->post_title . ' gallery') . '"') !== false, 'Gallery Content shows the gallery\'s product, not the page\'s');
$test->same($seen, [[(int) $other->ID, (int) $other->ID]], 'inside the gallery, parentProduct() and the current post are the gallery\'s product');
$test->same(RenderHelper::parentProduct('product_gallery'), null, 'after the gallery, parentProduct() is empty again');
$test->same((int) get_the_ID(), (int) $current->ID, 'after the gallery, the page\'s post is back');

$html = fceGalleryHtml([], [fceContainer([fceChild('fluentcart_gallery_content', ['enable_image_zoom' => ''])])]);
$test->check((bool) preg_match('#<div class="fct-product-gallery-thumb"[^>]*data-enable-zoom="no"#', $html), 'zoom off reaches Gallery Content\'s own root');
$test->check(!preg_match('#data-fct-product-gallery[^>]*data-enable-zoom#', $html), 'and not the gallery wrapper');
$html = fceGalleryHtml([], [fceContainer([fceChild('fluentcart_gallery_content')])]);
$test->check(strpos($html, 'data-enable-zoom') === false, 'zoom on by default adds no attribute');

// Outside a gallery, on the storefront: nothing.
$html = fceElementHtml(fceChild('fluentcart_gallery_content'));
$test->check(strpos($html, 'fct-product-gallery-thumb') === false && strpos($html, 'fluent-cart-placeholder') === false, 'Gallery Content outside a gallery prints nothing on the storefront');

// Style controls write core's variables onto the image box.
$content = $types['fluentcart_gallery_content'];
$selectors = function ($widget, $id) {
    $control = $widget->get_controls($id);
    return $control ? wp_json_encode($control['selectors'] ?? []) : '';
};
$test->check(strpos($selectors($content, 'content_border_radius'), '--fct-container-radius') !== false, 'Border Radius sets --fct-container-radius');
$test->check(strpos($selectors($content, 'content_border_width'), 'border-width') !== false, 'Border Width sets border-width');
$test->check(strpos($selectors($content, 'content_border_color'), '--fct-single-product-border-color') !== false, 'Border Colour sets --fct-single-product-border-color');
$test->check(strpos($selectors($content, 'content_background'), 'background-color') !== false, 'Background sets background-color');
$test->check(strpos($selectors($content, 'container_fill'), '--flex-grow: var(--container-widget-flex-grow)') !== false && ($content->get_controls('container_fill')['default'] ?? '') === 'yes', 'Gallery Content fills a row container, as Elementor\'s Video widget');
foreach (['content_border_color', 'content_background'] as $id) {
    $test->same((string) ($content->get_controls($id)['default'] ?? ''), '', "{$id} has no colour of its own, so the store's colour shows");
}

// The flat gallery (no Flexbox Container) skips a saved layout whose element type is missing; the editor fails on it.
$flatWidget = function (array $elements) {
    return new ProductGalleryWidget(['id' => 'fcgal2', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_gallery', 'settings' => [], 'elements' => $elements], (new ProductGalleryWidget())->get_default_args());
};
$missing = fceContainer([fceChild('fluentcart_gallery_content')]);
$missing['elType'] = 'fce-no-such-type';
$test->same(count($flatWidget([$missing])->get_raw_data()['elements']), 0, 'flat gallery: a saved layout of a missing element type is skipped');
$test->same(count($flatWidget([fceContainer([fceChild('fluentcart_gallery_content')])])->get_raw_data()['elements']), 1, 'flat gallery: a saved layout of a registered type is kept');

// The editor attaches the gallery's container itself, so the gallery prints a slot for it and not the children.
$editor = \Elementor\Plugin::$instance->editor;
$editor->set_edit_mode(true);
$html = fceGalleryHtml([], [fceContainer([fceChild('fluentcart_gallery_content')])]);
$test->check(strpos($html, 'fct-gallery-elementor-children') !== false && strpos($html, 'fct-product-gallery-thumb') === false, 'editor: a gallery with widgets prints the slot for its container, not the children');
$html = fceGalleryHtml([], [fceContainer([])]);
$test->check(strpos($html, 'fct-gallery-elementor-children') !== false && strpos($html, 'thumb-pos-bottom') !== false, 'editor: an empty gallery shows today\'s gallery and the slot');
$html = fceElementHtml(fceChild('fluentcart_gallery_content'));
$test->check(strpos($html, 'fct-gallery-child-notice') !== false && strpos($html, 'fct-product-gallery-thumb') !== false, 'editor: Gallery Content rendered alone shows the notice and a preview (CSS shows one of them)');

// The editor previews a gallery's widgets with the gallery's product: on load (get_raw_data) and when one re-renders
// alone (the editor script sends fctParents).
$otherLabel = 'aria-label="' . esc_attr($other->post_title . ' gallery') . '"';
$gallery = \Elementor\Plugin::$instance->elements_manager->create_element_instance(['id' => 'fcgal3', 'elType' => 'widget', 'widgetType' => 'fluentcart_product_gallery', 'settings' => ['source' => 'custom', 'product_id' => $other->ID], 'elements' => [fceContainer([fceChild('fluentcart_gallery_content'), fceChild('fluentcart_product_title', [], 'fcgch2')])]]);
$raw = $gallery->get_raw_data(true);
$children = $raw['elements'][0]['elements'];
$test->check(strpos($children[0]['htmlCache'], $otherLabel) !== false, 'editor load: Gallery Content previews the gallery\'s custom product');
$test->check(strpos($children[1]['htmlCache'], esc_html($other->post_title)) !== false, 'editor load: Product Title in the gallery previews the gallery\'s custom product');
$test->same((int) get_the_ID(), (int) $current->ID, 'editor load: the page\'s post is back after the gallery');
$html = fceElementHtml(fceChild('fluentcart_gallery_content') + ['fctParents' => ['product_gallery' => $other->ID, 'current' => $other->ID]]);
$test->check(strpos($html, $otherLabel) !== false, 'editor re-render: Gallery Content previews the product the editor sends for its gallery');
$html = fceElementHtml(fceChild('fluentcart_product_title') + ['fctParents' => ['product_gallery' => $other->ID, 'current' => $other->ID]]);
$test->check(strpos($html, esc_html($other->post_title)) !== false, 'editor re-render: Product Title previews the product the editor sends for its parent');
$editor->set_edit_mode(false);
$html = fceElementHtml(fceChild('fluentcart_product_title') + ['fctParents' => ['current' => $other->ID]]);
$test->check(strpos($html, esc_html($current->post_title)) !== false && strpos($html, esc_html($other->post_title)) === false, 'storefront: a sent parent product is ignored');

wp_reset_postdata();

$test->finish();
