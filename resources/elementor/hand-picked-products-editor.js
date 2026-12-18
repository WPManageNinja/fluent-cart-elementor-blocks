// Hand-Picked Products panel: the block's notes on the widths and the price range follow the typed values, as in the
// block. Elementor's conditions cannot compare two settings, so this script does it.

// The widths as core's grid style reads them: a whole number within the range, else the standard width; out of order,
// the standard widths apply.
function widthNotes(settings, standard, min, max) {
    const widths = {};
    Object.keys(standard).forEach((device) => {
        const width = parseInt(settings[device + '_width'], 10);
        widths[device] = Number.isNaN(width) ? standard[device] : Math.max(min, Math.min(max, width));
    });
    const inOrder = widths.mobile < widths.tablet && widths.tablet < widths.desktop;

    return { inOrder, desktop: inOrder ? widths.desktop : standard.desktop };
}

// The whole control, or its empty warning box would stay. Only real changes, or the observer below would see its own
// update and run again.
function showNote(panelEl, selector, shown) {
    panelEl.querySelectorAll(selector).forEach((note) => {
        const control = note.closest('.elementor-control') || note;
        const display = shown ? '' : 'none';
        if (control.style.display !== display) {
            control.style.display = display;
        }
    });
}

function sync(panelEl, settings) {
    const values = settings.toJSON();
    const wider = panelEl.querySelector('.fct-hp-wider');
    // Only while the Settings section is open.
    if (wider) {
        const notes = widthNotes(values, JSON.parse(wider.dataset.standard), Number(wider.dataset.min), Number(wider.dataset.max));
        const text = wider.dataset.template.replace('%s', notes.desktop);
        if (wider.textContent !== text) {
            wider.textContent = text;
        }
        showNote(panelEl, '.fct-hp-width-order', !notes.inOrder);
    }

    // As the block: empty or 0 is no limit, so only two real prices can be out of order.
    const min = parseFloat(values.price_min);
    const max = parseFloat(values.price_max);
    showNote(panelEl, '.fct-hp-price-order', min > 0 && max > 0 && max < min);
}

function onOpen(panel, model) {
    const settings = model.get('settings');
    const panelEl = panel.el || panel.$el[0];
    const run = () => sync(panelEl, settings);
    // Elementor redraws a section's controls when it opens, so the notes are set again then.
    const observer = new MutationObserver(run);
    observer.observe(panelEl, { childList: true, subtree: true });
    settings.on('change', run);
    run();

    // The panel is reused for the next element.
    const page = panel.getCurrentPageView && panel.getCurrentPageView();
    if (page) {
        page.once('destroy', () => {
            observer.disconnect();
            settings.off('change', run);
        });
    }
}

function start() {
    if (start.done || !window.elementor || !elementor.hooks) {
        return;
    }
    start.done = true;
    elementor.hooks.addAction('panel/open_editor/widget/fluent_cart_hand_picked_products', onOpen);
}

start();
jQuery(window).on('elementor:init', start);
