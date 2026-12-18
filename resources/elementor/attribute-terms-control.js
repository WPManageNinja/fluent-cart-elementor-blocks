// The Product attributes control (fluent_attribute_terms): mounts the block's grouped picker into the panel and saves
// its selection to the widget the control belongs to.
import { buildAttributeTermsPicker } from './hand-picked-attribute-picker';

function init() {
    if (init.done || !window.elementor || !elementor.modules || !elementor.modules.controls || !elementor.modules.controls.BaseData) {
        return;
    }
    init.done = true;

    const ControlBaseDataView = elementor.modules.controls.BaseData;
    const AttributeTermsView = ControlBaseDataView.extend({
        onReady() {
            const mount = this.el.querySelector('.fct-hp-attr-mount');
            if (!mount) {
                return;
            }
            const config = window.fluentCartElementor || {};
            const panel = elementor.getPanelView && elementor.getPanelView();
            this.isAlive = true;
            mount.appendChild(buildAttributeTermsPicker({
                doc: document,
                read: () => this.getControlValue() || '',
                // An answer that comes after this control went away (another widget opened) is dropped.
                write: (value) => {
                    if (this.isAlive) {
                        this.setValue(value);
                    }
                },
                owns: () => this.isAlive,
                // The open panel page: reopening the panel loads the lists afresh.
                session: (panel && panel.getCurrentPageView && panel.getCurrentPageView()) || this.container,
                restUrl: config.restUrl,
                nonce: config.nonce,
                limits: this.model.get('limits'),
                attributesUrl: this.model.get('manage_url'),
                strings: this.model.get('strings'),
            }));
        },

        onBeforeDestroy() {
            this.isAlive = false;
        },
    });

    elementor.addControlView('fluent_attribute_terms', AttributeTermsView);
}

init();
jQuery(window).on('elementor:init', init);
