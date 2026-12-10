<?php
/**
 * Badges and the editor variant picker follow core's starting variant and storefront stock rules.
 * Reads only: products are built in memory; the stock module is switched off for this process by a filter.
 *
 * Usage:  bash tests/bin/run-all.sh smoke variant-start-stock
 */

require __DIR__ . '/../lib/assert.php';

FceTest::requireLive('tests/smoke/variant-start-stock.php', ['\Elementor\Plugin', '\FluentCart\App\Models\Product']);

use FluentCart\Api\ModuleSettings;
use FluentCart\App\Models\Product;
use FluentCart\App\Models\ProductDetail;
use FluentCart\App\Models\ProductVariation;
use FluentCartElementorBlocks\App\Http\Controllers\ProductController;
use FluentCartElementorBlocks\App\Services\Badges\BadgeState;

$test = new FceTest('smoke/variant-start-stock');

$stockModule = function ($on) {
    remove_all_filters('option_' . ModuleSettings::MODULE_SETTINGS_OPTION);
    add_filter('option_' . ModuleSettings::MODULE_SETTINGS_OPTION, function ($value) use ($on) {
        $value = is_array($value) ? $value : [];
        $value['stock_management']['active'] = $on ? 'yes' : 'no';
        return $value;
    });
    ModuleSettings::getAllSettings(false);
};

$variant = function ($id, $serial, $inStock, $price, $compare = 0) {
    $variation = new ProductVariation();
    $variation->forceFill([
        'id'            => $id,
        'post_id'       => 999990,
        'serial_index'  => $serial,
        'item_status'   => 'active',
        'manage_stock'  => 1,
        'available'     => $inStock ? 5 : 0,
        'stock_status'  => $inStock ? 'in-stock' : 'out-of-stock',
        'item_price'    => $price,
        'compare_price' => $compare,
        'payment_type'  => 'onetime',
    ]);
    return $variation;
};

$product = function (array $variants, $defaultId = null, $stockColumn = 'in-stock') {
    $detail = new ProductDetail();
    $detail->forceFill([
        'post_id'              => 999990,
        'variation_type'       => 'simple_variations',
        'manage_stock'         => 0,
        'stock_availability'   => $stockColumn,
        'default_variation_id' => $defaultId,
    ]);
    $model = new Product();
    $model->forceFill(['ID' => 999990, 'post_status' => 'publish']);
    $model->setRelation('detail', $detail);
    $model->setRelation('variants', $model->newCollection($variants));
    return $model;
};

$stockModule(true);

// No default, first variant sold out at full price, second on sale: the page starts on the second.
$firstSoldOut = $product([$variant(901, 1, false, 1000), $variant(902, 2, true, 800, 1000)]);
$state = BadgeState::saleState($firstSoldOut, 'default_variant');
$test->same([$state['is_on_sale'], $state['discount_percent']], [true, 20], 'no default + first sold out: the Sale badge reads the first sellable variant');

// A stored default wins even when sold out.
$storedDefault = $product([$variant(901, 1, false, 1000), $variant(902, 2, true, 800, 1000)], 901);
$test->same(BadgeState::saleState($storedDefault, 'default_variant')['is_on_sale'], false, 'a stored default is the starting variant');

// Sold Out follows the variants, not the product's stock column.
$staleColumn = $product([$variant(901, 1, true, 1000)], null, 'out-of-stock');
$test->same(BadgeState::isOutOfStock($staleColumn), false, 'product stock off + a sellable variant: no Sold Out badge despite an out-of-stock column');

$allSoldOut = $product([$variant(901, 1, false, 1000), $variant(902, 2, false, 1000)]);
$test->same(BadgeState::isOutOfStock($allSoldOut), true, 'every variant sold out: Sold Out badge');

$stockModule(false);
$test->same(BadgeState::isOutOfStock($allSoldOut), false, 'stock module off: nothing is sold out');

// The editor picker offers what the storefront sells. Variant 35 (product 2634) is stored sold out.
$soldOutId = (int) ProductVariation::query()->where('manage_stock', 1)->where('stock_status', 'out-of-stock')
    ->whereHas('product', function ($query) { $query->where('post_status', 'publish'); })->value('id');
$test->check($soldOutId > 0, 'the store has a published variant stored as sold out');

$pick = function (array $params) {
    $request = new \FluentCart\Framework\Http\Request\Request(\FluentCart\App\App::getInstance(), $params, []);
    $ids = [];
    foreach ((new ProductController())->searchProductVariantOptions($request)['products'] as $option) {
        foreach ($option['children'] as $child) {
            $ids[] = (int) $child['value'];
        }
    }
    return $ids;
};

if ($soldOutId) {
    $title = (string) ProductVariation::query()->find($soldOutId)->product->post_title;
    $params = ['search' => $title, 'include_ids' => [$soldOutId]];
    $test->check(in_array($soldOutId, $pick($params), true), 'stock module off: the picker offers a variant stored as sold out');
    $test->check(in_array($soldOutId, $pick(['search' => 'zz-no-match-zz', 'include_ids' => [$soldOutId]]), true), 'stock module off: an already chosen variant stored as sold out stays listed');

    $stockModule(true);
    $test->check(!in_array($soldOutId, $pick($params), true), 'stock module on: the sold-out variant is not offered');
}

remove_all_filters('option_' . ModuleSettings::MODULE_SETTINGS_OPTION);
ModuleSettings::getAllSettings(false);

$test->finish();
