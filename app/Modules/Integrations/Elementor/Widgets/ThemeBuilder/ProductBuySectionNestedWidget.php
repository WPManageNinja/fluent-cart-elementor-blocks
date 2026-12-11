<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Modules\NestedElements\Base\Widget_Nested_Base;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCart\App\Services\Renderer\RenderHelper;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\NestedProductParentTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductBuySectionTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Buy Section as the core block: empty, it prints its own layout; with widgets in its container, those are the
 * layout, inside the section's root (the variation script binds per root), rendered with the section's product.
 */
class ProductBuySectionNestedWidget extends Widget_Nested_Base
{
    use ProductWidgetTrait;
    use ProductBuySectionTrait;
    use NestedProductParentTrait;

    const PARENT = 'buy_section';

    // The editor puts the section's container in here; the editor script renders this widget on the server.
    const CHILDREN_SLOT = '<div class="fct-buy-section-elementor-children"></div>';

    // Not cached: it shows the current product.
    protected function is_dynamic_content(): bool
    {
        return true;
    }

    // One container, empty: a section dropped fresh shows the default layout, as the core block.
    protected function get_default_children_elements()
    {
        return [
            [
                'elType'   => 'container',
                'settings' => [
                    '_title'        => __('Buy Section Layout', 'fluent-cart-elementor-blocks'),
                    'content_width' => 'full',
                ],
            ],
        ];
    }

    protected function get_default_repeater_title_setting_key()
    {
        return '';
    }

    protected function get_default_children_title()
    {
        return esc_html__('Buy Section Layout', 'fluent-cart-elementor-blocks');
    }

    protected function get_default_children_placeholder_selector()
    {
        return '.fct-buy-section-elementor-children';
    }

    protected function register_controls()
    {
        $this->registerBuySectionControls(__('Add widgets to the section to build your own layout. Leave it empty to show the default layout.', 'fluent-cart-elementor-blocks'));
    }

    protected function render()
    {
        $isEditor = \Elementor\Plugin::$instance->editor->is_edit_mode();
        $slot = $isEditor ? self::CHILDREN_SLOT : '';

        // Two sections would bind the same product's controls twice, as core.
        if ($this->insideBuySection()) {
            $this->renderPlaceholder(__('A Buy Section cannot go inside another Buy Section.', 'fluent-cart-elementor-blocks'));
            echo $slot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant markup
            return;
        }

        if (!$this->hasLayoutWidgets()) {
            $this->renderDefaultBuySection();
            echo $slot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant markup
            return;
        }

        $product = $this->getProduct($this->get_settings_for_display());
        if (!$product) {
            $this->renderPlaceholder(__('Please select a product or use this widget inside a product template.', 'fluent-cart-elementor-blocks'));
            echo $slot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant markup
            return;
        }

        AssetLoader::loadSingleProductAssets();
        do_action('fluent_cart/advanced_variation/enqueue_assets');

        $renderer = new ProductRenderer($product);
        if (!$renderer->canRenderBuySection()) {
            echo $slot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant markup
            return;
        }

        echo '<div class="fluentcart-product-buy-section">';
        $renderer->renderBuySectionWrapperStart();
        if ($isEditor) {
            echo $slot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant markup
        } else {
            $this->renderChildrenWithProduct($product);
        }
        $renderer->renderBuySectionWrapperEnd();
        echo '</div>';
    }

    // The editor renders this widget alone; its script says whether a Buy Section is around it.
    private function insideBuySection(): bool
    {
        if (RenderHelper::parentProduct('buy_section')) {
            return true;
        }
        $parents = $this->get_data('fctParents');

        return \Elementor\Plugin::$instance->editor->is_edit_mode() && is_array($parents) && isset($parents['buy_section']);
    }
}
