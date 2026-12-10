<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets;

use Elementor\Controls_Manager;
use Elementor\Modules\NestedElements\Base\Widget_Nested_Base;
use Elementor\Repeater;
use FluentCart\App\Vite;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support\TabsMarkup;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * FluentCart Tabs: the core Tabs block for Elementor. A nested widget like Elementor's own Tabs: the titles come
 * from the panel list, and each tab's content is a container that takes any widgets.
 */
class TabsWidget extends Widget_Nested_Base
{
    // The server opens the first tab; on a device that hides it ("Hide On"), open the first tab shown instead.
    // After core's script: it is a module, which runs before DOMContentLoaded.
    const OPEN_SHOWN_TAB_JS = <<<'JS'
(function () {
    function openShown() {
        document.querySelectorAll('.elementor-widget-fluent_cart_tabs > .fct-tabs').forEach(function (root) {
            var shown = Array.prototype.filter.call(root.children, function (el) {
                return el.classList.contains('fct-tab') && el.getClientRects().length > 0;
            });
            var open = root.querySelector(':scope > .fct-tab.is-active');
            var header = shown.length && shown.indexOf(open) === -1 && shown[0].querySelector(':scope > .fct-tab__header');
            if (header) {
                header.click();
            }
        });
    }
    document.addEventListener('DOMContentLoaded', function () {
        openShown();
        // A Tabs widget in a closed tab has no shown tab yet: check again once it shows (its outer tab opens).
        if (window.ResizeObserver) {
            var resize = new ResizeObserver(openShown);
            document.querySelectorAll('.elementor-widget-fluent_cart_tabs > .fct-tabs').forEach(function (root) {
                resize.observe(root);
            });
        }
    });
    window.addEventListener('resize', openShown);
})();
JS;

    public function get_name()
    {
        return 'fluent_cart_tabs';
    }

    public function get_title()
    {
        return esc_html__('Tabs', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-tabs fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart'];
    }

    public function get_keywords()
    {
        return ['tabs', 'accordion', 'fluent', 'cart'];
    }

    public function show_in_panel(): bool
    {
        return \Elementor\Plugin::$instance->experiments->is_feature_active('nested-elements');
    }

    // Not cached: render() loads core's Tabs files, and the printed tabs can change with core's tabs filter.
    protected function is_dynamic_content(): bool
    {
        return true;
    }

    // The tabs markup is its own wrapper, as in Elementor's nested widgets.
    public function has_widget_inner_wrapper(): bool
    {
        return false;
    }

    protected function tab_container(int $number): array
    {
        return [
            'elType'   => 'container',
            'settings' => [
                /* translators: %d: tab number */
                '_title'        => sprintf(__('Tab #%d', 'fluent-cart-elementor-blocks'), $number),
                'content_width' => 'full',
            ],
        ];
    }

    protected function get_default_children_elements()
    {
        return [$this->tab_container(1), $this->tab_container(2)];
    }

    protected function get_default_repeater_title_setting_key()
    {
        return 'tab_title';
    }

    protected function get_default_children_title()
    {
        /* translators: %d: tab number */
        return esc_html__('Tab #%d', 'fluent-cart-elementor-blocks');
    }

    protected function get_default_children_placeholder_selector()
    {
        return '.fct-tabs';
    }

    // Each tab's container goes inside its own .fct-tab, after the title, as core's markup needs.
    protected function get_default_children_container_placeholder_selector()
    {
        return '.fct-tab';
    }

    protected function get_initial_config()
    {
        // Interlaced: the editor puts each tab's container inside its own .fct-tab (only with improved repeaters).
        return array_merge(parent::get_initial_config(), [
            'support_improved_repeaters' => true,
            'target_container'           => ['.fct-tabs'],
            'node'                       => 'div',
            'is_interlaced'              => true,
        ]);
    }

    protected function register_controls()
    {
        $this->start_controls_section('section_tabs', [
            'label' => esc_html__('Tabs', 'fluent-cart-elementor-blocks'),
        ]);

        $repeater = new Repeater();
        $repeater->add_control('tab_title', [
            'label'       => esc_html__('Title', 'fluent-cart-elementor-blocks'),
            'type'        => Controls_Manager::TEXT,
            'default'     => esc_html__('Tab Title', 'fluent-cart-elementor-blocks'),
            'label_block' => true,
            'dynamic'     => ['active' => true],
        ]);

        $this->add_control('tabs', [
            'label'       => esc_html__('Tab Items', 'fluent-cart-elementor-blocks'),
            'type'        => Controls_Manager::REPEATER,
            'fields'      => $repeater->get_controls(),
            'default'     => [
                ['tab_title' => esc_html__('Tab 1', 'fluent-cart-elementor-blocks')],
                ['tab_title' => esc_html__('Tab 2', 'fluent-cart-elementor-blocks')],
            ],
            'title_field' => '{{{ tab_title }}}',
            'button_text' => esc_html__('Add Tab', 'fluent-cart-elementor-blocks'),
        ]);

        $this->end_controls_section();
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();
        $tabs = [];
        $saved = [];

        foreach ((array) ($settings['tabs'] ?? []) as $index => $item) {
            $title = self::titleHtml((string) ($item['tab_title'] ?? ''));
            $hidden = $this->hiddenClasses($index);
            // Like the core block: a tab with no title a visitor can click, or hidden on every device, is left out.
            if ($title === '' || $hidden === null) {
                continue;
            }

            ob_start();
            $this->printTabContent($index);
            $content = (string) ob_get_clean();
            // And so is one whose container prints nothing (e.g. hidden by a display condition).
            if (trim($content) === '') {
                continue;
            }

            $html = '<div class="fct-tab' . $hidden . '"><div class="fct-tab__header">' . $title . '</div>' . $content . '</div>';
            $tabs[] = ['title' => TabsMarkup::rowTitle($title), 'html' => $html];
            $saved[md5($html)] = ['title' => end($tabs)['title'], 'header' => $title, 'hidden' => $hidden];
        }

        // Core's filter, shaped like the Bricks one: surface says where, block is null outside Gutenberg, and the
        // widget's CSS classes stand in for the block's className, so one snippet targets either.
        $tabs = TabsMarkup::filterTabs($tabs, [
            'surface'    => 'tabs-elementor',
            'attributes' => ['className' => (string) ($settings['_css_classes'] ?? '')],
            'block'      => null,
        ], $saved);

        // Like the core block: with no tab to open, nothing prints.
        if (!$tabs) {
            return;
        }

        $titles = '';
        $html = '';
        foreach ($tabs as $n => $tab) {
            $titles .= '<div class="fct-tabs__nav-item' . ($n === 0 ? ' is-active' : '') . $tab['hidden'] . '">' . $tab['title'] . '</div>';
            $html .= $n === 0 ? TabsMarkup::openTab($tab['html']) : $tab['html'];
        }

        // Core's Tabs block files, under its handle, so a page with both loads them once. In render(), not
        // get_style_depends(): Elementor remembers a page's widget files after the first visit and stops asking.
        Vite::enqueueStyle('fluent-cart-tabs', 'public/tabs/style/tabs.scss');
        Vite::enqueueScript('fluent-cart-tabs', 'public/tabs/tabs.js', [], null, true);
        if (!wp_style_is('fluent-cart-elementor-tabs', 'enqueued')) {
            wp_register_style('fluent-cart-elementor-tabs', false, ['fluent-cart-tabs'], FLUENTCART_ELEMENTOR_BLOCKS_VERSION);
            wp_enqueue_style('fluent-cart-elementor-tabs');
            wp_add_inline_style('fluent-cart-elementor-tabs', ElementorIntegration::TABS_CONTAINER_CSS . self::hiddenTitleCss());
            // Its own handle: core prints its module tag alone, without inline scripts.
            wp_register_script('fluent-cart-elementor-tabs', false, [], FLUENTCART_ELEMENTOR_BLOCKS_VERSION, true);
            wp_enqueue_script('fluent-cart-elementor-tabs');
            wp_add_inline_script('fluent-cart-elementor-tabs', self::OPEN_SHOWN_TAB_JS);
        }
        ?>
        <div class="fct-tabs"><div class="fct-tabs__nav"><?php echo $titles; ?></div><?php echo $html; ?></div>
        <?php
    }

    // The tab's container, marked as the tab's content for core's CSS and script.
    private function printTabContent(int $index): void
    {
        $children = $this->get_children();
        if (empty($children[$index])) {
            return;
        }

        $mark = function ($shouldRender, $container) use ($children, $index) {
            if ($container === $children[$index]) {
                $container->add_render_attribute('_wrapper', 'class', 'fct-tab__content');
            }

            return $shouldRender;
        };

        add_filter('elementor/frontend/container/should_render', $mark, 10, 2);
        $children[$index]->print_element();
        remove_filter('elementor/frontend/container/should_render', $mark, 10);
    }

    // Elementor's "Hide On" classes of the tab's container, for the whole tab and its row title: a tab hidden on a
    // device loses its title there too. Null when it is hidden on every device.
    private function hiddenClasses(int $index): ?string
    {
        $children = $this->get_children();
        if (empty($children[$index])) {
            return '';
        }

        $devices = \Elementor\Plugin::$instance->breakpoints->get_active_devices_list();
        $classes = '';
        foreach ($devices as $device) {
            if ($children[$index]->get_settings('hide_' . $device)) {
                $classes .= ' elementor-hidden-' . $device;
            }
        }

        return substr_count($classes, ' ') === count($devices) ? null : $classes;
    }

    // Hides a row title on the devices its tab is hidden on. Elementor's own hide rule loses to core's row style,
    // so the same rule again, per device, with the site's Elementor breakpoints.
    private static function hiddenTitleCss(): string
    {
        $breakpoints = \Elementor\Plugin::$instance->breakpoints;
        $keys = array_keys($breakpoints->get_active_breakpoints());
        $widescreen = $breakpoints->get_active_breakpoints('widescreen');
        $css = '';
        foreach ($breakpoints->get_active_devices_list() as $device) {
            $min = $device === ($keys[0] ?? '') ? 0 : $breakpoints->get_device_min_breakpoint($device);
            if ($device === 'desktop') {
                $max = $widescreen ? $widescreen->get_value() - 1 : 0;
            } else {
                $max = $device === 'widescreen' ? 0 : $breakpoints->get_active_breakpoints($device)->get_value();
            }

            $query = array_filter([$min ? '(min-width:' . $min . 'px)' : '', $max ? '(max-width:' . $max . 'px)' : '']);
            $rule = '.fct-tabs > .fct-tabs__nav > .fct-tabs__nav-item.elementor-hidden-' . $device . '{display:none}';
            $css .= $query ? '@media ' . implode(' and ', $query) . '{' . $rule . '}' : $rule;
        }

        return $css;
    }

    // A title is text: links are removed (it becomes a button), and one with nothing to click prints nothing.
    private static function titleHtml(string $title): string
    {
        // Links first, with core's pattern (a > inside a quoted attribute does not end the tag): kses would misread it.
        $title = wp_kses_post(TabsMarkup::stripLinks($title));

        return TabsMarkup::hasTitle($title) ? $title : '';
    }

    // A tab added in the panel: the editor adds this and puts the new container inside it.
    // Elementor needs the binding config to show a title typed in the panel.
    protected function content_template_single_repeater_item()
    {
        ?>
        <div class="fct-tab">
            <div class="fct-tab__header" data-binding-type="repeater-item" data-binding-repeater-name="tabs" data-binding-setting="tab_title" data-binding-config='{"tab_title":{"editType":"text"}}' data-binding-index="{{ view.collection.length + 1 }}">{{{ data.tab_title }}}</div>
        </div>
        <?php
    }

    protected function content_template()
    {
        ?>
        <div class="fct-tabs fct-tabs--editor">
            <# _.each( settings.tabs, function( item, index ) { #>
            <div class="fct-tab">
                <div class="fct-tab__header" data-binding-type="repeater-item" data-binding-repeater-name="tabs" data-binding-setting="tab_title" data-binding-config='{"tab_title":{"editType":"text"}}' data-binding-index="{{ index + 1 }}">{{{ item.tab_title }}}</div>
            </div>
            <# } ); #>
        </div>
        <?php
    }
}
