/**
 * Product Gallery and Buy Section in the Elementor editor: nested widgets whose markup comes from the server, as the
 * storefront's, with their one container placed inside. Re-rendered when the container gains its first widget or
 * loses its last, since that switches between the widget's own layout and the widgets' layout.
 */
const TYPES = { fluentcart_product_gallery: 'product_gallery', fluentcart_product_buy_section: 'buy_section' };
const registered = {};

function filled(model) {
    return model.get('elements').some((container) => container.get('elements').length > 0);
}

function register() {
    const Base = elementor.modules.elements.types.NestedElementBase;
    const nested = $e.components.get('nested-elements');
    // Elementor sets the base class before the nested view, so wait for both.
    if (typeof Base !== 'function' || !nested || !nested.exports || !nested.exports.NestedView) {
        return;
    }
    Object.keys(TYPES).forEach((type) => {
        const config = elementor.widgetsCache && elementor.widgetsCache[type];
        // A flat widget (no containers) has no nesting.
        if (!registered[type] && config && config.support_nesting) {
            registered[type] = true;
            elementor.elementsManager.registerElementType(nestedType(type, Base, nested.exports.NestedView));
        }
    });
}

function nestedType(type, Base, NestedView) {
    const NestedModel = Base.prototype.getModel();

    class Model extends NestedModel {
        initialize(options) {
            // A widget saved before it took widgets has no container: give it its empty one, which prints nothing.
            const elements = this.get('elements');
            if (!elements || !elements.length) {
                this.config = elementor.widgetsCache[type];
                this.set('elements', elementorCommon.helpers.cloneObject(this.getDefaultChildren()));
            }
            super.initialize(options);
        }
    }

    class View extends NestedView {
        getTemplateType() {
            return 'remote';
        }

        // Not deferred as a plain widget's: the container goes into this markup right after.
        attachElContent(html) {
            this.$el.empty().append(this.getHandlesOverlay(), this.getEditModel().getHtmlCache() || html);
            this.fctFilled = filled(this.model);

            return this;
        }
    }

    class Type extends Base {
        getType() {
            return type;
        }

        getView() {
            return View;
        }

        getModel() {
            return Model;
        }
    }

    return new Type();
}

// This file loads as a module (deferred), so Elementor's nested base may already be loaded, still loading
// (a promise), or not started (its event comes later).
const pending = window.elementor && elementor.modules.elements.types.NestedElementBase;
if (pending && typeof pending.then === 'function') {
    pending.then(() => register());
}
register();
jQuery(window).on('elementor/nested-element-type-loaded', register);

/*
 * In the editor each widget renders alone, so a widget in a Product Gallery or Buy Section can't see its product. Each
 * product widget's render request carries the product its parents resolve to (fctParents: by parent, plus 'current'
 * for the nearest), and a widget re-renders when that changes: a parent's product setting, a move, undo.
 */
const sentParents = {};

// The models around a widget, outermost first. From the model tree: a widget can render before its view is placed.
function ancestors(id, elements = elementor.elements, chain = []) {
    for (const model of (elements && elements.models) || []) {
        if (model.get('id') === id) {
            return chain;
        }
        const found = ancestors(id, model.get('elements'), chain.concat(model));
        if (found) {
            return found;
        }
    }

    return null;
}

function parentProducts(id) {
    const ids = {};
    let inherited = 0;
    // From the outermost parent in: one on Current Product shows the product of the parent around it.
    (ancestors(id) || []).forEach((model) => {
        const type = TYPES[model.get('widgetType')];
        if (!type) {
            return;
        }
        const settings = model.get('settings');
        inherited = settings.get('source') === 'custom' ? parseInt(settings.get('product_id'), 10) || 0 : inherited;
        ids[type] = inherited;
        ids.current = inherited;
    });

    return ids;
}

// Product widgets, and the buttons that follow a Buy Section they sit in.
const PRODUCT_WIDGETS = '[data-widget_type^="fluentcart_"], [data-widget_type^="fluent_cart_add_to_cart."], [data-widget_type^="fluent_cart_buy_now."]';

function isProductWidget(data) {
    return data && typeof data.widgetType === 'string'
        && (data.widgetType.indexOf('fluentcart_') === 0 || data.widgetType === 'fluent_cart_add_to_cart' || data.widgetType === 'fluent_cart_buy_now');
}

function wrapRenderRequests() {
    const ajax = window.elementorCommon && elementorCommon.ajax;
    if (!ajax || ajax.fctParentsWrapped) {
        return;
    }
    ajax.fctParentsWrapped = true;
    const addRequest = ajax.addRequest;
    ajax.addRequest = function (action, options, immediately) {
        const data = action === 'render_widget' && options && options.data && options.data.data;
        if (isProductWidget(data)) {
            data.fctParents = parentProducts(data.id);
            sentParents[data.id] = JSON.stringify(data.fctParents);
        }
        return addRequest.call(this, action, options, immediately);
    };
}

function productWidgets() {
    const doc = elementor.$preview && elementor.$preview[0] && elementor.$preview[0].contentDocument;

    return doc ? doc.querySelectorAll(PRODUCT_WIDGETS) : [];
}

// Widgets the editor opened with were rendered on the server with their parents' product: note it before a command.
function noteParents() {
    productWidgets().forEach((el) => {
        const id = el.getAttribute('data-id');
        if (sentParents[id] === undefined) {
            sentParents[id] = JSON.stringify(parentProducts(id));
        }
    });
}

function refreshParents() {
    productWidgets().forEach((el) => {
        const id = el.getAttribute('data-id');
        const container = elementor.getContainer(id);
        const parents = JSON.stringify(parentProducts(id));
        // A pasted widget is new here; its copied markup may be for other parents.
        if (container && container.model.renderRemoteServer && sentParents[id] !== parents && (sentParents[id] !== undefined || parents !== '{}')) {
            container.model.renderRemoteServer();
        }
    });
}

function refresh(component, command) {
    // Element commands and undo/redo.
    if (command.indexOf('document/') !== 0 || !$e.commands.isCurrentFirstTrace(command)) {
        return;
    }
    const doc = elementor.$preview && elementor.$preview[0] && elementor.$preview[0].contentDocument;
    if (!doc) {
        return;
    }
    refreshParents();
    doc.querySelectorAll(Object.keys(TYPES).map((type) => '.elementor-widget-' + type + '[data-id]').join(',')).forEach((el) => {
        const container = elementor.getContainer(el.getAttribute('data-id'));
        const view = container && container.view;
        if (view && view.fctFilled !== undefined && view.fctFilled !== filled(view.model)) {
            view.fctFilled = filled(view.model);
            view.model.renderRemoteServer();
        }
    });
}

function start() {
    if (start.done || !window.$e || !$e.commands) {
        return;
    }
    start.done = true;
    wrapRenderRequests();
    $e.commands.on('run:before', (component, command) => {
        if (command.indexOf('document/') === 0 && $e.commands.isCurrentFirstTrace(command)) {
            noteParents();
        }
    });
    $e.commands.on('run:after', refresh);
}

start();
jQuery(window).on('elementor:init', start);
