<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Controls;

use Elementor\Base_Data_Control;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The block's Product attributes picker: chosen terms as chips in a search box, attributes with their terms, 50 at a
 * time, from core's own routes. No Elementor control can page, search by term and keep the shop's limits, so
 * attribute-terms-control.js draws it into this control's mount. Saves the block's selection as JSON.
 */
class AttributeTermsControl extends Base_Data_Control
{
    const TYPE = 'fluent_attribute_terms';

    public function get_type()
    {
        return static::TYPE;
    }

    public function get_default_value()
    {
        return '';
    }

    protected function get_default_settings()
    {
        return array_merge(parent::get_default_settings(), [
            'label_block' => true,
            // The shop's limits ({groups, terms}), the attribute library's link and the picker's strings, keyed by
            // their English text. Set by the widget.
            'limits'      => [],
            'manage_url'  => '',
            'strings'     => [],
        ]);
    }

    public function content_template()
    {
        ?>
        <div class="elementor-control-field">
            <div class="elementor-control-input-wrapper">
                <div class="fct-hp-attr-mount"></div>
            </div>
        </div>
        <?php
    }
}
