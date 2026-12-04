<?php
/**
 * The FluentCart Tabs widget: core's fluent_cart/tabs/items filter, the same as on the core Tabs block. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke tabs-filter
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\TabsWidget;

FceTest::requireLive('tests/smoke/tabs-filter.php', ['\Elementor\Plugin', TabsWidget::class]);

$test = new FceTest('smoke/tabs-filter');

if (!ElementorIntegration::canShowTabs()) {
    echo "  (skipped: this FluentCart has no Tabs block, or Elementor has no nested widgets)\n";
    $test->finish();
    // finish() only exits on a failure.
    exit(0);
}

// A Tabs widget's data: each tab is [title, text in its container, the container's own settings].
function fceFilterTabsData(string $id, array $tabs, array $settings = []): array
{
    $items = [];
    $containers = [];
    foreach ($tabs as $n => $tab) {
        $items[] = ['_id' => $id . 'i' . $n, 'tab_title' => $tab[0]];
        $kids = is_array($tab[1]) ? [$tab[1]] : [['id' => $id . 'x' . $n, 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => ['editor' => '<p>' . $tab[1] . '</p>'], 'elements' => []]];
        $containers[] = ['id' => $id . 'c' . $n, 'elType' => 'container', 'isInner' => true, 'settings' => ($tab[2] ?? []) + ['content_width' => 'full'], 'elements' => $kids];
    }

    return ['id' => $id, 'elType' => 'widget', 'widgetType' => 'fluent_cart_tabs', 'settings' => $settings + ['tabs' => $items], 'elements' => $containers];
}

function fceFilterTabsHtml(array $data, ?callable $filter = null): string
{
    if ($filter) {
        add_filter('fluent_cart/tabs/items', $filter, 10, 2);
    }
    ob_start();
    \Elementor\Plugin::$instance->elements_manager->create_element_instance($data)->print_element();
    $html = (string) ob_get_clean();
    if ($filter) {
        remove_filter('fluent_cart/tabs/items', $filter, 10);
    }

    return $html;
}

function fceFilterRowTitles(string $html): array
{
    preg_match_all('#<div class="fct-tabs__nav-item[^"]*">(.*?)</div>#s', $html, $m);

    return array_map(function ($title) { return trim(wp_strip_all_tags($title)); }, $m[1]);
}

// Other listeners on this site (a snippet) would change what this test sees.
remove_all_filters('fluent_cart/tabs/items');

$saved = [['Description', 'Description body'], ['Shipping', 'Shipping body']];

$seen = null;
$html = fceFilterTabsHtml(fceFilterTabsData('ft1', $saved, ['_css_classes' => 'product-tabs']), function ($tabs, $data) use (&$seen) {
    $seen = ['tabs' => $tabs, 'data' => $data];
    return $tabs;
});
$test->same(count($seen['tabs'] ?? []), 2, 'the filter gets each saved tab');
$test->check(isset($seen['tabs'][1]['title'], $seen['tabs'][1]['html']) && strpos($seen['tabs'][1]['html'], 'Shipping body') !== false, 'a saved tab has its title and HTML');
$test->same($seen['data']['attributes']['className'] ?? null, 'product-tabs', 'the second parameter has the widget classes as attributes.className');
$test->same($seen['data']['surface'] ?? null, 'tabs-elementor', 'the second parameter says the tabs come from Elementor');
$test->check(array_key_exists('block', $seen['data'] ?? []) && $seen['data']['block'] === null, 'block is null outside Gutenberg');
$test->same(fceFilterRowTitles($html), ['Description', 'Shipping'], 'without changes, the page shows the saved tabs');

$html = fceFilterTabsHtml(fceFilterTabsData('ft2', $saved), function ($tabs) {
    $tabs = array_values(array_filter($tabs, function ($tab) { return wp_strip_all_tags($tab['title']) !== 'Shipping'; }));
    $tabs[] = ['title' => 'Size guide <a href="/x">link</a>', 'content' => '<p>S, M, L</p>'];
    $tabs[] = ['title' => '&nbsp;', 'content' => '<p>No title</p>'];
    $tabs[] = 'not a tab';
    return $tabs;
});
$test->same(fceFilterRowTitles($html), ['Description', 'Size guide link'], 'remove a tab and add one: a tab with no title and a wrong value are skipped');
$test->check(strpos($html, 'Shipping body') === false && strpos($html, 'S, M, L') !== false && strpos($html, 'No title') === false, 'the removed tab is gone and the added one prints');
$test->check(strpos($html, 'href="/x"') === false, 'links are removed from an added title');
$test->check(strpos($html, '<div class="fct-tab"><div class="fct-tab__header">Size guide link</div><div class="fct-tab__content"><p>S, M, L</p></div></div>') !== false, 'an added tab has the same markup as a saved tab');

// Renaming a saved tab changes its title in the row and its own header (the accordion), not only the row.
$html = fceFilterTabsHtml(fceFilterTabsData('ft3', $saved), function ($tabs) {
    $tabs[1]['title'] = 'Delivery <a href="/d">info</a>';
    return $tabs;
});
$test->same(fceFilterRowTitles($html), ['Description', 'Delivery info'], 'a renamed saved tab shows its new title in the row');
preg_match_all('#<div class="fct-tab__header">(.*?)</div>#s', $html, $headers);
$test->same(array_map(function ($h) { return trim(wp_strip_all_tags($h)); }, $headers[1]), ['Description', 'Delivery info'], 'and in its own header, which the accordion shows');
$test->check(strpos($html, 'href="/d"') === false && strpos($html, 'Shipping body') !== false, 'links are removed from the new title, and the tab keeps its content');

$html = fceFilterTabsHtml(fceFilterTabsData('ft9', [['Description', 'Description body'], ['Shipping', 'Shipping body'], ['Care', 'Care body']]), function ($tabs) {
    $tabs[1]['title'] = '&nbsp;';
    $tabs[2]['title'] = "  \n ";
    return $tabs;
});
$test->same(fceFilterRowTitles($html), ['Description'], 'a saved tab renamed to a blank title (&nbsp; or spaces) is left out');
$test->check(strpos($html, 'Shipping body') === false && strpos($html, 'Care body') === false, 'and so is its content');

$html = fceFilterTabsHtml(fceFilterTabsData('ft4', [['Description', 'Description body'], ['Mobile', 'Mobile body', ['hide_mobile' => 'hidden-mobile']]]), function ($tabs) {
    return array_reverse($tabs);
});
$test->same(fceFilterRowTitles($html), ['Mobile', 'Description'], 'reordered tabs print in the new order');
$test->check((bool) preg_match('#<div class="fct-tabs__nav-item is-active elementor-hidden-mobile">Mobile</div>#', $html)
    && (bool) preg_match('#<div class="fct-tab is-active elementor-hidden-mobile"><div class="fct-tab__header">Mobile#', $html)
    && substr_count($html, 'is-active') === 2, 'the new first tab is open, and a moved tab keeps its "Hide On" classes on its row title');

// A Tabs widget inside a tab: each widget filters its own tabs.
$inner = fceFilterTabsData('in5', [['Inner 1', 'Inner body 1'], ['Inner 2', 'Inner body 2']]);
$html = fceFilterTabsHtml(fceFilterTabsData('ft5', [['Outer 1', $inner], ['Outer 2', 'Outer body 2']]), function ($tabs) {
    $tabs[] = ['title' => 'Added', 'content' => '<p>Added body</p>'];
    return $tabs;
});
$test->same(fceFilterRowTitles($html), ['Outer 1', 'Outer 2', 'Added', 'Inner 1', 'Inner 2', 'Added'], 'nested Tabs: each widget gets and filters only its own tabs');

$html = fceFilterTabsHtml(fceFilterTabsData('ft8', $saved), function () { return null; });
$test->same(trim(wp_strip_all_tags($html)), '', 'a wrong return value prints nothing and breaks nothing');

$test->same(
    array_map([\FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support\TabsMarkup::class, 'openTab'], ["\n<div class=\"fct-tab x\">", '<DIV id="a" class="mine fct-tab">', '<div data-class="fct-tab" class="other">']),
    ["\n<div class=\"fct-tab is-active x\">", '<DIV id="a" class="mine fct-tab is-active">', '<div data-class="fct-tab" class="other">'],
    'the first tab opens in HTML a listener built too, and only its class attribute changes'
);

$html = fceFilterTabsHtml(fceFilterTabsData('ft6', $saved), function () { return []; });
$test->same(trim(wp_strip_all_tags($html)), '', 'with every tab removed, nothing prints');

$html = fceFilterTabsHtml(fceFilterTabsData('ft7', []), function ($tabs) {
    $tabs[] = ['title' => 'Only added', 'content' => '<p>Only body</p>'];
    return $tabs;
});
$test->same(fceFilterRowTitles($html), ['Only added'], 'a widget with no saved tab can still get a tab from the filter, as the core block');

$test->finish();
