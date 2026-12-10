/**
 * Product Gallery in the Elementor editor: a nested widget whose markup comes from the server, as the storefront's,
 * with its one container placed inside. Re-rendered when its container gains its first widget or loses its last,
 * since that switches it between its own layout and the widgets' layout.
 */
const TYPE = 'fluentcart_product_gallery';
let registered = false;

function filled(model) {
    return model.get('elements').some((container) => container.get('elements').length > 0);
}

function register() {
    const Base = elementor.modules.elements.types.NestedElementBase;
    const nested = $e.components.get('nested-elements');
    const config = elementor.widgetsCache && elementor.widgetsCache[TYPE];
    // Elementor sets the base class before the nested view, so wait for both. A flat gallery (no containers) has no nesting.
    if (registered || typeof Base !== 'function' || !nested || !nested.exports || !nested.exports.NestedView || !config || !config.support_nesting) {
        return;
    }
    registered = true;

    const NestedView = nested.exports.NestedView;
    const NestedModel = Base.prototype.getModel();

    class GalleryModel extends NestedModel {
        initialize(options) {
            // A gallery saved before it took widgets has no container: give it its empty one, which prints nothing.
            const elements = this.get('elements');
            if (!elements || !elements.length) {
                this.config = elementor.widgetsCache[TYPE];
                this.set('elements', elementorCommon.helpers.cloneObject(this.getDefaultChildren()));
            }
            super.initialize(options);
        }
    }

    class GalleryView extends NestedView {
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

    class Gallery extends Base {
        getType() {
            return TYPE;
        }

        getView() {
            return GalleryView;
        }

        getModel() {
            return GalleryModel;
        }
    }

    elementor.elementsManager.registerElementType(new Gallery());
}

// This file loads as a module (deferred), so Elementor's nested base may already be loaded, still loading
// (a promise), or not started (its event comes later).
const pending = window.elementor && elementor.modules.elements.types.NestedElementBase;
if (pending && typeof pending.then === 'function') {
    pending.then(() => register());
}
register();
jQuery(window).on('elementor/nested-element-type-loaded', register);

function refresh(component, command) {
    // Element commands and undo/redo.
    if (command.indexOf('document/') !== 0 || !$e.commands.isCurrentFirstTrace(command)) {
        return;
    }
    const doc = elementor.$preview && elementor.$preview[0] && elementor.$preview[0].contentDocument;
    if (!doc) {
        return;
    }
    doc.querySelectorAll('.elementor-widget-' + TYPE + '[data-id]').forEach((el) => {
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
    $e.commands.on('run:after', refresh);
}

start();
jQuery(window).on('elementor:init', start);
