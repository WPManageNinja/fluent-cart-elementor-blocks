<?php
/**
 * A category in the URL (reload, Back, a shared link) keeps the Products
 * widget's taxonomy filter settings: the custom label stays and show_empty
 * stays off. It also only narrows the widget's own category limit, on the first
 * page and on later pages. Reads only, nothing is saved.
 *
 * Usage:  bash tests/bin/run-all.sh smoke shop-app-url
 */

require __DIR__ . '/../lib/assert.php';

FceTest::requireLive('tests/smoke/shop-app-url-taxonomy-settings.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

$test = new FceTest('smoke/shop-app-url-taxonomy-settings');

$termIds = get_terms(['taxonomy' => 'product-categories', 'hide_empty' => true, 'fields' => 'ids']);
if (is_wp_error($termIds) || !$termIds) {
    echo "  (skipped: this store has no category with products)\n";
    $test->finish();
    return;
}

$label = 'Shop by category (url test)';

$render = function (array $urlFilters, array $settings = []) use ($label) {
    \FluentCart\App\App::request()->set('filters', $urlFilters);
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id'         => 'fceurl',
        'elType'     => 'widget',
        'widgetType' => 'fluent_cart_shop_app',
        'settings'   => $settings + [
            'enable_filter'                          => 'yes',
            'enable_taxonomy_product_categories'     => 'yes',
            'taxonomy_label_product_categories'      => $label,
            'show_empty_taxonomy_product_categories' => '',
        ],
    ]);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
};

$clean = $render([]);
$withUrl = $render(['product-categories' => (string) $termIds[0]]);
\FluentCart\App\App::request()->set('filters', null);

// AJAX pages read data-default-filters as the store owner's terms.
$defaultsOf = function ($html) {
    preg_match('/data-default-filters="([^"]*)"/', $html, $match);

    return (array) json_decode(html_entity_decode($match[1] ?? '', ENT_QUOTES), true);
};
$splitTerms = method_exists(\FluentCart\Api\Taxonomy::class, 'withChildTerms');
$test->same(isset($defaultsOf($withUrl)['product-categories']), !$splitTerms, 'the URL category is a default only on a core without separate visitor terms');

$test->check(strpos($clean, $label) !== false, 'the custom category label shows on a clean load');
$test->check(strpos($withUrl, $label) !== false, 'the custom category label still shows with a category in the URL');

// Any other product taxonomy's page lists only its own term's products, as core's archive does.
register_taxonomy('fce-material', 'fluent-products', ['public' => true]);
$GLOBALS['wp_query']->is_tax = true;
$GLOBALS['wp_query']->queried_object = new WP_Term((object) ['term_id' => 987654321, 'taxonomy' => 'fce-material']);
$test->same($defaultsOf($render([]))['fce-material'] ?? null, [987654321], 'a page of another product taxonomy is limited to its term');
// Core's later pages drop a taxonomy shared with another post type, so the first page must not use it either.
register_taxonomy('fce-material', ['fluent-products', 'post'], ['public' => true]);
$test->check(!isset($defaultsOf($render([]))['fce-material']), 'a page of a taxonomy shared with posts is not limited on the first page only');
$GLOBALS['wp_query']->init();
unregister_taxonomy('fce-material');

// A category or brand page hides its own filter and keeps the other one.
$taxonomies = ['product-categories', 'product-brands'];
$both = get_posts([
    'post_type'   => 'fluent-products',
    'numberposts' => 1,
    'fields'      => 'ids',
    'tax_query'   => array_map(function ($taxonomy) {
        return ['taxonomy' => $taxonomy, 'operator' => 'EXISTS'];
    }, $taxonomies),
]);
if ($both) {
    $filtersOn = function ($taxonomy = '') use ($render, $taxonomies, $both) {
        if ($taxonomy) {
            $termId = wp_get_object_terms($both[0], $taxonomy, ['fields' => 'ids'])[0];
            $GLOBALS['wp_query']->query(['post_type' => 'fluent-products', 'tax_query' => [['taxonomy' => $taxonomy, 'terms' => [$termId]]]]);
        }
        $html = $render([], ['enable_taxonomy_product_brands' => 'yes', 'default_filter_enabled' => 'yes', 'default_filter_allow_out_of_stock' => 'yes']);
        $GLOBALS['wp_query']->init();

        return array_values(array_filter($taxonomies, function ($name) use ($html) {
            return strpos($html, 'name="' . $name . '"') !== false;
        }));
    };
    $test->same($filtersOn(), $taxonomies, 'a normal page shows the category and the brand filter');
    $test->same($filtersOn('product-categories'), ['product-brands'], 'a category page shows only the brand filter');
    $test->same($filtersOn('product-brands'), ['product-categories'], 'a brand page shows only the category filter');
} else {
    echo "  (archive filter checks skipped: no product has a category and a brand)\n";
}

$productsIn = function ($termId) {
    return get_posts([
        'post_type'   => 'fluent-products',
        'numberposts' => -1,
        'fields'      => 'ids',
        'tax_query'   => [['taxonomy' => 'product-categories', 'terms' => $termId]],
    ]);
};

// The widget's own category, and a picked one: they share some products, and each also has its own.
$products = array_map($productsIn, array_combine($termIds, $termIds));
$pair = null;
foreach ($products as $ownerTerm => $owned) {
    foreach ($products as $pickedTerm => $picked) {
        if (!$pair && array_intersect($picked, $owned) && array_diff($picked, $owned) && array_diff($owned, $picked)) {
            $pair = [$ownerTerm, $pickedTerm];
        }
    }
}

if (!$pair) {
    echo "  (limit checks skipped: no two categories share only some of their products)\n";
    $test->finish();
    return;
}

$cards = function ($html) {
    preg_match_all('/data-product-id="(\d+)"/', $html, $found);
    $ids = array_values(array_unique(array_map('intval', $found[1])));
    sort($ids);

    return $ids;
};

$picks = ['product-categories' => (string) $pair[1]];
$limited = $render($picks, [
    'per_page'                                   => 100,
    'default_filter_enabled'                     => 'yes',
    'default_filter_allow_out_of_stock'          => 'yes',
    'default_filter_taxonomy_product_categories' => [(string) $pair[0]],
]);
$firstPage = $cards($limited);

$laterPages = function ($html, array $filters) use ($cards, $defaultsOf) {
    // Core reads the request from the superglobals, which rest_do_request leaves alone.
    $_GET = $_REQUEST = ['per_page' => 100, 'allow_out_of_stock' => 1, 'default_filters' => $defaultsOf($html), 'filters' => $filters];
    \FluentCart\App\App::request()->merge($_GET);

    return $cards((string) (rest_do_request(new WP_REST_Request('GET', '/fluent-cart/v2/public/product-views'))->get_data()['products']['views'] ?? ''));
};

$test->check($firstPage !== [], 'the limited grid shows products');
$test->same((bool) array_diff($firstPage, $products[$pair[0]]), !$splitTerms, 'a picked category stays inside the widget limit, except on an older core');
$test->same($laterPages($limited, $picks), $firstPage, 'later pages follow the same rule as the first page');

// On the picked category's own page, that category takes the place of the widget's category limit.
$GLOBALS['wp_query']->query(['post_type' => 'fluent-products', 'tax_query' => [['taxonomy' => 'product-categories', 'terms' => [$pair[1]]]]]);
$grid = ['per_page' => 100, 'default_filter_enabled' => 'yes', 'default_filter_allow_out_of_stock' => 'yes'];
$archive = $cards($render([], $grid));
$archiveLimited = $cards($render([], $grid + ['default_filter_taxonomy_product_categories' => [(string) $pair[0]]]));
$ownerPick = ['product-categories' => (string) $pair[0]];
$archivePicked = $render($ownerPick, $grid);
$GLOBALS['wp_query']->init();
$test->check($archive !== [], 'the category page shows products');
$test->same($cards($archivePicked), $archive, 'a category in an old link does not count on a category page, which hides that filter');
$test->same($archiveLimited, $archive, 'a category page does not add the products of the widget category');
$test->same($laterPages($archivePicked, $ownerPick), $cards($archivePicked), 'a category picked on a category page gives the same products on later pages');

$test->finish();
