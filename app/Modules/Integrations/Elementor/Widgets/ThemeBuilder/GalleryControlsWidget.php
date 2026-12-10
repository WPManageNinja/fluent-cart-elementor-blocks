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
 * The core Gallery Controls block: the product's thumbnail strip. Inside a Product Gallery only.
 */
class GalleryControlsWidget extends Widget_Base
{
    use ProductWidgetTrait;
    use GalleryChildTrait;

    public function get_name()
    {
        return 'fluentcart_gallery_controls';
    }

    public function get_title()
    {
        return esc_html__('Gallery Controls', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-gallery-grid fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart-product'];
    }

    public function get_keywords()
    {
        return ['product', 'gallery', 'thumbnails', 'images', 'fluent'];
    }

    protected function register_controls()
    {
        $this->start_controls_section('content_section', [
            'label' => esc_html__('Content', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('orientation', [
            'label'   => esc_html__('Orientation', 'fluent-cart-elementor-blocks'),
            'type'    => Controls_Manager::SELECT,
            'default' => 'horizontal',
            'options' => [
                'horizontal' => esc_html__('Horizontal', 'fluent-cart-elementor-blocks'),
                'vertical'   => esc_html__('Vertical', 'fluent-cart-elementor-blocks'),
            ],
        ]);

        $this->add_control('thumbnails', [
            'label'   => esc_html__('Thumbnails', 'fluent-cart-elementor-blocks'),
            'type'    => Controls_Manager::SELECT,
            'default' => 'all',
            'options' => [
                'all'         => esc_html__('All images', 'fluent-cart-elementor-blocks'),
                'by-variants' => esc_html__('Selected variation only', 'fluent-cart-elementor-blocks'),
            ],
        ]);

        $this->add_control('scrollable_thumbs', [
            'label'        => esc_html__('Scrollable Thumbnails', 'fluent-cart-elementor-blocks'),
            'type'         => Controls_Manager::SWITCHER,
            'label_on'     => esc_html__('Yes', 'fluent-cart-elementor-blocks'),
            'label_off'    => esc_html__('No', 'fluent-cart-elementor-blocks'),
            'return_value' => 'yes',
            'default'      => '',
        ]);

        $this->add_control('max_thumbnails', [
            'label'       => esc_html__('Max Thumbnails', 'fluent-cart-elementor-blocks'),
            'type'        => Controls_Manager::NUMBER,
            'min'         => 1,
            'step'        => 1,
            'default'     => '',
            'description' => esc_html__('Leave empty for no limit. Excess images accessible via "See More" button.', 'fluent-cart-elementor-blocks'),
        ]);

        $this->end_controls_section();

        // Core's variables on the strip, as the block's settings; unset, the store's colours show.
        $this->start_controls_section('controls_style_section', [
            'label' => esc_html__('Thumbnails', 'fluent-cart-elementor-blocks'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $selector = '{{WRAPPER}} .fct-gallery-thumb-controls';

        $this->add_responsive_control('controls_thumb_size', [
            'label'      => esc_html__('Thumbnail Size', 'fluent-cart-elementor-blocks'),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => ['px', 'em', 'rem'],
            'range'      => ['px' => ['min' => 24, 'max' => 240]],
            'selectors'  => [$selector => '--fct-gallery-thumb-size: {{SIZE}}{{UNIT}};'],
        ]);

        $this->add_responsive_control('controls_gap', [
            'label'      => esc_html__('Gap', 'fluent-cart-elementor-blocks'),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => ['px', 'em', 'rem'],
            'selectors'  => [$selector => 'gap: {{SIZE}}{{UNIT}};'],
        ]);

        $this->add_responsive_control('controls_border_radius', [
            'label'      => esc_html__('Border Radius', 'fluent-cart-elementor-blocks'),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => ['px', 'em', 'rem', '%'],
            'selectors'  => [$selector => '--fct-container-radius: {{SIZE}}{{UNIT}};'],
        ]);

        $this->add_control('controls_border_color', [
            'label'     => esc_html__('Border Color', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::COLOR,
            'default'   => '',
            'selectors' => [$selector => '--fct-single-product-border-color: {{VALUE}};'],
        ]);

        $this->add_control('controls_active_border_color', [
            'label'     => esc_html__('Active Border Color', 'fluent-cart-elementor-blocks'),
            'type'      => Controls_Manager::COLOR,
            'default'   => '',
            'selectors' => [$selector => '--fct-single-product-active-border-color: {{VALUE}};'],
        ]);

        $this->end_controls_section();
    }

    protected function render()
    {
        $product = $this->galleryProduct(__('Put Gallery Controls inside a Product Gallery.', 'fluent-cart-elementor-blocks'));
        if (!$product) {
            return;
        }

        $settings = $this->get_settings_for_display();
        $attributes = ($settings['orientation'] ?? '') === 'vertical' ? 'class="is-vertical" ' : '';
        $attributes .= 'data-scrollable-thumbs="' . (($settings['scrollable_thumbs'] ?? '') === 'yes' ? 'yes' : 'no') . '"';
        $max = absint($settings['max_thumbnails'] ?? 0);
        $mode = ($settings['thumbnails'] ?? '') === 'by-variants' ? 'by-variants' : 'all';

        (new ProductRenderer($product))->renderGalleryThumbControls($max ?: null, $attributes, $mode);
    }
}
