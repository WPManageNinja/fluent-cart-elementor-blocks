/**
 * FluentCart Tabs in the Elementor editor: registers the nested widget type, like Elementor's own Tabs and
 * Accordion, and keeps one tab of each Tabs widget open in the canvas. Each tab's container is marked as the
 * tab's content, the class core's Tabs CSS and script use.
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

// The open tab of each Tabs widget, by widget id: the id of the open tab's container.
// Elementor redraws the canvas, so it is shown through one style tag there, not classes.
const open = {};
let queued = false;

function previewDocument() {
    const frame = elementor.$preview && elementor.$preview[0];

    return frame ? frame.contentDocument : null;
}

function quote(id) {
    return window.CSS && CSS.escape ? CSS.escape(id) : id;
}

function update() {
    queued = false;
    const doc = previewDocument();
    if (!doc || !doc.head) {
        return;
    }

    let css = '';
    doc.querySelectorAll('.elementor-element[data-id] > .fct-tabs--editor').forEach((tabs) => {
        const widgetId = tabs.parentElement.getAttribute('data-id');
        const ids = Array.from(tabs.children)
            .map((tab) => tab.querySelector(':scope > .fct-tab__content[data-id]'))
            .filter(Boolean)
            .map((content) => content.getAttribute('data-id'));
        if (!ids.length) {
            return;
        }

        const openId = ids.indexOf(open[widgetId]) === -1 ? ids[0] : open[widgetId];
        const root = '.elementor-element[data-id="' + quote(widgetId) + '"] > .fct-tabs--editor';
        const tab = root + ' > .fct-tab:has(> .fct-tab__content[data-id="' + quote(openId) + '"])';

        // Closed tabs too: Elementor shows a container hidden on this device in the editor, over core's rule.
        css += root + '{--fct-tabs-count:' + ids.length + '}'
            + root + ' > .fct-tab:not(:has(> .fct-tab__content[data-id="' + quote(openId) + '"])) > .fct-tab__content{display:none}'
            + tab + ' > .fct-tab__content{display:var(--display,block)}'
            + tab + ' > .fct-tab__header{border-bottom-color:currentColor}'
            + tab + ' > .fct-tab__header::after{transform:translateY(2px) rotate(-135deg)}';
    });

    let style = doc.getElementById('fct-elementor-tabs-open');
    if (!style) {
        style = doc.createElement('style');
        style.id = 'fct-elementor-tabs-open';
        doc.head.appendChild(style);
    }
    if (style.textContent !== css) {
        style.textContent = css;
    }
}

function queue() {
    if (!queued) {
        queued = true;
        window.requestAnimationFrame(update);
    }
}

function isTabs(container) {
    return !!(container && container.model && container.model.get('widgetType') === 'fluent_cart_tabs');
}

// Every Tabs widget around this element opens the tab that holds it, nested ones too.
function openAround(container) {
    for (let child = container; child && child.parent; child = child.parent) {
        if (isTabs(child.parent)) {
            open[child.parent.id] = child.id;
        }
    }
}

function openChild(tabs, index) {
    // The saved order: the editor's child list can lag behind it right after a duplicate.
    const child = tabs && tabs.model.get('elements').at(index);
    if (child) {
        open[tabs.id] = child.get('id');
    }
}

function watchPreview() {
    const doc = previewDocument();
    if (!doc || !doc.body || doc.fctTabsWatched) {
        return;
    }
    doc.fctTabsWatched = true;

    // A click on a title in the canvas opens its tab.
    doc.addEventListener('click', (event) => {
        const header = event.target.closest && event.target.closest('.fct-tabs--editor > .fct-tab > .fct-tab__header');
        const content = header && header.parentElement.querySelector(':scope > .fct-tab__content[data-id]');
        if (content) {
            open[header.closest('.fct-tabs--editor').parentElement.getAttribute('data-id')] = content.getAttribute('data-id');
            queue();
        }
    }, true);

    // Elementor does not redraw the widget when a tab is added, removed, duplicated or moved. As its own
    // Accordion does, the widget puts the container in its tab, renumbers the titles and relinks them to the
    // panel, or a title edit goes to the wrong title. The preview keeps its window on reload: listen once.
    const win = doc.defaultView;
    if (!win.fctTabsWatched) {
        win.fctTabsWatched = true;
        win.addEventListener('elementor/nested-container/atomic-repeater', onRepeater);
    }

    new MutationObserver(queue).observe(doc.body, {subtree: true, childList: true});
    queue();
}

function onRepeater(event) {
    const detail = event.detail || {};
    const type = detail.action && detail.action.type;
    const tabs = isTabs(detail.container) && detail.container.view.$el[0].querySelector(':scope > .fct-tabs--editor');
    if (!tabs) {
        return;
    }
    const tab = detail.targetContainer && tabs.children[type === 'duplicate' ? detail.index + 1 : detail.index];
    if (tab) {
        tab.appendChild(detail.targetContainer.view.$el[0]);
    }
    tabs.querySelectorAll(':scope > .fct-tab > .fct-tab__header').forEach((header, index) => {
        header.setAttribute('data-binding-index', index + 1);
    });
    event.currentTarget.dispatchEvent(new CustomEvent('elementor/elements/link-data-bindings'));
    queue();
}

function onCommand(component, command, args) {
    args = args || {};
    const containers = args.containers || (args.container ? [args.container] : []);

    if (command === 'document/elements/select') {
        containers.forEach(openAround);
    } else if (command === 'document/repeater/select' && isTabs(args.container)) {
        // The panel's row numbers start at 1.
        openChild(args.container, args.index - 1);
    } else if (!isTabs(args.container) || !$e.commands.isCurrentFirstTrace(command)) {
        // A move runs a remove and an insert inside it: that is not a new tab.
        return;
    } else if (command === 'document/repeater/insert') {
        const at = args.options && args.options.at;
        openChild(args.container, typeof at === 'number' ? at : args.container.model.get('elements').length - 1);
    } else if (command === 'document/repeater/duplicate') {
        openChild(args.container, args.index + 1);
    } else {
        return;
    }
    queue();
}

function start() {
    if (start.done || !window.$e || !$e.commands) {
        return;
    }
    start.done = true;
    $e.commands.on('run:after', onCommand);
    elementor.on('preview:loaded', watchPreview);
    watchPreview();
}

start();
jQuery(window).on('elementor:init', start);
