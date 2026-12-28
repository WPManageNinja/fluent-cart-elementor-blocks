<?php
/**
 * Values from the page URL are printed as text in the Shop filters and the Checkout form address.
 * Reads only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke url-values-in-attributes
 */

require __DIR__ . '/../lib/assert.php';

FceTest::requireLive('tests/smoke/url-values-in-attributes.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

use FluentCart\Framework\Support\Collection;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Renderers\ElementorCheckoutRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Renderers\ElementorShopAppRenderer;

$test = new FceTest('smoke/url-values-in-attributes');

$runs = 0;
add_shortcode('fce_probe', function () use (&$runs) {
    $runs++;
    return '';
});

foreach (['[fce_probe]', '&#91;fce_probe&#93;'] as $value) {
    ob_start();
    (new ElementorShopAppRenderer(['products' => new Collection([]), 'total' => 0], [
        'shop_layout' => [['element_type' => 'product_grid']],
        'filters'     => ['sort_by' => $value],
    ]))->render();
    $html = ob_get_clean();
    // Twice: WordPress turns &#91; back into a bracket at the end of the first pass.
    do_shortcode(do_shortcode($html));
    $test->same($runs, 0, "the Shop filters print {$value} as text");
}

preg_match('/data-default-filters="([^"]*)"/', $html, $match);
$filters = json_decode(html_entity_decode($match[1] ?? '', ENT_QUOTES), true);
$test->same($filters['enabled'] ?? null, true, 'the browser still reads the Shop filters as JSON');

// Stop after the opening <form> tag; the fields need a cart.
add_action('fluent_cart/checkout_form_opening', function () {
    throw new RuntimeException('form opened');
}, 0);
$get = $_GET;
$_GET = ['x' => '[fce_probe]', 'y' => ['a b', "it\\'s"], '[fce_probe]' => '1'];
$renderForm = new ReflectionMethod(ElementorCheckoutRenderer::class, 'renderCheckoutForm');
$renderForm->setAccessible(true);
ob_start();
try {
    $renderForm->invoke((new ReflectionClass(ElementorCheckoutRenderer::class))->newInstanceWithoutConstructor(), 'one-column', false);
} catch (RuntimeException $e) {
    // Expected.
}
$form = ob_get_clean();
$_GET = $get;

preg_match('/action="([^"]*)"/', $form, $match);
$action = html_entity_decode($match[1] ?? '', ENT_QUOTES);
$test->same(strpbrk($action, '[]'), false, 'the Checkout form address has no raw brackets');
parse_str((string) wp_parse_url($action, PHP_URL_QUERY), $query);
$test->same($query['x'] ?? null, '[fce_probe]', 'the Checkout form address keeps the value');
$test->same($query['y'] ?? null, ['a b', "it's"], 'the Checkout form address keeps a list of values');

remove_shortcode('fce_probe');
$test->finish();
