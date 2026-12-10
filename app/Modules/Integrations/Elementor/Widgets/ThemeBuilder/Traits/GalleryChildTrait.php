<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits;

use FluentCart\App\Services\Renderer\RenderHelper;

if (!defined('ABSPATH')) {
    exit;
}

// Gallery Content and Gallery Controls: parts of a Product Gallery, which gives them its product.
trait GalleryChildTrait
{
    /**
     * The gallery's product. Outside a gallery: null on the storefront. The editor renders a widget alone, so there
     * it prints the notice and previews the gallery's product (else the page's), and the editor CSS shows the one
     * that fits where it sits.
     *
     * @return \FluentCart\App\Models\Product|null
     */
    protected function galleryProduct(string $notice)
    {
        $product = RenderHelper::parentProduct('product_gallery');
        if (!$product && \Elementor\Plugin::$instance->editor->is_edit_mode()) {
            $this->renderPlaceholder($notice, 'fct-gallery-child-notice');
            $product = $this->editorParentProduct('product_gallery') ?: fluent_cart_get_current_product() ?: $this->getPreviewProduct();
        }

        if ($product) {
            $product->loadMissing(['detail', 'variants']);
        }

        return $product;
    }
}
