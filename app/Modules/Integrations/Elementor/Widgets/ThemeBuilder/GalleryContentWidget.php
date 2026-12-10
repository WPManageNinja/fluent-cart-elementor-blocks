<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\GalleryChildTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The core Gallery Content block: the product's main image or video, with zoom and lightbox. Inside a Product Gallery only.
 */
class GalleryContentWidget extends Widget_Base
{
    use ProductWidgetTrait;
    use GalleryChildTrait;

    public function get_name()
    {
        return 'fluentcart_gallery_content';
    }

    public function get_title()
    {
        return esc_html__('Gallery Content', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-image fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart-product'];
    }

    public function get_keywords()
    {
        return ['product', 'gallery', 'image', 'zoom', 'fluent'];
    }

    protected function register_controls()
    {
        $this->start_controls_section('content_section', [
            'label' => esc_html__('Content', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('enable_image_zoom', [
            'label'        => esc_html__('Enable image zoom', 'fluent-cart-elementor-blocks'),
            'type'         => Controls_Manager::SWITCHER,
            'label_on'     => esc_html__('Yes', 'fluent-cart-elementor-blocks'),
            'label_off'    => esc_html__('No', 'fluent-cart-elementor-blocks'),
            'return_value' => 'yes',
            'default'      => 'yes',
        ]);

        // The image has no width of its own, so in a row container it shrinks to nothing: fill it, as Elementor's Video widget.
        $this->add_control('container_fill', [
            'type'      => Controls_Manager::HIDDEN,
            'default'   => 'yes',
            'selectors' => ['{{WRAPPER}}' => 'width: var(--container-widget-width); --flex-grow: var(--container-widget-flex-grow);'],
        ]);

        $this->end_controls_section();

        // Core's variables on the image box, as the block's settings; unset, the store's colours show.
        $this->start_controls_section('content_style_section', [
            'label' => esc_html__('Image Box', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $selector = '{{WRAPPER}} .fct-product-gallery-thumb';

        $this->add_responsive_control('content_border_radius', [
            'label'      => esc_html__('Border Radius', 'fluent-cart-elementor-blocks'),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => ['px', 'em', 'rem', '%'],
            'selectors'  => [$selector => '--fct-container-radius: {{SIZE}}{{UNIT}};'],
        ]);

        $this->add_responsive_control('content_border_width', [
            'label'      => esc_html__('Border Width', 'fluent-cart-elementor-blocks'),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => ['px', 'em', 'rem'],
            'selectors'  => [$selector => 'border-width: {{SIZE}}{{UNIT}};'],
        ]);

        $this->add_control('content_border_color', [
            'label'     => esc_html__('Border Color', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::COLOR,
            'default'   => '',
            'selectors' => [$selector => '--fct-single-product-border-color: {{VALUE}};'],
        ]);

        $this->add_control('content_background', [
            'label'     => esc_html__('Background', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::COLOR,
            'default'   => '',
            'selectors' => [$selector => 'background-color: {{VALUE}};'],
        ]);

        $this->end_controls_section();
    }

    protected function render()
    {
        $product = $this->galleryProduct(__('Put Gallery Content inside a Product Gallery.', 'fluent-cart-elementor-blocks'));
        if (!$product) {
            return;
        }

        $zoomOff = ($this->get_settings_for_display('enable_image_zoom') ?? 'yes') !== 'yes';

        (new ProductRenderer($product))->renderGalleryThumb($zoomOff ? 'data-enable-zoom="no"' : '');
    }
}
