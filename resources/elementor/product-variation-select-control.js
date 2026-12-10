(function($) {
    var initialized = false;

    // Translated editor strings come from wp_localize_script (fluentCartElementor.i18n).
    // The English argument is the fallback for the window where the global is
    // not yet printed, so the control still renders a usable placeholder.
    var getEditorString = function(key, fallback) {
        var strings = (window.fluentCartElementor || {}).i18n || {};

        return strings[key] || fallback;
    };

    var initFluentCartControl = function() {
        if (initialized) {
            return;
        }

        // Ensure Elementor modules are available
        if (!window.elementor || !elementor.modules || !elementor.modules.controls) {
            return;
        }

        initialized = true;

        // Use BaseData as a safer base class, manually handling the UI
        var ControlBaseData = elementor.modules.controls.BaseData;

        if (!ControlBaseData) {
            console.error('Fluent Cart: ControlBaseData not found');
            return;
        }

        var FluentProductVariationSelect = ControlBaseData.extend({
            // Explicitly define UI map
            ui: function() {
                return {
                    select: 'select'
                };
            },

            onReady: function() {
                // Check if required global object exists
                if (typeof fluentCartElementor === 'undefined') {
                    console.error('Fluent Cart: fluentCartElementor is undefined');
                    return;
                }

                var self = this;
                var $select = this.ui.select;

                // Fallback: if this.ui.select is empty, try finding it manually
                if (!$select || !$select.length) {
                    $select = this.$el.find('select');
                }

                if (!$select.length) {
                    return;
                }

                // Opt-in via the control's `multiple` setting; the single pickers are untouched.
                var isMultiple = !!this.model.get('multiple');

                // `product_control` names the widget's product setting: only that product's variations are offered.
                var productControl = this.model.get('product_control');
                var settings = this.container && this.container.settings;
                var productVariants = function (term) {
                    var productId = productControl && settings ? parseInt(settings.get(productControl), 10) : 0;
                    if (!productId) {
                        return $.Deferred().resolve({ products: [] }).promise();
                    }

                    return $.ajax({
                        url: fluentCartElementor.restUrl + 'products/' + productId,
                        dataType: 'json',
                        headers: { 'X-WP-Nonce': fluentCartElementor.nonce },
                        data: { 'with': ['variants'] }
                    }).then(function (data) {
                        var product = (data && data.product) || {};
                        var needle = (term || '').toLowerCase();
                        var children = $.map(product.variants || [], function (variant) {
                            var label = variant.variation_title || ('#' + variant.id);

                            return label.toLowerCase().indexOf(needle) === -1 ? null : { value: variant.id, label: label };
                        });

                        return { products: [{ label: product.post_title, children: children }] };
                    });
                };

                var options = {
                    multiple: isMultiple,
                    allowClear: true,
                    placeholder: this.model.get('placeholder') || getEditorString('searchVariation', 'Search for a variation...'),
                    dir: (window.elementorCommon && elementorCommon.config && elementorCommon.config.isRTL) ? 'rtl' : 'ltr',
                    ajax: {
                        url: fluentCartElementor.restUrl + 'products/search-product-variant-options',
                        dataType: 'json',
                        delay: 250,
                        headers: {
                            'X-WP-Nonce': fluentCartElementor.nonce
                        },
                        data: function (params) {
                            var queryParams = self.model.get('query_params') || {};
                            var data = { search: params.term, page: params.page || 1 };
                            return Object.assign({}, data, queryParams);
                        },
                        processResults: function (data) {
                            var results = [];
                            // Handle potential API response variations
                            var productGroups = data.products || data || [];

                            if (!Array.isArray(productGroups)) {
                                productGroups = [];
                            }

                            $.each(productGroups, function(i, group) {
                                var newGroup = {
                                    text: group.label || getEditorString('unknownProduct', 'Unknown Product'),
                                    children: []
                                };

                                if (group.children && Array.isArray(group.children)) {
                                    $.each(group.children, function(j, child) {
                                        newGroup.children.push({
                                            id: child.value,
                                            text: child.label
                                        });
                                    });
                                }

                                if (newGroup.children.length) {
                                    results.push(newGroup);
                                }
                            });

                            return {
                                results: results
                            };
                        },
                        cache: true,
                        transport: productControl ? function (params, success, failure) {
                            return productVariants(params.data.search).then(success, failure);
                        } : undefined
                    },
                    // 0 (not 1) so opening the control immediately shows the
                    // variant list (searchProductVariantOptions returns the first
                    // 20 when the search term is empty), like the Gutenberg picker
                    // — instead of "enter 1 or more characters". Typing still filters.
                    minimumInputLength: 0
                };

                // Initialize Select2
                $select.select2(options);

                // Fetch initial value(s) if any
                var initialValue = this.getControlValue();
                var initialIds = (Array.isArray(initialValue) ? initialValue : [initialValue]).filter(function(id) {
                    return id;
                });

                if (productControl) {
                    // A new product: its variation must be picked again.
                    this.listenTo(settings, 'change:' + productControl, function () {
                        $select.val(null).trigger('change.select2');
                        self.setValue('');
                    });

                    if (initialIds.length) {
                        // A saved variation of another product is cleared, not shown as if it applied.
                        productVariants('').then(function (data) {
                            var child = $.grep(data.products.length ? data.products[0].children : [], function (item) {
                                return String(item.value) === String(initialIds[0]);
                            })[0];
                            if (child) {
                                $select.append(new Option(child.label, child.value, true, true)).trigger('change.select2');
                            } else {
                                self.setValue('');
                            }
                        });
                    }
                } else if (initialIds.length) {
                    $.ajax({
                        url: fluentCartElementor.restUrl + 'products/search-product-variant-options',
                        dataType: 'json',
                        headers: {
                            'X-WP-Nonce': fluentCartElementor.nonce
                        },
                        data: {
                            include_ids: initialIds
                        }
                    }).then(function (data) {
                        var productGroups = data.products || data || [];

                        if (!Array.isArray(productGroups)) {
                            productGroups = [];
                        }

                        var found = {};

                        $.each(productGroups, function(i, group) {
                            if (group.children && Array.isArray(group.children)) {
                                $.each(group.children, function(j, child) {
                                    found[String(child.value)] = child;
                                });
                            }
                        });

                        // Keep the saved order, which is the order the shopper sees.
                        $.each(initialIds, function(i, id) {
                            var child = found[String(id)];

                            if (child) {
                                $select.append(new Option(child.label, child.value, true, true));
                            }
                        });

                        $select.trigger('change');
                    });
                }
            },

            onBeforeDestroy: function() {
                var $select = this.ui.select;
                if (!$select || !$select.length) {
                    $select = this.$el.find('select');
                }
                if ($select.length && $select.data('select2')) {
                    $select.select2('destroy');
                }
            }
        });

        elementor.addControlView('fluent_product_variation_select', FluentProductVariationSelect);
    };

    // Attempt to init immediately
    initFluentCartControl();

    // Also listen to init just in case
    $(window).on('elementor:init', initFluentCartControl);

})(jQuery);
