<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductGalleryTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

class ProductGalleryWidget extends Widget_Base
{
    use ProductWidgetTrait;
    use ProductGalleryTrait;

    public static function registerGalleryContentControls($widget)
    {
        $widget->add_control(
            'thumb_position',
            [
                'label'   => esc_html__('Thumbnail Position', 'fluent-cart-elementor-blocks'),
                'type'    => Controls_Manager::SELECT,
                'default' => 'bottom',
                'options' => [
                    'bottom' => esc_html__('Bottom', 'fluent-cart-elementor-blocks'),
                    'left'   => esc_html__('Left', 'fluent-cart-elementor-blocks'),
                    'right'  => esc_html__('Right', 'fluent-cart-elementor-blocks'),
                    'top'    => esc_html__('Top', 'fluent-cart-elementor-blocks'),
                ],
            ]
        );

        // A new key: the old `thumbnail_mode` control saved 'horizontal'/'vertical',
        // which core would read as "Selected variation only".
        $widget->add_control(
            'thumbnails',
            [
                'label'   => esc_html__('Thumbnails', 'fluent-cart-elementor-blocks'),
                'type'    => Controls_Manager::SELECT,
                'default' => 'all',
                'options' => [
                    'all'         => esc_html__('All images', 'fluent-cart-elementor-blocks'),
                    'by-variants' => esc_html__('Selected variation only', 'fluent-cart-elementor-blocks'),
                ],
            ]
        );

        $widget->add_control(
            'enable_image_zoom',
            [
                'label'        => esc_html__('Enable image zoom', 'fluent-cart-elementor-blocks'),
                'type'         => Controls_Manager::SWITCHER,
                'label_on'     => esc_html__('Yes', 'fluent-cart-elementor-blocks'),
                'label_off'    => esc_html__('No', 'fluent-cart-elementor-blocks'),
                'return_value' => 'yes',
                'default'      => 'yes',
            ]
        );

        $widget->add_control(
            'scrollable_thumbs',
            [
                'label'        => esc_html__('Scrollable Thumbnails', 'fluent-cart-elementor-blocks'),
                'type'         => Controls_Manager::SWITCHER,
                'label_on'     => esc_html__('Yes', 'fluent-cart-elementor-blocks'),
                'label_off'    => esc_html__('No', 'fluent-cart-elementor-blocks'),
                'return_value' => 'yes',
                'default'      => '',
                'description'  => esc_html__('Enable scrolling when thumbnails exceed the main image dimensions.', 'fluent-cart-elementor-blocks'),
            ]
        );

        $widget->add_control(
            'max_thumbnails',
            [
                'label'       => esc_html__('Max Thumbnails', 'fluent-cart-elementor-blocks'),
                'type'        => Controls_Manager::NUMBER,
                'min'         => 1,
                'step'        => 1,
                'default'     => '',
                'description' => esc_html__('Leave empty for no limit. Excess images accessible via "See More" button.', 'fluent-cart-elementor-blocks'),
            ]
        );
    }

    // Product Info registers the same controls, so it renders through this too.
    public static function galleryRenderArgs($settings)
    {
        return [
            'thumb_position'    => $settings['thumb_position'] ?: 'bottom',
            'thumbnail_mode'    => ($settings['thumbnails'] ?? '') === 'by-variants' ? 'by-variants' : 'all',
            'scrollable_thumbs' => !empty($settings['scrollable_thumbs']) ? 'yes' : 'no',
            'max_thumbnails'    => !empty($settings['max_thumbnails']) ? (int) $settings['max_thumbnails'] : null,
            'enable_zoom'       => ($settings['enable_image_zoom'] ?? 'yes') === 'yes' ? 'yes' : 'no',
        ];
    }

    protected function register_controls()
    {
        $this->registerGallerySection();
    }

    protected function render()
    {
        $this->renderLayoutGallery();
    }

    // A nested gallery's saved layout keeps its own type. With Flexbox Container off there is none, and the editor
    // fails to load on a child it can't build, so the layout is skipped.
    protected function _get_default_child_type(array $element_data)
    {
        return \Elementor\Plugin::$instance->elements_manager->get_element_types($element_data['elType'] ?? '') ?: false;
    }
}
