/**
 * FluentCart Tabs in the Elementor editor: registers the nested widget type, like Elementor's own Tabs and
 * Accordion. Each tab's container is marked as the tab's content, the class core's Tabs CSS and script use.
 */
let registered = false;

function register() {
    const Base = elementor.modules.elements.types.NestedElementBase;
    const nested = $e.components.get('nested-elements');
    // Elementor sets the base class before the nested view, so wait for both.
    if (registered || typeof Base !== 'function' || !nested || !nested.exports || !nested.exports.NestedView) {
        return;
    }
    registered = true;

    const NestedView = nested.exports.NestedView;

    class FluentCartTabsView extends NestedView {
        onAddChild(childView) {
            childView.$el.addClass('fct-tab__content');
        }
    }

    class FluentCartTabs extends Base {
        getType() {
            return 'fluent_cart_tabs';
        }

        getView() {
            return FluentCartTabsView;
        }
    }

    elementor.elementsManager.registerElementType(new FluentCartTabs());
}

// This file loads as a module (deferred), so Elementor's nested base may already be loaded, still loading
// (a promise), or not started (its event comes later).
const pending = window.elementor && elementor.modules.elements.types.NestedElementBase;
if (pending && typeof pending.then === 'function') {
    pending.then(() => register());
}
register();
jQuery(window).on('elementor/nested-element-type-loaded', register);
