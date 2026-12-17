// Hand-Picked Products panel: the block's notes on the widths follow the typed widths, as in the block. Elementor's
// conditions cannot compare two settings, so this script does it.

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

function sync(panelEl, settings) {
    const wider = panelEl.querySelector('.fct-hp-wider');
    // The Settings section is closed: nothing to update.
    if (!wider) {
        return;
    }
    const notes = widthNotes(settings.toJSON(), JSON.parse(wider.dataset.standard), Number(wider.dataset.min), Number(wider.dataset.max));
    const text = wider.dataset.template.replace('%s', notes.desktop);
    // Only real changes, or the observer below would see its own update and run again.
    if (wider.textContent !== text) {
        wider.textContent = text;
    }
    // The whole control, or its empty warning box would stay.
    panelEl.querySelectorAll('.fct-hp-width-order').forEach((note) => {
        const control = note.closest('.elementor-control') || note;
        const display = notes.inOrder ? 'none' : '';
        if (control.style.display !== display) {
            control.style.display = display;
        }
    });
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
