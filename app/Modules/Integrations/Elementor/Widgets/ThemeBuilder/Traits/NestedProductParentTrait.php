<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Widgets\ThemeBuilder\Traits;

use FluentCart\App\Services\Renderer\RenderHelper;

if (!defined('ABSPATH')) {
    exit;
}

// A nested widget that gives the widgets in its container its product, as core's parent blocks (static::PARENT).
trait NestedProductParentTrait
{
    // The editor opens with each widget's markup rendered here one by one, not through render(): give the
    // widgets inside their parent's product there too.
    public function get_raw_data($with_html_content = false)
    {
        $product = $with_html_content ? $this->getProduct($this->get_settings_for_display()) : null;
        if (!$product) {
            return parent::get_raw_data($with_html_content);
        }

        return RenderHelper::renderWithProduct($product, function () {
            return parent::get_raw_data(true);
        }, static::PARENT);
    }

    protected function renderChildrenWithProduct($product)
    {
        RenderHelper::renderWithProduct($product, function () {
            foreach ($this->get_children() as $child) {
                $child->print_element();
            }
        }, static::PARENT);
    }

    // As the core block's "has inner blocks": anything in the widget's container.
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
