<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use FluentCart\App\Modules\Templating\AssetLoader;
use FluentCart\App\Services\Renderer\PackageDescriptionRenderer;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\BuySectionChildTrait;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits\ProductWidgetTrait;

if (!defined('ABSPATH')) {
    exit;
}

class ProductPackageDescriptionWidget extends Widget_Base
{
    use ProductWidgetTrait;
    use BuySectionChildTrait;

    public function get_name()
    {
        return 'fluentcart_product_package_description';
    }

    public function get_title()
    {
        return esc_html__('Product Package Description', 'fluent-cart-elementor-blocks');
    }

    public function get_icon()
    {
        return 'eicon-info-box fluent-cart-widget-icon';
    }

    public function get_categories()
    {
        return ['fluent-cart-product'];
    }

    public function get_keywords()
    {
        return ['product', 'package', 'shipping', 'weight', 'dimensions', 'fluent'];
    }

    public static function registerPackageDescriptionStyleControls($widget, $selector = '{{WRAPPER}} .fct-package-description')
    {
        $widget->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name'     => 'package_label_typography',
                'label'    => esc_html__('Label Typography', 'fluent-cart-elementor-blocks'),
                'selector' => $selector . ' .fct-package-description__table th',
            ]
        );

        $widget->add_control(
            'package_label_color',
            [
                'label'     => esc_html__('Label Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $selector . ' .fct-package-description__table th' => 'color: {{VALUE}};',
                ],
            ]
        );

        $widget->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name'     => 'package_value_typography',
                'label'    => esc_html__('Value Typography', 'fluent-cart-elementor-blocks'),
                'selector' => $selector . ' .fct-package-description__table td',
            ]
        );

        $widget->add_control(
            'package_value_color',
            [
                'label'     => esc_html__('Value Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $selector . ' .fct-package-description__table td' => 'color: {{VALUE}};',
                ],
            ]
        );

        $widget->add_control(
            'package_border_color',
            [
                'label'     => esc_html__('Row Border Color', 'fluent-cart-elementor-blocks'),
                'type'      => Controls_Manager::COLOR,
                'selectors' => [
                    $selector . ' .fct-package-description__table th, ' . $selector . ' .fct-package-description__table td' => 'border-bottom-color: {{VALUE}};',
                ],
            ]
        );
    }

    protected function register_controls()
    {
        $this->start_controls_section(
            'content_section',
            [
                'label' => esc_html__('Content', 'fluent-cart-elementor-blocks'),
                'tab'   => Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->registerProductSourceControls();
        $this->registerPinnedVariantControls();

        $this->add_control(
            'show_name',
            [
                'label'        => esc_html__('Show Package Name', 'fluent-cart-elementor-blocks'),
                'type'         => Controls_Manager::SWITCHER,
                'label_on'     => esc_html__('Yes', 'fluent-cart-elementor-blocks'),
                'label_off'    => esc_html__('No', 'fluent-cart-elementor-blocks'),
                'return_value' => 'yes',
                'default'      => 'yes',
                'separator'    => 'before',
            ]
        );

        $this->add_control(
            'show_dimensions',
            [
                'label'        => esc_html__('Show Dimensions', 'fluent-cart-elementor-blocks'),
                'type'         => Controls_Manager::SWITCHER,
                'label_on'     => esc_html__('Yes', 'fluent-cart-elementor-blocks'),
                'label_off'    => esc_html__('No', 'fluent-cart-elementor-blocks'),
                'return_value' => 'yes',
                'default'      => 'yes',
            ]
        );

        $this->add_control(
            'show_product_weight',
            [
                'label'        => esc_html__('Show Product Weight', 'fluent-cart-elementor-blocks'),
                'type'         => Controls_Manager::SWITCHER,
                'label_on'     => esc_html__('Yes', 'fluent-cart-elementor-blocks'),
                'label_off'    => esc_html__('No', 'fluent-cart-elementor-blocks'),
                'return_value' => 'yes',
                'default'      => 'yes',
            ]
        );

        $this->add_control(
            'show_total_weight',
            [
                'label'        => esc_html__('Show Shipping Weight', 'fluent-cart-elementor-blocks'),
                'type'         => Controls_Manager::SWITCHER,
                'label_on'     => esc_html__('Yes', 'fluent-cart-elementor-blocks'),
                'label_off'    => esc_html__('No', 'fluent-cart-elementor-blocks'),
                'return_value' => 'yes',
                'default'      => 'yes',
            ]
        );

        $this->end_controls_section();

        // Style Section
        $this->start_controls_section(
            'package_style_section',
            [
                'label' => esc_html__('Style', 'fluent-cart-elementor-blocks'),
                'tab'   => Controls_Manager::TAB_STYLE,
            ]
        );

        static::registerPackageDescriptionStyleControls($this);

        $this->end_controls_section();
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();
        // In a Buy Section, at any depth, the section's product: its picker switches the package.
        $section = $this->enclosingBuySectionProduct();
        $product = $section ?: $this->getProduct($settings);

        if (!$product) {
            $this->renderPlaceholder(__('Please select a product or use this widget inside a product template.', 'fluent-cart-elementor-blocks'));
            return;
        }

        AssetLoader::loadSingleProductAssets();

        $showName          = ($settings['show_name'] ?? 'yes') === 'yes';
        $showDimensions    = ($settings['show_dimensions'] ?? 'yes') === 'yes';
        $showProductWeight = ($settings['show_product_weight'] ?? 'yes') === 'yes';
        $showTotalWeight   = ($settings['show_total_weight'] ?? 'yes') === 'yes';

        $variant = $section ? null : $this->pinnedVariant($product, $settings);

        ob_start();
        // Every variant's package; the pinned one shows first, else the product's starting variant.
        (new PackageDescriptionRenderer($product))->renderPackageDescription('', $showName, $showDimensions, $showProductWeight, $showTotalWeight, null, $variant);
        $content = ob_get_clean();

        if ($content === '') {
            return;
        }

        // The pinned mark keeps page load from switching it; a shopper's pick still does.
        $pinned = $variant ? ' data-fct-pinned-variant="' . esc_attr($variant->id) . '"' : '';
        echo '<div class="fluentcart-product-package-description" data-product-id="' . esc_attr($product->ID) . '"' . $pinned . '>' . $content . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above; core's markup
    }
}
