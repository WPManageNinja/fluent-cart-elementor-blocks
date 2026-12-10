/**
 * Sync standalone FluentCart product widgets with the active variation.
 *
 * Listens to core's `fluentCartSingleProductVariationChanged` event and
 * re-applies SKU, Stock, Package Description, variant price and gallery image
 * updates to widgets dropped as separate Elementor blocks in a Theme Builder
 * Single Product template, i.e. outside core's per-pricing-section scope.
 * Only the picked product's elements (nearest data-product-id) change; skips
 * elements core manages and related-products lists / product cards.
 * Add to Cart / Buy Now widgets keep their own variant, as in core.
 */
(function () {
    'use strict';

    var CORE_PRICING_SCOPE = '[data-fluent-cart-product-pricing-section]';
    var CORE_SUMMARY_SCOPE = '.fct-product-summary';
    var RELATED_LIST_SCOPE = '.fct-similar-product-list-container';
    var PRODUCT_CARD_SCOPE = '[data-fct-product-card]';

    function productOf(el) {
        var owner = el.closest('[data-product-id]');
        return owner ? owner.getAttribute('data-product-id') : '';
    }

    // Every synced widget wrapper carries its product id, so no id means no match.
    function ofProduct(el, productId) {
        return !!productId && productOf(el) === String(productId);
    }

    // Older core sends no productId; variation ids are unique store-wide.
    function productOfVariation(variationId) {
        var id = CSS.escape(String(variationId));
        var el = document.querySelector('[data-fluent-cart-product-variant][data-cart-id="' + id + '"], .fluent-cart-product-variation-content[data-variation-id="' + id + '"]');
        return el ? productOf(el) : '';
    }

    function shouldUpdate(el, productId) {
        if (!el) return false;
        // Core moves a pinned widget on a pick and leaves it on load; this event can't tell the two apart.
        if (el.closest('[data-fct-pinned-variant]')) return false;
        if (el.closest(CORE_PRICING_SCOPE)) return false;
        if (el.closest(CORE_SUMMARY_SCOPE)) return false;
        if (el.closest(RELATED_LIST_SCOPE)) return false;
        if (el.closest(PRODUCT_CARD_SCOPE)) return false;
        return ofProduct(el, productId);
    }

    function titleCase(str) {
        return str.replace(/\w\S*/g, function (txt) {
            return txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase();
        });
    }

    function isSafeClassName(value) {
        return typeof value === 'string' && /^[a-zA-Z0-9_-]+$/.test(value);
    }

    function syncSku(sku, productId) {
        document.querySelectorAll('[data-fluent-cart-product-sku]').forEach(function (el) {
            if (!shouldUpdate(el, productId)) return;
            el.textContent = sku;
            var wrapper = el.closest('.fct-product-sku');
            if (wrapper) wrapper.style.display = sku ? '' : 'none';
        });
    }

    function syncStock(status, productId) {
        var trans = (window.fluentcart_single_product_vars || {}).trans || {};
        var isValid = isSafeClassName(status);

        document.querySelectorAll('[data-fluent-cart-product-stock]').forEach(function (el) {
            if (!shouldUpdate(el, productId)) return;

            var wrapper = el.closest('.fct-product-stock');

            if (!isValid) {
                if (wrapper) wrapper.style.display = 'none';
                return;
            }

            var label = titleCase(status.replace(/-/g, ' '));
            el.textContent = trans[label] || label;
            el.className = el.className.replace(/fct_status_badge_[\w-]+/g, '');
            el.classList.add('fct_status_badge_' + status);

            if (wrapper) {
                wrapper.classList.remove('in-stock', 'out-of-stock');
                wrapper.classList.add(status);
                wrapper.style.display = '';
            }
        });
    }

    function syncPackage(packageInfoJson, productId) {
        var trans = (window.fluentcart_single_product_vars || {}).trans || {};

        document.querySelectorAll('[data-fluent-cart-package-description]').forEach(function (wrapper) {
            if (!shouldUpdate(wrapper, productId)) return;
            if (!packageInfoJson) { wrapper.style.display = 'none'; return; }

            try {
                var pkg = JSON.parse(packageInfoJson);
                var table = document.createElement('table');
                table.className = 'fct-package-description__table';
                table.setAttribute('role', 'presentation');
                var tbody = document.createElement('tbody');

                var addRow = function (label, value) {
                    var tr = document.createElement('tr');
                    var th = document.createElement('th');
                    var td = document.createElement('td');
                    th.textContent = label;
                    td.textContent = value;
                    tr.appendChild(th);
                    tr.appendChild(td);
                    tbody.appendChild(tr);
                };

                if (pkg.name) addRow(trans['Package'] || 'Package', pkg.name);
                if (pkg.dimensions) addRow(trans['Dimensions'] || 'Dimensions', pkg.dimensions);
                if (pkg.product_weight) addRow(trans['Weight'] || 'Weight', pkg.product_weight);
                if (pkg.shipping_weight) addRow(trans['Shipping Weight'] || 'Shipping Weight', pkg.shipping_weight);

                if (tbody.childElementCount) {
                    table.appendChild(tbody);
                    wrapper.replaceChildren(table);
                    wrapper.style.display = '';
                } else {
                    wrapper.style.display = 'none';
                }
            } catch (e) {
                wrapper.style.display = 'none';
            }
        });
    }

    function syncPrice(variationId, productId) {
        var idStr = String(variationId);
        document.querySelectorAll('.fluent-cart-product-variation-content[data-variation-id]').forEach(function (el) {
            if (!shouldUpdate(el, productId)) return;
            if (el.dataset.variationId === idStr) {
                el.classList.remove('is-hidden');
            } else {
                el.classList.add('is-hidden');
            }
        });
    }

    window.addEventListener('fluentCartSingleProductVariationChanged', function (e) {
        var variationId = e.detail && e.detail.variationId;
        if (!variationId) return;
        var productId = e.detail.productId || productOfVariation(variationId);
        if (!productId) return;

        // Always sync variation-content visibility — this is the only operation
        // that needs just the variationId. Advanced variation products never render
        // [data-fluent-cart-product-variant] buttons, so syncPrice must run before
        // the button lookup to avoid skipping it entirely.
        syncPrice(variationId, productId);

        var selector = '[data-fluent-cart-product-variant][data-cart-id="' + CSS.escape(String(variationId)) + '"]';
        var button = Array.prototype.find.call(document.querySelectorAll(selector), function (el) {
            return ofProduct(el, productId);
        });
        if (!button) return;

        var status = button.dataset.itemStock;

        syncSku(button.dataset.sku || '', productId);
        syncStock(status, productId);
        syncPackage(button.dataset.packageInfo || '', productId);
    });

    document.addEventListener('click', function (e) {
        var thumb = e.target.closest('[data-fluent-cart-thumb-control-button]');
        if (!thumb) return;
        var url = thumb.dataset.url;
        if (!url) return;
        var productId = productOf(thumb);

        document.querySelectorAll('[data-fluent-cart-single-product-page-product-thumbnail]').forEach(function (img) {
            if (img.closest(RELATED_LIST_SCOPE) || img.closest(PRODUCT_CARD_SCOPE)) return;
            if (!ofProduct(img, productId)) return;
            img.setAttribute('src', url);
        });
    });
})();
