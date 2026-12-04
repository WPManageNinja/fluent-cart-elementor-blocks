<?php
/**
 * The FluentCart Tabs widget prints the core Tabs block's markup on the page: the title row, each tab with its
 * title and its container as the tab's content, the first tab open, and core's Tabs files. Read-only.
 *
 * Usage:  bash tests/bin/run-all.sh smoke tabs-render
 */

require __DIR__ . '/../lib/assert.php';

use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\TabsWidget;

FceTest::requireLive('tests/smoke/tabs-render.php', ['\Elementor\Plugin', TabsWidget::class]);

$test = new FceTest('smoke/tabs-render');

if (!ElementorIntegration::canShowTabs()) {
    echo "  (skipped: this FluentCart has no Tabs block, or Elementor has no nested widgets)\n";
    $test->finish();
    // finish() only exits on a failure.
    exit(0);
}

$test->check(isset(\Elementor\Plugin::$instance->widgets_manager->get_widget_types()['fluent_cart_tabs']), 'the Tabs widget is registered');

// A Tabs widget: each tab is [title, text in its container, the container's own settings].
function fceTabsHtml(array $tabs): string
{
    $items = [];
    $containers = [];
    foreach ($tabs as $n => $tab) {
        $items[] = ['_id' => 'it' . $n, 'tab_title' => $tab[0]];
        $containers[] = [
            'id' => 'tc' . $n, 'elType' => 'container', 'isInner' => true, 'settings' => ($tab[2] ?? []) + ['content_width' => 'full'],
            'elements' => [['id' => 'tx' . $n, 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => ['editor' => '<p>' . $tab[1] . '</p>'], 'elements' => []]],
        ];
    }

    $widget = \Elementor\Plugin::$instance->elements_manager->create_element_instance([
        'id' => 'fctabs1', 'elType' => 'widget', 'widgetType' => 'fluent_cart_tabs', 'settings' => ['tabs' => $items], 'elements' => $containers,
    ]);

    ob_start();
    $widget->print_element();

    return (string) ob_get_clean();
}

function fceRowTitles(string $html): array
{
    preg_match_all('#<div class="fct-tabs__nav-item[^"]*">(.*?)</div>#s', $html, $m);

    return array_map(function ($title) { return trim(wp_strip_all_tags($title)); }, $m[1]);
}

// Other listeners on this site (a snippet) would change what this test sees.
remove_all_filters('fluent_cart/tabs/items');

wp_dequeue_style('fluent-cart-tabs');
wp_dequeue_script('fluent-cart-tabs');

$html = fceTabsHtml([['Description', 'Description body'], ['Shipping <a href="/x" title="a>b">info</a>', 'Shipping body'], ['  ', 'No title body']]);

$test->same(fceRowTitles($html), ['Description', 'Shipping info'], 'the title row has one title per tab with a title');
$test->same(preg_match_all('#<div class="fct-tab(?: is-active)?">#', $html), 2, 'a tab with no title is left out');
$test->check(strpos($html, 'No title body') === false, 'and so is its content');
$test->check(strpos($html, 'href="/x"') === false && strpos($html, 'b"&gt;') === false && strpos($html, 'b">info') === false, 'links are removed from titles, also with a > inside an attribute');
$test->check((bool) preg_match('#<div class="fct-tab is-active"><div class="fct-tab__header">Description</div><div class="fct-tab__content [^"]*e-con#', $html), "the first tab is open, its title then its container as the tab's content");
$test->check(strpos($html, 'Shipping body') !== false, 'every printed tab has its container');
$test->check(wp_style_is('fluent-cart-tabs', 'enqueued') && wp_script_is('fluent-cart-tabs', 'enqueued'), "core's Tabs CSS and script load");
$test->check(wp_style_is('fluent-cart-elementor-tabs', 'enqueued'), "the rule that keeps an open container's own display loads");
$test->check(strpos(ElementorIntegration::TABS_CONTAINER_CSS, '.elementor-widget-fluent_cart_tabs { width: 100%; }') !== false, 'the widget fills its container, so a row container does not shrink it to nothing');

$test->same(trim(wp_strip_all_tags(fceTabsHtml([[' ', 'Body']]))), '', 'with no tab to open, nothing prints');

// Core's title rules: a non-breaking space is no title, an image is one; the row copy of a title gets its own ids.
$html = fceTabsHtml([['&nbsp;', 'Space body'], ['<img src="/i.png" alt="">', 'Image body'], ['<span id="tt">Ids</span>', 'Ids body']]);
$test->check(strpos($html, 'Space body') === false && strpos($html, 'Image body') !== false, 'a title of only a non-breaking space is left out, an image title stays');
$test->check(substr_count($html, 'id="tt"') === 1 && substr_count($html, 'id="tt-row"') === 1, 'an id in a title is not repeated by its copy in the title row');

// A container hidden on every device, or one that prints nothing, leaves its tab out, as a hidden block does.
$all = [];
foreach (\Elementor\Plugin::$instance->breakpoints->get_active_devices_list() as $device) {
    $all['hide_' . $device] = 'hidden-' . $device;
}
$skip = function ($shouldRender, $container) { return $container->get_id() === 'tc2' ? false : $shouldRender; };
add_filter('elementor/frontend/container/should_render', $skip, 20, 2);
$html = fceTabsHtml([['Shown', 'Shown body'], ['Everywhere', 'Hidden body', $all], ['Condition', 'Condition body'], ['Mobile', 'Mobile body', ['hide_mobile' => 'hidden-mobile']]]);
remove_filter('elementor/frontend/container/should_render', $skip, 20);
$test->same(fceRowTitles($html), ['Shown', 'Mobile'], 'a tab hidden on every device and a tab whose container prints nothing are left out');
$test->check((bool) preg_match('#<div class="fct-tab elementor-hidden-mobile"><div class="fct-tab__header">Mobile#', $html), 'a tab hidden on one device hides there, its own title too');
$test->check(strpos($html, '<div class="fct-tabs__nav-item elementor-hidden-mobile">Mobile</div>') !== false
    && strpos(implode('', (array) wp_styles()->get_data('fluent-cart-elementor-tabs', 'after')), '.fct-tabs__nav-item.elementor-hidden-mobile{display:none}') !== false,
    'and so does its title in the row, with a rule that outranks core\'s row style');
$test->check(wp_script_is('fluent-cart-elementor-tabs', 'enqueued') && strpos(implode('', (array) wp_scripts()->get_data('fluent-cart-elementor-tabs', 'after')), 'openShown') !== false,
    'a script opens the first tab shown when the open one is hidden on the device');

$html = fceTabsHtml([['Gone', 'Gone body', $all], ['Next', 'Next body']]);
$test->check((bool) preg_match('#<div class="fct-tabs__nav-item is-active">Next</div>.*<div class="fct-tab is-active"><div class="fct-tab__header">Next#s', $html), 'with the first tab left out, the next one is open');

$test->finish();
