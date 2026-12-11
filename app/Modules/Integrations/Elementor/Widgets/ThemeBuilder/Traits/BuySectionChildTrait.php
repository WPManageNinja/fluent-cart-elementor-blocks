<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits;

use FluentCart\App\Services\Renderer\RenderHelper;
use FluentCartElementorBlocks\App\Modules\Integrations\Elementor\ElementorIntegration;

if (!defined('ABSPATH')) {
    exit;
}

// Parts of a Buy Section, which gives them its product.
trait BuySectionChildTrait
{
    /**
     * For widgets that also work alone (Add to Cart, Buy Now): the section's product inside a Buy Section, else
     * null. In the editor, rendered alone, the editor script says whether it sits in one.
     *
     * @return \FluentCart\App\Models\Product|null
     */
    protected function enclosingBuySectionProduct()
    {
        // A core without parent products has no nested Buy Section either.
        if (!ElementorIntegration::canNestBuySection()) {
            return null;
        }

        $product = RenderHelper::parentProduct('buy_section');
        if (!$product) {
            $parents = $this->get_data('fctParents');
            if (!\Elementor\Plugin::$instance->editor->is_edit_mode() || !is_array($parents) || !array_key_exists('buy_section', $parents)) {
                return null;
            }
            $product = $this->editorParentProduct('buy_section') ?: fluent_cart_get_current_product() ?: $this->getPreviewProduct();
        }

        if ($product) {
            $product->loadMissing(['detail', 'variants']);
        }

        return $product;
    }
}
