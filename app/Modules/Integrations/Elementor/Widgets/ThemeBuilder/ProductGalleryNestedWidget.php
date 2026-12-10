<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Modules\NestedElements\Base\Widget_Nested_Base;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCart\App\Services\Renderer\RenderHelper;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductGalleryTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Product Gallery as the core block: empty, it prints its own layout; with widgets in its container (Gallery Content,
 * Gallery Controls, at any depth), those are the layout, rendered with the gallery's product.
 */
class ProductGalleryNestedWidget extends Widget_Nested_Base
{
    use ProductWidgetTrait;
    use ProductGalleryTrait;

    // The editor puts the gallery's container in here; the editor script renders this widget on the server.
    const CHILDREN_SLOT = '<div class="fct-gallery-elementor-children"></div>';

    // Not cached: it shows the current product.
    protected function is_dynamic_content(): bool
    {
        return true;
    }

    // One container, empty: a gallery dropped fresh shows the default layout, as the core block.
    protected function get_default_children_elements()
    {
        return [
            [
                'elType'   => 'container',
                'settings' => [
                    '_title'        => __('Gallery Layout', 'fluent-cart-elementor-blocks'),
                    'content_width' => 'full',
                ],
            ],
        ];
    }

    // No repeater: the gallery always has its one container.
    protected function get_default_repeater_title_setting_key()
    {
        return '';
    }

    protected function get_default_children_title()
    {
        return esc_html__('Gallery Layout', 'fluent-cart-elementor-blocks');
    }

    protected function get_default_children_placeholder_selector()
    {
        return '.fct-gallery-elementor-children';
    }

    protected function register_controls()
    {
        $this->registerGallerySection(__('Add Gallery Content and Gallery Controls to the gallery to build your own layout; these settings then no longer apply. Leave it empty to show the default layout.', 'fluent-cart-elementor-blocks'));
    }

    protected function render()
    {
        $isEditor = \Elementor\Plugin::$instance->editor->is_edit_mode();
        $slot = $isEditor ? self::CHILDREN_SLOT : '';

        if (!$this->hasLayoutWidgets()) {
            $this->renderLayoutGallery();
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

        $renderer = new ProductRenderer($product);
        if (!$renderer->canRenderGallery()) {
            echo $slot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant markup
            return;
        }

        echo '<div class="fluentcart-product-gallery">';
        $renderer->renderGalleryWrapperStart([
            'thumb_position' => '',
            // Zoom is each Gallery Content's own setting here.
            'media_data'     => true,
        ]);
        if ($isEditor) {
            echo $slot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant markup
        } else {
            RenderHelper::renderWithProduct($product, function () {
                foreach ($this->get_children() as $child) {
                    $child->print_element();
                }
            }, 'product_gallery');
        }
        $renderer->renderGalleryWrapperEnd();
        echo '</div>';
    }

    // The editor opens with each widget's markup rendered here one by one, not through render(): give the
    // gallery's widgets its product there too.
    public function get_raw_data($with_html_content = false)
    {
        $product = $with_html_content ? $this->getProduct($this->get_settings_for_display()) : null;
        if (!$product) {
            return parent::get_raw_data($with_html_content);
        }

        return RenderHelper::renderWithProduct($product, function () {
            return parent::get_raw_data(true);
        }, 'product_gallery');
    }

    // As the core block's "has inner blocks": anything in the gallery's container.
    private function hasLayoutWidgets(): bool
    {
        foreach ($this->get_children() as $child) {
            if ($child->get_children()) {
                return true;
            }
        }

        return false;
    }
}
