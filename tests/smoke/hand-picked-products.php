<?php
/**
 * Hand-Picked Products: the picks of core's block, as core's Classic cards in core's grid, on the page and in the
 * editor. Core decides which picks show (published, picked order, the limit). Reads only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke hand-picked-products
 */

require __DIR__ . '/../lib/assert.php';

use FluentCart\App\Hooks\Handlers\BlockEditors\HandPickedProducts\InnerBlocks\InnerBlocks;
use FluentCart\App\Models\Product;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\HandPickedProductsWidget;

FceTest::requireLive('tests/smoke/hand-picked-products.php', ['\Elementor\Plugin', ElementorIntegration::class]);

$test = new FceTest('smoke/hand-picked-products');

if (!ElementorIntegration::canShowHandPicked()) {
    echo "  (skipped: this FluentCart has no Hand-Picked Products block)\n";
    $test->finish();
    // finish() only exits on a failure.
    exit(0);
}

$types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
$widget = $types['fluent_cart_hand_picked_products'] ?? null;
$test->check($widget instanceof HandPickedProductsWidget, 'the Hand-Picked Products widget is registered');
$test->same($widget ? [$widget->get_title(), $widget->get_categories(), in_array('fluent', $widget->get_keywords(), true)] : null, ['Hand-Picked Products', ['fluent-cart'], true], 'in the FluentCart category, found by "fluent"');

// The widget on a page, as Elementor prints it.
function fceHandPickedHtml(array $settings): string
{
    $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fchp1', 'elType' => 'widget', 'widgetType' => 'fluent_cart_hand_picked_products', 'settings' => $settings,
    ]);
    ob_start();
    $element->print_element();

    return (string) ob_get_clean();
}

// The products of the cards, in page order.
function fceCards(string $html): array
{
    preg_match_all('#<article[^>]*class="[^"]*fct-product-card[^"]*"[^>]*>.*?data-product-id="(\d+)".*?</article>#s', $html, $m);

    return array_map('intval', $m[1]);
}

$published = array_map('intval', Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(12)->pluck('ID')->all());
// An unpublished product, or else a page: neither is a published product.
$draft = (int) Product::query()->where('post_status', '!=', 'publish')->value('ID') ?: (int) (get_posts(['post_type' => 'page', 'numberposts' => 1, 'fields' => 'ids', 'post_status' => 'any'])[0] ?? 0);

if (count($published) < 3) {
    $test->check(false, 'the store has at least three published products');
    $test->finish();
}
[$a, $b, $c] = $published;
$ids = function (array $list) { return array_map('strval', $list); };

// The picker saves product IDs as strings, in the picked order.
$html = fceHandPickedHtml(['product_ids' => $ids([$c, $a, $b])]);
$test->same(fceCards($html), [$c, $a, $b], 'the cards come in the picked order');
$test->same(fceCards($html), array_map(function ($product) { return (int) $product->ID; }, InnerBlocks::products([$c, $a, $b], 9)), 'the same picks as core');
$test->check(strpos($html, 'class="fct-hand-picked-products"') !== false && strpos($html, 'class="fct-hand-picked-products-grid"') !== false, 'the cards sit in the block\'s wrapper and grid');
$test->check(strpos($html, '--fct-hand-picked-columns:4') !== false && strpos($html, '(max-width:767px)') !== false, 'the grid has the block\'s default columns per device');
$test->same(substr_count($html, 'data-fct-product-card'), 3, 'each pick is one core product card');

if (count($published) >= 10) {
    $test->same(count(fceCards(fceHandPickedHtml(['product_ids' => $ids(array_slice($published, 0, 10))]))), 9, 'ten picks show the block\'s default of 9');
}
if ($draft) {
    $test->same(fceCards(fceHandPickedHtml(['product_ids' => $ids([$draft, $a])])), [$a], 'a pick that is not a published product is left out');
    $test->same(trim(fceHandPickedHtml(['product_ids' => $ids([$draft])])), '', 'no published pick: nothing on the page');
}
$test->same(trim(fceHandPickedHtml([])), '', 'nothing picked: nothing on the page');
$test->same(fceCards(fceHandPickedHtml(['product_ids' => $ids([$a, $a, $b])])), [$a, $b], 'a product picked twice shows once');

// Settings, as the block's: Products per page, then each device's Up to (px) and Columns; keys are core's names.
// Elementor keeps only a few keys of each control outside the editor, so this records what the widget asks for.
$recorder = new class extends HandPickedProductsWidget {
    public $seen = [];

    public function get_name()
    {
        return 'fce_test_hand_picked_controls';
    }

    public function add_control($id, array $args, $options = [])
    {
        $this->seen[$id] = $args;

        return parent::add_control($id, $args, $options);
    }
};
$recorder->get_controls();
$controls = $recorder->seen;
$keys = ['limit', 'desktop_width', 'tablet_width', 'mobile_width', 'columns_large', 'columns', 'columns_tablet', 'columns_mobile'];
$test->same(array_values(array_intersect($keys, array_keys($controls))), $keys, 'the panel has the block\'s Settings fields');
$test->same(array_map(function ($key) use ($controls) { return [$controls[$key]['min'] ?? null, $controls[$key]['max'] ?? null, $controls[$key]['placeholder'] ?? null]; }, ['limit', 'columns_large', 'columns', 'columns_tablet', 'columns_mobile', 'desktop_width', 'tablet_width', 'mobile_width']), [
    [1, InnerBlocks::MAX_PRODUCTS, (string) HandPickedProductsWidget::DEFAULT_LIMIT],
    [1, InnerBlocks::MAX_COLUMNS, '4'], [1, InnerBlocks::MAX_COLUMNS, '3'], [1, InnerBlocks::MAX_COLUMNS, '2'], [1, InnerBlocks::MAX_COLUMNS, '1'],
    [InnerBlocks::MIN_WIDTH, InnerBlocks::MAX_WIDTH, '1440'], [InnerBlocks::MIN_WIDTH, InnerBlocks::MAX_WIDTH, '1024'], [InnerBlocks::MIN_WIDTH, InnerBlocks::MAX_WIDTH, '767'],
], 'core\'s ranges, with the block\'s defaults shown while empty');
$test->check(empty($controls['columns']['responsive']) && empty($controls['columns_tablet']['responsive']), 'the block\'s own devices, not Elementor\'s breakpoints');
$notes = implode('', array_map(function ($key) use ($controls) { return (string) ($controls[$key]['raw'] ?? ''); }, array_keys($controls)));
$test->check(strpos($notes, 'Each width must be smaller than the one above it.') !== false && strpos($notes, 'Wider than') !== false, 'the block\'s notes on the widths are in the panel');

// Width: Fill or Fixed, and Width (px) only for Fixed, as the block; core writes the style on the block's wrapper.
$test->same([$controls['width_mode']['options'] ?? null, $controls['width_mode']['default'] ?? null], [['fill' => 'Fill', 'fixed' => 'Fixed'], 'fill'], 'Width is Fill or Fixed, Fill by default');
$test->same([$controls['fixed_width']['min'] ?? null, $controls['fixed_width']['max'] ?? null, $controls['fixed_width']['condition'] ?? null], [InnerBlocks::FIXED_WIDTH['min'], InnerBlocks::FIXED_WIDTH['max'], ['width_mode' => 'fixed']], 'Width (px) has core\'s range and shows only for Fixed');
$test->check(strpos($notes, 'The widget fills the available width.') !== false && strpos($notes, 'The widget keeps this width and stays centred.') !== false, 'the block\'s help for each width');
$wrapperStyle = function (array $settings) use ($a, $ids) {
    if (!preg_match('#<div class="fct-hand-picked-products"([^>]*)>#', fceHandPickedHtml(['product_ids' => $ids([$a])] + $settings), $match)) {
        return null;
    }
    preg_match('#style="([^"]*)"#', $match[1], $style);

    return $style[1] ?? '';
};
$test->same($wrapperStyle([]), '', 'the cards sit in the block\'s wrapper, full width by default');
$test->same($wrapperStyle(['width_mode' => 'fixed', 'fixed_width' => 600]), 'width:min(600px, 100%);margin-left:auto;margin-right:auto;', 'Fixed 600 px: that width, centred, within its column');
$test->same($wrapperStyle(['width_mode' => 'fixed', 'fixed_width' => 50]), 'width:min(200px, 100%);margin-left:auto;margin-right:auto;', 'Fixed below the minimum is the minimum');
$test->same($wrapperStyle(['width_mode' => 'fixed', 'fixed_width' => 9999]), 'width:min(2560px, 100%);margin-left:auto;margin-right:auto;', 'Fixed above the maximum is the maximum');
$test->same($wrapperStyle(['width_mode' => 'fixed', 'fixed_width' => '']), '', 'Fixed with no width typed yet: full width');
$test->same($wrapperStyle(['width_mode' => 'fill', 'fixed_width' => 600]), '', 'Fill ignores a width typed for Fixed');

// Products per page cuts the picks, as the block's limit; core keeps it within 1 and its maximum.
$test->same(fceCards(fceHandPickedHtml(['product_ids' => $ids([$c, $a, $b]), 'limit' => '2'])), [$c, $a], 'Products per page 2 shows the first two picks');
$test->same(count(fceCards(fceHandPickedHtml(['product_ids' => $ids([$c, $a, $b]), 'limit' => '0']))), 1, 'a count below 1 shows one product, as the block');
$test->same(count(fceCards(fceHandPickedHtml(['product_ids' => $ids([$c, $a, $b]), 'limit' => '']))), 3, 'an emptied count is the default');
$test->same(count(fceCards(fceHandPickedHtml(['product_ids' => $ids([$c, $a, $b]), 'limit' => 'abc']))), 3, 'a count that is not a number is the default');

// Each device's columns and widths reach core's grid style; core clamps them and keeps the widths in order.
$gridCss = function (array $settings) use ($a, $ids) {
    preg_match('#<style>(.*?)</style>\s*<div id="([^"]+)" class="fct-hand-picked-products-grid">#s', fceHandPickedHtml(['product_ids' => $ids([$a])] + $settings), $match);

    return isset($match[2]) ? str_replace($match[2], 'GRID', $match[1]) : '';
};
$test->same($gridCss([]), '#GRID{--fct-hand-picked-columns:4}@media (max-width:1440px){#GRID{--fct-hand-picked-columns:3}}@media (max-width:1024px){#GRID{--fct-hand-picked-columns:2}}@media (max-width:767px){#GRID{--fct-hand-picked-columns:1}}', 'core\'s default columns per device');
$test->same($gridCss(['columns_large' => '5', 'columns' => '4', 'columns_tablet' => '3', 'columns_mobile' => '2', 'desktop_width' => '1300', 'tablet_width' => '900', 'mobile_width' => '600']), '#GRID{--fct-hand-picked-columns:5}@media (max-width:1300px){#GRID{--fct-hand-picked-columns:4}}@media (max-width:900px){#GRID{--fct-hand-picked-columns:3}}@media (max-width:600px){#GRID{--fct-hand-picked-columns:2}}', 'each device gets its columns up to its width');
$test->same($gridCss(['columns_mobile' => '9', 'columns_large' => '0']), '#GRID{--fct-hand-picked-columns:1}@media (max-width:1440px){#GRID{--fct-hand-picked-columns:3}}@media (max-width:1024px){#GRID{--fct-hand-picked-columns:2}}@media (max-width:767px){#GRID{--fct-hand-picked-columns:6}}', 'columns stay within 1 and 6');
$test->same($gridCss(['desktop_width' => '800', 'tablet_width' => '900']), $gridCss([]), 'widths out of order fall back to the standard widths, as the block');
$test->same($gridCss(['columns' => '', 'tablet_width' => '']), $gridCss([]), 'an emptied field is its default');

// Filters, as the block's: On sale is a switch, Stock status a multiple select of core's statuses.
$test->same([$controls['on_sale']['type'] ?? null, $controls['on_sale']['label'] ?? null], [\Elementor\Controls_Manager::SWITCHER, 'Show only products on sale'], 'the block\'s On sale switch');
$test->same([$controls['stock_status']['type'] ?? null, $controls['stock_status']['multiple'] ?? null, $controls['stock_status']['options'] ?? null, $controls['stock_status']['default'] ?? null], [\Elementor\Controls_Manager::SELECT2, true, array_combine(InnerBlocks::STOCK_STATUSES, ['In stock', 'Out of stock']), []], 'Stock status offers core\'s statuses, none by default');
$test->same([$controls['stock_status']['label'] ?? null, $controls['stock_status']['description'] ?? null], ['Stock status', 'Leave empty to show every stock status.'], 'the block\'s Stock status label and help');

// On sale and Stock status keep only the matching picks, as the block; core decides each product's state.
$pool = Product::query()->where('post_status', 'publish')->orderBy('ID', 'DESC')->limit(200)->get()->all();
$pick = function (callable $match) use ($pool) {
    foreach ($pool as $product) {
        if ($match($product)) {
            return (int) $product->ID;
        }
    }

    return 0;
};
$onSale = $pick(function ($product) { return ProductRenderer::hasSalePrice($product); });
$notOnSale = $pick(function ($product) { return !ProductRenderer::hasSalePrice($product); });
$inStock = $pick(function ($product) { return $product->stockAllowsSale(); });
$outOfStock = $pick(function ($product) { return !$product->stockAllowsSale(); });
if ($onSale && $notOnSale) {
    $both = ['product_ids' => $ids([$notOnSale, $onSale])];
    $test->same(fceCards(fceHandPickedHtml($both + ['on_sale' => 'yes'])), [$onSale], 'On sale shows only the picks on sale');
    $test->same(fceCards(fceHandPickedHtml($both + ['on_sale' => ''])), [$notOnSale, $onSale], 'On sale off shows every pick');
    $test->same(trim(fceHandPickedHtml(['product_ids' => $ids([$notOnSale]), 'on_sale' => 'yes'])), '', 'no pick on sale: nothing on the page');
    $filtered = HandPickedProductsWidget::buildHtml(['product_ids' => $ids([$notOnSale]), 'on_sale' => 'yes']);
    $test->same([$filtered['status'], $filtered['message'] ?? ''], ['placeholder', 'None of the picked products match the filters.'], 'the editor says when the filters hide every pick');
} else {
    echo "  (on sale skipped: the store needs a product on sale and one not)\n";
}
if ($inStock && $outOfStock) {
    $both = ['product_ids' => $ids([$inStock, $outOfStock])];
    $test->same(fceCards(fceHandPickedHtml($both + ['stock_status' => ['out-of-stock']])), [$outOfStock], 'Out of stock shows only the sold-out picks');
    $test->same(fceCards(fceHandPickedHtml($both + ['stock_status' => ['in-stock']])), [$inStock], 'In stock shows only the picks for sale');
    $test->same(fceCards(fceHandPickedHtml($both + ['stock_status' => ['in-stock', 'out-of-stock']])), [$inStock, $outOfStock], 'both statuses: every pick');
    $test->same(fceCards(fceHandPickedHtml($both + ['stock_status' => []])), [$inStock, $outOfStock], 'no status: every pick');
    $test->same(fceCards(fceHandPickedHtml($both + ['stock_status' => ['made-up']])), [$inStock, $outOfStock], 'a status core does not know filters nothing');
} else {
    echo "  (stock status skipped: the store needs a product in stock and one out of stock)\n";
}

// Price range: Min and Max in the store currency, cents steps, empty shows Auto; the block's order note.
$test->same(array_map(function ($key) use ($controls) { return [$controls[$key]['type'] ?? null, $controls[$key]['label'] ?? null, $controls[$key]['min'] ?? null, $controls[$key]['step'] ?? null, $controls[$key]['placeholder'] ?? null]; }, ['price_min', 'price_max']), [
    [\Elementor\Controls_Manager::NUMBER, 'Min price', 0, 0.01, 'Auto'],
    [\Elementor\Controls_Manager::NUMBER, 'Max price', 0, 0.01, 'Auto'],
], 'Min and Max price take cents, empty shows Auto');
$test->check(strpos($notes, 'Price range') !== false || in_array('Price range', array_column($controls, 'label'), true), 'the block\'s Price range heading');
$test->check(strpos(implode('', array_map(function ($control) { return (string) ($control['raw'] ?? ''); }, $controls)), 'Max must not be lower than Min, or no pick can show.') !== false, 'the block\'s note for Max below Min is in the panel');

// A pick shows when its price span overlaps the range, as the block; core reads the store currency.
$single = [];
$span = 0;
foreach ($pool as $product) {
    $detail = $product->detail;
    if (!$detail || (int) $detail->min_price <= 0) {
        continue;
    }
    if ((int) $detail->min_price === (int) $detail->max_price) {
        $single[(int) $detail->min_price] = $single[(int) $detail->min_price] ?? (int) $product->ID;
    } elseif (!$span) {
        $span = (int) $product->ID;
        $spanPrices = [(int) $detail->min_price, (int) $detail->max_price];
    }
}
ksort($single);
if (count($single) >= 2) {
    $cheapPrice = array_key_first($single);
    $dearPrice = array_key_last($single);
    [$cheap, $dear] = [$single[$cheapPrice], $single[$dearPrice]];
    $money = function (int $cents) { return $cents / 100; };
    $both = ['product_ids' => $ids([$cheap, $dear])];
    $test->same(fceCards(fceHandPickedHtml($both + ['price_min' => $money($cheapPrice), 'price_max' => $money($cheapPrice)])), [$cheap], 'Min and Max at one price: only the picks at that price');
    $test->same(fceCards(fceHandPickedHtml($both + ['price_min' => $money($cheapPrice + 1)])), [$dear], 'a Min one cent above a price leaves that pick out');
    $test->same(fceCards(fceHandPickedHtml($both + ['price_max' => $money($dearPrice - 1)])), [$cheap], 'a Max one cent below a price leaves that pick out');
    $test->same(trim(fceHandPickedHtml($both + ['price_min' => $money($dearPrice), 'price_max' => $money($cheapPrice)])), '', 'Max below Min: no pick shows');
    $test->same(fceCards(fceHandPickedHtml($both + ['price_min' => '', 'price_max' => 0])), [$cheap, $dear], 'empty or 0 is no limit');
    $test->same(fceCards(fceHandPickedHtml($both + ['price_min' => 'abc'])), [$cheap, $dear], 'a price that is not a number is no limit');
} else {
    echo "  (price range skipped: the store needs two products with different single prices)\n";
}
if ($span) {
    $middle = ($spanPrices[0] + $spanPrices[1]) / 200;
    $test->same(fceCards(fceHandPickedHtml(['product_ids' => $ids([$span]), 'price_min' => $middle, 'price_max' => $middle])), [$span], 'a range inside a pick\'s price span shows the pick');
}

// Product attributes: Elementor's own multiple select, one option per term as "Attribute: Term", as the Bricks element.
$attributeOptions = $controls['attribute_terms']['options'] ?? [];
$test->same([$controls['attribute_terms']['type'] ?? null, $controls['attribute_terms']['multiple'] ?? null, $controls['attribute_terms']['label'] ?? null, $controls['attribute_terms']['default'] ?? null], [\Elementor\Controls_Manager::SELECT2, true, 'Product attributes', []], 'Product attributes is Elementor\'s own multiple select, none by default');
$terms = \FluentCart\App\Models\AttributeTerm::query()->from('fct_atts_terms as t')->join('fct_atts_groups as g', 'g.id', '=', 't.group_id')
    ->orderBy('g.serial')->orderBy('g.id')->orderBy('t.serial')->orderBy('t.id')->get(['t.id as term_id', 't.title as term_title', 'g.id as group_id', 'g.title as group_title'])->all();
$test->same(array_keys($attributeOptions), array_map(function ($row) { return $row->group_id . ':' . $row->term_id; }, $terms), 'every term, in the attribute library\'s order');
$first = $terms[0] ?? null;
$test->check(!$first || strpos((string) ($attributeOptions[$first->group_id . ':' . $first->term_id] ?? ''), $first->group_title . ': ' . $first->term_title) === 0, 'each named "Attribute: Term"');
$test->same(count(array_unique($attributeOptions)), count($attributeOptions), 'no two options share a name');
$test->check(strpos((string) ($controls['attribute_terms']['description'] ?? ''), (string) \FluentCart\App\Services\Filter\ShopAttributeFilter::maxGroups()) !== false, 'the help names the shop\'s limits');

// Saved as "groupId:termId" values and read as the block's selection. Core decides, as the block: terms of one
// attribute: any; several attributes: all, in one variation.
$termValues = function (array $chosen) {
    $values = [];
    foreach ($chosen as $key => $termIds) {
        foreach ($termIds as $termId) {
            $values[] = substr($key, 5) . ':' . $termId;
        }
    }

    return $values;
};
$poolIds = array_map(function ($product) { return (int) $product->ID; }, $pool);
$matches = function (array $chosen) use ($poolIds) {
    return array_map(function ($product) { return (int) $product->ID; }, InnerBlocks::products($poolIds, InnerBlocks::MAX_PRODUCTS, InnerBlocks::filters(['attribute_terms' => $chosen])));
};
$byTerm = [];
foreach (\FluentCart\App\Models\AttributeTerm::query()->get(['id', 'group_id'])->all() as $term) {
    $foundIds = $matches(['attr_' . $term->group_id => [(int) $term->id]]);
    if ($foundIds && count($foundIds) < count($poolIds)) {
        $byTerm[] = [(int) $term->group_id, (int) $term->id, $foundIds];
    }
}
$withTerm = 0;
foreach ($byTerm as [$groupId, $termId, $foundIds]) {
    $other = array_values(array_diff($poolIds, $foundIds));
    if ($other) {
        [$termGroup, $termKey, $withTerm, $withoutTerm] = [$groupId, $termId, $foundIds[0], $other[0]];
        break;
    }
}
if ($withTerm) {
    $pair = ['product_ids' => $ids([$withoutTerm, $withTerm])];
    $test->same(fceCards(fceHandPickedHtml($pair + ['attribute_terms' => $termValues(['attr_' . $termGroup => [$termKey]])])), [$withTerm], 'a term shows only the picks that have it');
    $test->same(fceCards(fceHandPickedHtml($pair + ['attribute_terms' => []])), [$withoutTerm, $withTerm], 'no term: every pick');
    $test->same(fceCards(fceHandPickedHtml($pair + ['attribute_terms' => ['x', '0:' . $termKey, $termGroup . ':']])), [$withoutTerm, $withTerm], 'a saved value that is not a term filters nothing');
    $test->same(trim(fceHandPickedHtml(['product_ids' => $ids([$withoutTerm]), 'attribute_terms' => $termValues(['attr_' . $termGroup => [$termKey]])])), '', 'no pick has the term: nothing on the page');
    foreach ($byTerm as [$groupId, $termId, $foundIds]) {
        if ($groupId === $termGroup && $termId !== $termKey && !in_array($withTerm, $foundIds, true)) {
            $test->same(fceCards(fceHandPickedHtml(['product_ids' => $ids([$withTerm, $foundIds[0]]), 'attribute_terms' => $termValues(['attr_' . $groupId => [$termKey, $termId]])])), [$withTerm, $foundIds[0]], 'terms of one attribute: a pick with any of them shows');
            break;
        }
    }
    foreach ($byTerm as [$groupId, $termId, $foundIds]) {
        if ($groupId !== $termGroup) {
            $chosen = ['attr_' . $termGroup => [$termKey], 'attr_' . $groupId => [$termId]];
            $picks = array_slice(array_values(array_unique(array_merge([$withTerm], $foundIds))), 0, 9);
            $test->same(fceCards(fceHandPickedHtml(['product_ids' => $ids($picks), 'attribute_terms' => $termValues($chosen)])), array_values(array_intersect($picks, $matches($chosen))), 'two attributes: only the picks core finds with both');
            break;
        }
    }
} else {
    echo "  (attributes skipped: no term is on some products and not others)\n";
}

// Taxonomies: Elementor's own multiple select per public product taxonomy, a plugin's too, with every term named as
// the block names it ("Parent › Child"); as the Bricks element.
$taxonomies = array_values(\FluentCart\Api\Taxonomy::getTaxonomies());
foreach ($taxonomies as $taxonomy) {
    $control = $controls['taxonomy_terms_' . $taxonomy] ?? [];
    $termIds = array_map(function ($id) { return 'term-' . $id; }, get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'fields' => 'ids']));
    sort($termIds);
    $offered = array_keys($control['options'] ?? []);
    $sortedOffered = $offered;
    sort($sortedOffered);
    $labels = array_values($control['options'] ?? []);
    $test->same([$control['type'] ?? null, $control['multiple'] ?? null, $control['label'] ?? null, $sortedOffered, count(array_unique($labels)) === count($labels)], [\Elementor\Controls_Manager::SELECT2, true, \FluentCart\Framework\Support\Str::headline($taxonomy), $termIds, true], "{$taxonomy}: every term, several at once, each with its own name");
}
// Keys that are not plain numbers, or the editor would sort the options by ID instead of the term tree. A store with
// no categories has no options, which is fine.
$categoryOptions = $controls['taxonomy_terms_product-categories']['options'] ?? [];
$test->check(!array_filter(array_keys($categoryOptions), 'is_int'), 'the term tree order survives in the editor');
// Every subcategory is named by its whole path, as the block, and comes after its parent.
$keys = array_keys($categoryOptions);
$misnamed = [];
$misplaced = [];
foreach (get_terms(['taxonomy' => 'product-categories', 'hide_empty' => false]) as $term) {
    if (!$term->parent) {
        continue;
    }
    $names = array_map(function ($id) { return html_entity_decode(get_term($id)->name, ENT_QUOTES); }, array_reverse(get_ancestors($term->term_id, 'product-categories', 'taxonomy')));
    $names[] = html_entity_decode($term->name, ENT_QUOTES);
    if (strpos((string) ($categoryOptions['term-' . $term->term_id] ?? ''), implode(' › ', $names)) !== 0) {
        $misnamed[] = $term->term_id;
    }
    if (array_search('term-' . $term->parent, $keys, true) > array_search('term-' . $term->term_id, $keys, true)) {
        $misplaced[] = $term->term_id;
    }
}
$test->same($misnamed, [], 'each subcategory is named by its whole path ("Grandparent › Parent › Child"), as the block');
$test->same($misplaced, [], 'and comes after its parent');

// Core decides, as the block: terms of one taxonomy: any; several taxonomies: all.
$inTerm = function (string $taxonomy, array $termIds) use ($poolIds) {
    return array_map(function ($product) { return (int) $product->ID; }, InnerBlocks::products($poolIds, InnerBlocks::MAX_PRODUCTS, InnerBlocks::filters(['taxonomy_terms' => [$taxonomy => $termIds]])));
};
$byTaxTerm = [];
foreach ($taxonomies as $taxonomy) {
    foreach (get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]) as $term) {
        $foundIds = $inTerm($taxonomy, [(string) $term->term_id]);
        if ($foundIds && count($foundIds) < count($poolIds)) {
            $byTaxTerm[$taxonomy][(string) $term->term_id] = $foundIds;
        }
    }
}
$category = $byTaxTerm['product-categories'] ?? [];
if ($category) {
    $catTerm = (string) array_key_first($category);
    $inCat = $category[$catTerm][0];
    $outCat = array_values(array_diff($poolIds, $category[$catTerm]))[0];
    $pairCat = ['product_ids' => $ids([$outCat, $inCat])];
    $test->same(fceCards(fceHandPickedHtml($pairCat + ['taxonomy_terms_product-categories' => ['term-' . $catTerm]])), [$inCat], 'a category shows only the picks in it');
    $test->same(fceCards(fceHandPickedHtml($pairCat + ['taxonomy_terms_product-categories' => []])), [$outCat, $inCat], 'no category: every pick');
    $test->same(fceCards(fceHandPickedHtml($pairCat + ['taxonomy_terms_product-categories' => ['x', 'term-0', 'term-']])), [$outCat, $inCat], 'a saved value that is not a term filters nothing');
    $test->same(fceCards(fceHandPickedHtml($pairCat + ['taxonomy_terms_not-a-taxonomy' => ['term-' . $catTerm]])), [$outCat, $inCat], 'a taxonomy that is gone filters nothing');
    $test->same(trim(fceHandPickedHtml(['product_ids' => $ids([$outCat]), 'taxonomy_terms_product-categories' => ['term-' . $catTerm]])), '', 'no pick in the category: nothing on the page');
    foreach ($category as $other => $otherFound) {
        $onlyOther = array_values(array_diff($otherFound, $category[$catTerm]));
        $onlyFirst = array_values(array_diff($category[$catTerm], $otherFound));
        if ($onlyOther && $onlyFirst) {
            $test->same(fceCards(fceHandPickedHtml(['product_ids' => $ids([$onlyFirst[0], $onlyOther[0]]), 'taxonomy_terms_product-categories' => ['term-' . $catTerm, 'term-' . $other]])), [$onlyFirst[0], $onlyOther[0]], 'terms of one taxonomy: a pick in any of them shows');
            break;
        }
    }
    foreach ($byTaxTerm as $taxonomy => $termsFound) {
        if ($taxonomy === 'product-categories') {
            continue;
        }
        $otherTerm = (string) array_key_first($termsFound);
        $chosen = ['product-categories' => [$catTerm], $taxonomy => [$otherTerm]];
        $picks = array_slice(array_values(array_unique(array_merge($category[$catTerm], $termsFound[$otherTerm]))), 0, 9);
        $both = array_map(function ($product) { return (int) $product->ID; }, InnerBlocks::products($picks, 9, InnerBlocks::filters(['taxonomy_terms' => $chosen])));
        $test->same(fceCards(fceHandPickedHtml(['product_ids' => $ids($picks), 'taxonomy_terms_product-categories' => ['term-' . $catTerm], 'taxonomy_terms_' . $taxonomy => ['term-' . $otherTerm]])), $both, "two taxonomies ({$taxonomy}): only the picks core finds in both");
        break;
    }
} else {
    echo "  (taxonomies skipped: no category holds some products and not others)\n";
}

// Created: Within or Before, and Any time or one of core's periods, as the block; two of Elementor's own selects.
$test->same([$controls['created_operator']['type'] ?? null, $controls['created_operator']['label'] ?? null, $controls['created_operator']['options'] ?? null, $controls['created_operator']['default'] ?? null], [\Elementor\Controls_Manager::SELECT, 'Created', ['in' => 'Within', 'not-in' => 'Before'], 'in'], 'Created is Within or Before, Within by default');
$periodNames = ['-1 day' => 'Last 24 hours', '-7 days' => 'Last 7 days', '-30 days' => 'Last 30 days', '-3 months' => 'Last 3 months'];
$test->same([$controls['created_period']['type'] ?? null, $controls['created_period']['label'] ?? null, $controls['created_period']['options'] ?? null, $controls['created_period']['default'] ?? null], [\Elementor\Controls_Manager::SELECT, 'Created period', ['' => 'Any time'] + array_intersect_key($periodNames, array_flip(InnerBlocks::CREATED_PERIODS)), ''], 'the period is Any time or core\'s periods in its order, Any time by default');

// Core counts the period back from the render time in UTC and decides, as the block.
$byCreated = function (array $created) use ($poolIds) {
    return array_map(function ($product) { return (int) $product->ID; }, InnerBlocks::products($poolIds, InnerBlocks::MAX_PRODUCTS, InnerBlocks::filters(['created' => $created])));
};
$createdSplit = null;
foreach (InnerBlocks::CREATED_PERIODS as $period) {
    $within = $byCreated(['operator' => 'in', 'value' => $period]);
    $before = array_values(array_diff($poolIds, $within));
    if ($within && $before) {
        $createdSplit = [$period, $within[0], $before[0]];
        break;
    }
}
if ($createdSplit) {
    [$period, $newer, $older] = $createdSplit;
    $pairAge = ['product_ids' => $ids([$older, $newer])];
    $test->same(fceCards(fceHandPickedHtml($pairAge + ['created_period' => $period])), [$newer], "Within {$period} by default: only the newer pick");
    $test->same(fceCards(fceHandPickedHtml($pairAge + ['created_operator' => 'in', 'created_period' => $period])), [$newer], 'Within: only the newer pick');
    $test->same(fceCards(fceHandPickedHtml($pairAge + ['created_operator' => 'not-in', 'created_period' => $period])), [$older], 'Before: only the older pick');
    $test->same(fceCards(fceHandPickedHtml($pairAge + ['created_operator' => 'not-in', 'created_period' => ''])), [$older, $newer], 'Any time: every pick');
    $test->same(fceCards(fceHandPickedHtml($pairAge + ['created_period' => '-2 years'])), [$older, $newer], 'a period core does not offer filters nothing');
    $test->same(fceCards(fceHandPickedHtml($pairAge + ['created_operator' => 'x', 'created_period' => $period])), [$newer], 'an unknown choice is Within, as the block');
    $test->same(fceCards(fceHandPickedHtml($pairAge + ['limit' => 1, 'created_period' => $period])), [$newer], 'the filter runs before Products per page');
    $test->same(trim(fceHandPickedHtml(['product_ids' => $ids([$older]), 'created_period' => $period])), '', 'no pick within the period: nothing on the page');
} else {
    echo "  (created skipped: every product is on one side of every period)\n";
}

// The editor script keeps the notes in step with the widths.
$editorScripts = function () {
    global $wp_scripts;
    return array_filter((array) ($wp_scripts->registered ?? []), function ($script) { return strpos((string) $script->src, 'hand-picked-products-editor') !== false; });
};
do_action('elementor/editor/after_enqueue_scripts');
$test->check((bool) $editorScripts(), 'the editor loads the Hand-Picked Products script');
// Versioned by the built file, so a browser holding an older copy of the script fetches the new one.
$built = dirname(__DIR__, 2) . '/assets/hand-picked-products-editor.js';
$test->same(array_values(array_map(function ($script) { return (string) $script->ver; }, $editorScripts())), [file_exists($built) ? (string) filemtime($built) : FLUENTCART_ELEMENTOR_BLOCKS_VERSION], 'the editor script\'s version changes with its file');

// The editor gets a note instead of nothing.
$empty = HandPickedProductsWidget::buildHtml([]);
$test->check($empty['status'] === 'placeholder' && $empty['message'] !== '', 'the editor has a note when nothing is picked');
if ($draft) {
    $gone = HandPickedProductsWidget::buildHtml(['product_ids' => $ids([$draft])]);
    $test->check($gone['status'] === 'placeholder' && $gone['message'] !== $empty['message'], 'the editor has its own note when no pick is published');
}

// Elementor must not cache the cards: prices and stock, and so what the filters keep, change without an edit.
$dynamic = new ReflectionMethod(HandPickedProductsWidget::class, 'is_dynamic_content');
$dynamic->setAccessible(true);
$test->same($widget ? $dynamic->invoke($widget) : null, true, 'the widget is not cached by Elementor');

$test->finish();
