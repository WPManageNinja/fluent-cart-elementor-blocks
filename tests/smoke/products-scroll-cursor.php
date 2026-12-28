<?php
/**
 * A Classic Products grid on infinite scroll reaches every product: each AJAX batch carries the next cursor.
 * Reads only: the transients it writes are its own, under a test client id, and are removed at the end.
 *
 * Usage:  bash tests/bin/run-all.sh smoke products-scroll-cursor
 */

require __DIR__ . '/../lib/assert.php';

FceTest::requireLive('tests/smoke/products-scroll-cursor.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Renderers\ElementorShopAppRenderer;

$test = new FceTest('smoke/products-scroll-cursor');

$clientId = 'fcepsc' . substr(md5((string) microtime(true)), 0, 6);

// Page 1 caches what the AJAX batches need, as the widget does on every render.
new ElementorShopAppRenderer([], ['card_elements' => [['_id' => 'ti1', 'element_type' => 'title']], 'client_id' => $clientId]);

$loadBatch = function ($perPage, $cursor = '') use ($clientId) {
    $request = new WP_REST_Request('GET', '/fluent-cart/v2/public/product-views');
    $request->set_query_params(array_filter([
        'template_provider' => 'elementor',
        'client_id'         => $clientId,
        'paginate_using'    => 'cursor',
        'per_page'          => $perPage,
        'cursor'            => $cursor,
    ]));
    // Core reads the request from the superglobals, which rest_do_request leaves alone.
    $_GET = $_REQUEST = $request->get_query_params();

    return rest_do_request($request)->get_data()['products'] ?? [];
};

$total = (int) ($loadBatch(1)['total'] ?? 0);
// A third of the products, so any store with two or more has a second batch.
$perPage = max(1, intdiv($total, 3));

$ids = [];
$cursor = '';
$batches = 0;

do {
    $views = (string) ($loadBatch($perPage, $cursor)['views'] ?? '');

    preg_match_all('/data-product-id="(\d+)"/', $views, $found);
    $ids = array_merge($ids, $found[1]);

    $cursor = preg_match('/data-fluent-cart-cursor="([^"]+)"/', $views, $match) ? $match[1] : '';
    $batches++;
} while ($cursor !== '' && $batches <= $total);

$test->check($total > $perPage, "the store has at least two products to page through ({$total})");
$test->same(count($ids), $total, 'the batches hold as many cards as there are products');
$test->same(count(array_unique($ids)), $total, 'no product is repeated or missed');
$test->same($cursor, '', 'the last batch has no cursor, so scrolling ends');

delete_transient('fc_el_collection_' . $clientId);
delete_transient('fc_el_masonry_' . $clientId);

$test->finish();
