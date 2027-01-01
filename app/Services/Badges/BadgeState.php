<?php

namespace FluentCartElementorBlocks\App\Services\Badges;

use FluentCart\Api\ModuleSettings;
use FluentCart\App\Helpers\Helper;
use FluentCart\App\Models\Product;
use FluentCart\App\Services\Renderer\ProductRenderer;
use FluentCart\Framework\Support\Arr;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Badge state (sale / sold-out) for the FluentCart Elementor widgets' Sale /
 * Sold Out badge overlays — computed WITHOUT core changes.
 *
 * Bridge-first: if FluentCart core ever ships a shared badge service
 * (\FluentCart\App\Services\ProductBadgeService), every answer is delegated
 * to it so all builders converge on one source with no addon release. Until
 * then the fallback reads the variant the product page starts on and the
 * storefront's stock rules, so a badge matches what the shopper is shown.
 */
class BadgeState
{
    /**
     * @param Product $product Expects variants (and detail) loaded.
     * @param string $priceSource 'default_variant' | 'best_discount'
     * @return array{is_on_sale: bool, discount_percent: int}
     */
    public static function saleState(Product $product, $priceSource = 'default_variant')
    {
        if (class_exists('\FluentCart\App\Services\ProductBadgeService')) {
            $state = \FluentCart\App\Services\ProductBadgeService::saleState($product, $priceSource);

            return [
                'is_on_sale'       => !empty($state['is_on_sale']),
                'discount_percent' => (int) Arr::get($state, 'discount_percent', 0),
            ];
        }

        $state = ['is_on_sale' => false, 'discount_percent' => 0];

        if (!$product->variants || $product->variants->isEmpty()) {
            return $state;
        }

        if ($priceSource === 'best_discount') {
            foreach (self::eligibleVariants($product) as $variant) {
                $discount = self::discountPercent($variant);
                if ($discount > 0) {
                    $state['is_on_sale'] = true;
                    if ($discount > $state['discount_percent']) {
                        $state['discount_percent'] = $discount;
                    }
                }
            }

            return $state;
        }

        $variant = self::startingVariant($product);

        if ($variant) {
            $discount = self::discountPercent($variant);
            if ($discount > 0) {
                $state['is_on_sale'] = true;
                $state['discount_percent'] = $discount;
            }
        }

        return $state;
    }

    /**
     * @param Product $product Expects detail loaded.
     * @return bool
     */
    public static function isOutOfStock(Product $product)
    {
        if (class_exists('\FluentCart\App\Services\ProductBadgeService')) {
            return (bool) \FluentCart\App\Services\ProductBadgeService::isOutOfStock($product);
        }

        if (!$product->detail) {
            return false;
        }

        // Core 2.3.4 and older has no stockAllowsSale(); use that core's own card rule.
        if (!method_exists($product, 'stockAllowsSale')) {
            return ModuleSettings::isActive('stock_management') && !$product->isStock();
        }

        return !$product->stockAllowsSale();
    }

    /**
     * Core's starting variant; on core 2.3.4 and older, the stored default else the first eligible variant.
     */
    public static function startingVariant(Product $product)
    {
        if (method_exists(ProductRenderer::class, 'startingVariant')) {
            return ProductRenderer::startingVariant($product);
        }

        $eligible = self::eligibleVariants($product);
        $storedId = $product->detail ? $product->detail->default_variation_id : null;

        $stored = $storedId ? $eligible->firstWhere('id', $storedId) : null;

        return $stored ?: $eligible->sortBy(function ($variant) {
            return is_null($variant->serial_index) ? PHP_INT_MAX : (int) $variant->serial_index;
        })->first();
    }

    /**
     * Variants the storefront selector actually exposes: active-only for
     * advanced variations (AdvancedVariationRenderer skips inactive
     * combinations), all variants otherwise.
     *
     * @param Product $product
     * @return \FluentCart\Framework\Support\Collection
     */
    private static function eligibleVariants(Product $product)
    {
        $isAdvanced = $product->detail
            && $product->detail->variation_type === Helper::PRODUCT_TYPE_ADVANCE_VARIATION;

        return $isAdvanced
            ? $product->variants->where('item_status', 'active')
            : $product->variants;
    }

    /**
     * Discount percent for one variant, clamped 0-100. 0 = not on sale.
     *
     * @param \FluentCart\App\Models\ProductVariation $variant
     * @return int
     */
    private static function discountPercent($variant)
    {
        if (!($variant->compare_price > $variant->item_price && $variant->compare_price > 0)) {
            return 0;
        }

        return (int) max(0, min(100, round((($variant->compare_price - $variant->item_price) / $variant->compare_price) * 100)));
    }
}
