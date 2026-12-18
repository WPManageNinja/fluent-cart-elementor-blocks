/**
 * The block's Product attributes picker: a search box holding the chosen terms, then each attribute with its terms,
 * 50 attributes at a time. Saves the block's selection ("attr_{groupId}" => term IDs) as JSON. Attributes, terms,
 * counts and limits come from core's own routes and settings, as in the block's picker.
 */

const GROUPS_PER_PAGE = 50;
const keyOf = (groupId) => 'attr_' + groupId;
let fieldCount = 0;

// Shared by the redraws of one open panel; a newly opened panel loads afresh. A failed load is forgotten.
const loaded = { session: null, groupPages: {}, terms: {} };
const forget = () => {
    loaded.groupPages = {};
    loaded.terms = {};
};

// The saved selection within the shop's limits, as core's attributeSelection() keeps it.
export function attributeSelection(chosen, limits) {
    const selection = {};
    Object.entries(chosen && typeof chosen === 'object' ? chosen : {}).forEach(([key, termIds]) => {
        if (!/^attr_[1-9]\d*$/.test(key) || (termIds && typeof termIds === 'object' && !Array.isArray(termIds))
            || (!selection[key] && Object.keys(selection).length >= limits.groups)) {
            return;
        }
        const ids = (Array.isArray(termIds) ? termIds : [termIds]).slice(0, limits.terms)
            .map((id) => parseInt(id, 10))
            .filter((id, index, list) => id > 0 && list.indexOf(id) === index);
        if (ids.length) selection[key] = ids;
    });
    return selection;
}

// A term past either limit would be dropped by the shop, so it is not offered.
const canAddTerm = (selection, groupId, limits) => {
    const ids = selection[keyOf(groupId)] || [];
    return ids.length ? ids.length < limits.terms : Object.keys(selection).length < limits.groups;
};

/**
 * @param {object} options
 * @param {Document} options.doc         The document the panel lives in.
 * @param {function(): string} options.read   The saved JSON ('' when nothing is chosen).
 * @param {function(string)} options.write    Saves JSON, or '' when nothing is chosen.
 * @param {function(): boolean} options.owns  False once the control is gone: a late answer is then dropped.
 * @param {object} options.session      The open panel; a new one loads afresh.
 * @param {string} options.restUrl       FluentCart's REST root, with or without a trailing slash.
 * @param {string} options.nonce
 * @param {{groups: number, terms: number}} options.limits
 * @param {string} options.attributesUrl
 * @param {object} options.strings      Translations keyed by the English text.
 */
export function buildAttributeTermsPicker(options) {
    const doc = options.doc;
    const limits = options.limits || { groups: 10, terms: 200 };
    const t = (text) => (options.strings || {})[text] || text;
    const root = doc.createElement('div');
    root.className = 'fct-hp-attr';

    if (loaded.session !== options.session) {
        loaded.session = options.session;
        forget();
    }

    const get = (url) => fetch(url, { headers: { 'X-WP-Nonce': options.nonce }, credentials: 'same-origin' }).then((response) => {
        if (!response.ok) throw new Error(`fc_attribute_terms_http_${response.status}`);
        return response.json();
    });
    const route = (path, params) => String(options.restUrl || '').replace(/\/$/, '') + path + '?'
        + Object.keys(params).map((key) => `${encodeURIComponent(key)}=${encodeURIComponent(params[key])}`).join('&');

    // One page of attributes in library order; with a search, the attributes whose name or a term's name matches.
    const loadGroupPage = (page, search = '') => {
        const key = search + '|' + page;
        if (!loaded.groupPages[key]) {
            loaded.groupPages[key] = get(route('/options/attr/groups', search
                ? { per_page: GROUPS_PER_PAGE, page, search, match_terms: 1 }
                : { per_page: GROUPS_PER_PAGE, page }))
                .then((response) => ({
                    groups: ((response && response.groups && response.groups.data) || [])
                        .map((group) => ({ id: Number(group.id), title: group.title, serial: Number(group.serial || 0), termsCount: Number(group.terms_count || 0) }))
                        .filter((group) => group.termsCount > 0),
                    lastPage: Number((response && response.groups && response.groups.last_page) || 1),
                }))
                .catch((error) => {
                    delete loaded.groupPages[key];
                    throw error;
                });
        }
        return loaded.groupPages[key];
    };

    // Every term of an attribute, 100 a page, with each term's product count from the first page.
    const loadAllTermPages = (groupId, page = 1, terms = [], counts = {}) => get(route('/options/attr/group/' + Number(groupId) + '/terms', page === 1
        ? { per_page: 100, page, with_product_counts: 1 }
        : { per_page: 100, page }))
        .then((response) => {
            const all = terms.concat((response && response.terms && response.terms.data) || []);
            const allCounts = page === 1 ? ((response && response.product_counts) || {}) : counts;
            return page < Number((response && response.terms && response.terms.last_page) || 1)
                ? loadAllTermPages(groupId, page + 1, all, allCounts)
                : all.map((term) => ({ id: Number(term.id), title: term.title, count: Number(allCounts[term.id] || 0) }));
        });

    const loadTermList = (groupId, fresh = false) => {
        if (fresh || !loaded.terms[groupId]) {
            loaded.terms[groupId] = loadAllTermPages(groupId).catch((error) => {
                delete loaded.terms[groupId];
                throw error;
            });
        }
        return loaded.terms[groupId];
    };

    const read = () => {
        try {
            return attributeSelection(JSON.parse(options.read() || '{}'), limits);
        } catch (e) {
            return {};
        }
    };
    const owns = () => options.owns() && root.isConnected !== false;

    // views: the loaded pages of the full list ('') and of each search, so one never shows another's attributes.
    const state = { groupsById: {}, views: {}, terms: {}, openState: {}, hasError: false, search: '', loadingView: null, searchedQuery: '' };
    // The latest select all of each attribute; a later change to that attribute cancels it.
    const selectAlls = {};
    let selectAllCount = 0;

    const labelId = 'fct-hp-attr-' + (++fieldCount);
    root.setAttribute('role', 'group');
    root.setAttribute('aria-labelledby', labelId);

    const label = doc.createElement('div');
    label.id = labelId;
    label.className = 'fct-hp-attr__label';
    label.textContent = t('Product attributes');
    root.appendChild(label);

    const error = doc.createElement('p');
    error.setAttribute('role', 'alert');
    error.className = 'fct-hp-attr__error';
    error.textContent = t('The attributes could not be loaded. Reload the editor to try again.');
    root.appendChild(error);

    const picker = doc.createElement('div');
    picker.className = 'fct-hp-attr__picker';
    root.appendChild(picker);

    // The search box holds the chosen terms; the input itself is never redrawn, so typing keeps its caret.
    const searchBox = doc.createElement('div');
    searchBox.className = 'fct-hp-attr__search';
    const chips = doc.createElement('div');
    chips.className = 'fct-hp-attr__chips';
    const input = doc.createElement('input');
    input.type = 'search';
    input.className = 'fct-hp-attr__input';
    input.setAttribute('aria-label', t('Search attributes'));
    input.setAttribute('autocomplete', 'off');
    searchBox.appendChild(chips);
    searchBox.appendChild(input);
    picker.appendChild(searchBox);

    const list = doc.createElement('div');
    list.className = 'fct-hp-attr__list';
    picker.appendChild(list);

    const notes = doc.createElement('div');
    root.appendChild(notes);

    const manage = doc.createElement('a');
    manage.href = options.attributesUrl || '#';
    manage.target = '_blank';
    manage.rel = 'noopener noreferrer';
    manage.className = 'fct-hp-attr__manage';
    manage.textContent = t('Manage attributes');
    root.appendChild(manage);

    const loadTerms = (groupId, fresh = false) => loadTermList(groupId, fresh)
        .then((terms) => {
            if (state.terms[groupId] !== terms) {
                state.terms[groupId] = terms;
                render();
            }
            return terms;
        })
        .catch(() => {
            state.hasError = true;
            render();
            return null;
        });

    const save = (groupId, ids) => {
        const current = read();
        // A select all that finishes after another one filled the attribute limit is not saved; the note says why.
        if (ids.length && !current[keyOf(groupId)] && !canAddTerm(current, groupId, limits)) return;
        delete selectAlls[groupId];
        const next = { ...current };
        if (ids.length) {
            next[keyOf(groupId)] = ids;
        } else {
            delete next[keyOf(groupId)];
        }
        options.write(Object.keys(next).length ? JSON.stringify(next) : '');
        render();
    };

    const toggleTerm = (groupId, termId, checked) => {
        const ids = (read()[keyOf(groupId)] || []).filter((id) => id !== termId);
        save(groupId, checked ? [...ids, termId] : ids);
    };

    // Select all reads the term list afresh, so a term added in the library is chosen too. It keeps to the shop's
    // limit on terms per attribute, which the page applies too.
    const toggleGroup = (groupId, checked) => {
        if (!checked) {
            save(groupId, []);
            return;
        }
        const ticket = ++selectAllCount;
        selectAlls[groupId] = ticket;
        loadTerms(groupId, true).then((terms) => {
            if (terms && selectAlls[groupId] === ticket && owns()) save(groupId, terms.slice(0, limits.terms).map((term) => term.id));
        });
    };

    const query = () => state.search.trim().toLowerCase();

    // Loads the next page of the full list ('') or of a search; `fresh` starts the view again from page 1.
    const loadPage = (text, fresh = false) => {
        const view = (!fresh && state.views[text]) || null;
        const next = view ? view.page + 1 : 1;
        return loadGroupPage(next, text)
            .then((result) => {
                // A page asked for before the list was reloaded belongs to the old list.
                if (!fresh && (state.views[text] || null) !== view) return;
                result.groups.forEach((group) => { state.groupsById[group.id] = group; });
                const ids = view ? view.ids : [];
                state.views[text] = { page: next, lastPage: result.lastPage, ids: [...ids, ...result.groups.map((group) => group.id).filter((id) => ids.indexOf(id) === -1)] };
                // An attribute found by a term's name shows that term, so its terms load.
                if (text) result.groups.filter((group) => !group.title.toLowerCase().includes(text)).forEach((group) => loadTerms(group.id));
            })
            .catch(() => {
                state.hasError = true;
                if (!text && !state.views['']) state.views[''] = { page: 0, lastPage: 0, ids: [] };
            })
            .finally(() => {
                if (state.loadingView === text) state.loadingView = null;
                // An older search that finishes late must not mark the current one as done.
                if (text && query() === text) state.searchedQuery = text;
                render();
            });
    };

    // Load more stays mounted and focusable while it loads, so a second press is ignored instead.
    const loadMore = () => {
        const text = query();
        if (state.loadingView === text) return;
        state.loadingView = text;
        render();
        loadPage(text);
    };

    // Waits for a pause in typing, so each keystroke does not ask the server.
    let timer = null;
    input.addEventListener('input', () => {
        state.search = input.value;
        render();
        clearTimeout(timer);
        const text = query();
        if (!text) return;
        if (state.views[text]) return;
        timer = setTimeout(() => loadPage(text), 300);
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && state.search) {
            // Otherwise Elementor's Escape closes the panel.
            event.stopPropagation();
            input.value = '';
            state.search = '';
            render();
        }
    });

    const toggleOpen = (groupId, isOpen) => {
        if (!isOpen) loadTerms(groupId);
        state.openState[groupId] = !isOpen;
        render();
    };

    const checkbox = (focusKey, text, checked, disabled, onChange) => {
        const row = doc.createElement('label');
        row.className = 'fct-hp-attr__check' + (disabled ? ' is-disabled' : '');
        const box = doc.createElement('input');
        box.type = 'checkbox';
        box.checked = checked;
        box.disabled = disabled;
        box.setAttribute('data-focus-key', focusKey);
        box.addEventListener('change', () => onChange(box.checked));
        const name = doc.createElement('span');
        name.className = 'fct-hp-attr__name';
        name.textContent = text;
        row.appendChild(box);
        row.appendChild(name);
        return { row, box };
    };

    const badge = (text) => {
        const span = doc.createElement('span');
        span.className = 'fct-hp-attr__count';
        span.textContent = text;
        return span;
    };

    // Redraws chips, list and notes; the focused checkbox or button gets focus back.
    function render() {
        const active = doc.activeElement;
        const focusKey = active && root.contains(active) && active !== input ? active.getAttribute('data-focus-key') : null;
        const selection = read();
        const text = query();
        const matches = (value) => String(value).toLowerCase().includes(text);
        error.style.display = state.hasError ? '' : 'none';

        // A chosen term that no longer exists still filters the page, so it shows and can be removed.
        while (chips.firstChild) chips.removeChild(chips.firstChild);
        Object.entries(selection).forEach(([key, ids]) => {
            const groupId = Number(key.slice(5));
            const terms = state.terms[groupId];
            if (!terms) return;
            ids.forEach((id) => {
                const term = terms.find((each) => each.id === id);
                const title = term ? term.title : t('Unknown term');
                const chip = doc.createElement('button');
                chip.type = 'button';
                chip.className = 'fct-hp-attr__chip';
                chip.setAttribute('aria-label', t('Remove %s').replace('%s', title));
                chip.textContent = title + ' ×';
                chip.addEventListener('click', () => {
                    toggleTerm(groupId, id, false);
                    // The chip goes away, so focus stays in the box instead of falling to the page.
                    input.focus();
                });
                chips.appendChild(chip);
            });
        });

        while (list.firstChild) list.removeChild(list.firstChild);
        const view = state.views[text];
        const isSearching = !!text && !view && state.searchedQuery !== text;
        const isLoading = state.loadingView === text;
        const hasMore = !!view && view.page < view.lastPage;
        const message = (words) => {
            const p = doc.createElement('p');
            p.className = 'fct-hp-attr__message';
            p.textContent = words;
            return p;
        };

        if (!view && (!text || isSearching)) {
            list.appendChild(message(t('Loading…')));
        } else {
            // An attribute shows when its name matches, with all its terms; else it opens on the loaded terms that
            // match, until it is closed.
            const groups = (view ? view.ids : []).map((id) => state.groupsById[id]);
            const shown = groups.sort((first, second) => (first.serial - second.serial) || (first.id - second.id)).flatMap((group) => {
                const terms = state.terms[group.id];
                if (!text || matches(group.title)) return [{ group, terms, isOpen: state.openState[group.id] === true }];
                const found = (terms || []).filter((term) => matches(term.title));
                return found.length ? [{ group, terms: found, isOpen: state.openState[group.id] !== false }] : [];
            });

            if (!shown.length && !state.hasError && !isLoading && (text || !hasMore)) {
                list.appendChild(message(text ? t('No attributes match your search.') : t('No attributes yet.')));
            }

            shown.forEach(({ group, terms, isOpen }) => {
                const ids = selection[keyOf(group.id)] || [];
                const allTerms = state.terms[group.id];
                const all = !!allTerms && allTerms.length > 0 && (ids.length >= limits.terms || allTerms.every((term) => ids.indexOf(term.id) !== -1));
                const selectAll = group.termsCount <= limits.terms;
                const termsId = 'fct-hp-attr-terms-' + (++fieldCount);

                const wrap = doc.createElement('div');
                wrap.className = 'fct-hp-attr__group';
                const head = doc.createElement('div');
                head.className = 'fct-hp-attr__head' + (ids.length ? ' is-chosen' : '');
                // Past the limit the checkbox only clears what was chosen.
                const groupBox = checkbox('g-' + group.id, group.title, all, !ids.length && (!selectAll || !canAddTerm(selection, group.id, limits)),
                    (checked) => (selectAll ? toggleGroup(group.id, checked) : save(group.id, [])));
                groupBox.box.indeterminate = !all && ids.length > 0;
                head.appendChild(groupBox.row);
                head.appendChild(badge((group.termsCount === 1 ? t('%d term') : t('%d terms')).replace('%d', group.termsCount)));
                const open = doc.createElement('button');
                open.type = 'button';
                open.className = 'fct-hp-attr__toggle';
                open.textContent = isOpen ? '▴' : '▾';
                open.setAttribute('data-focus-key', 'o-' + group.id);
                open.setAttribute('aria-label', (isOpen ? t('Hide %s terms') : t('Show %s terms')).replace('%s', group.title));
                open.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                if (isOpen) open.setAttribute('aria-controls', termsId);
                open.addEventListener('click', () => toggleOpen(group.id, isOpen));
                head.appendChild(open);
                wrap.appendChild(head);
                if (!selectAll) {
                    const help = doc.createElement('p');
                    help.className = 'fct-hp-attr__help';
                    help.textContent = t('Over %d terms: choose them one by one.').replace('%d', limits.terms);
                    wrap.appendChild(help);
                }

                if (isOpen) {
                    const termsBox = doc.createElement('div');
                    termsBox.id = termsId;
                    termsBox.setAttribute('role', 'group');
                    termsBox.setAttribute('aria-label', group.title);
                    termsBox.className = 'fct-hp-attr__terms';
                    if (!terms) {
                        termsBox.appendChild(message(t('Loading…')));
                    } else {
                        terms.forEach((term) => {
                            const row = doc.createElement('div');
                            row.className = 'fct-hp-attr__term';
                            const termBox = checkbox('t-' + term.id, term.title, ids.indexOf(term.id) !== -1, ids.indexOf(term.id) === -1 && !canAddTerm(selection, group.id, limits),
                                (checked) => toggleTerm(group.id, term.id, checked));
                            row.appendChild(termBox.row);
                            row.appendChild(badge((term.count === 1 ? t('%d product') : t('%d products')).replace('%d', term.count)));
                            termsBox.appendChild(row);
                        });
                    }
                    wrap.appendChild(termsBox);
                }
                list.appendChild(wrap);
            });

            if (hasMore) {
                const more = doc.createElement('button');
                more.type = 'button';
                more.className = 'fct-hp-attr__more';
                more.setAttribute('data-focus-key', 'more');
                more.setAttribute('aria-disabled', isLoading ? 'true' : 'false');
                more.textContent = isLoading ? t('Loading…') : t('Load more attributes');
                more.addEventListener('click', loadMore);
                list.appendChild(more);
            }
        }

        while (notes.firstChild) notes.removeChild(notes.firstChild);
        const note = (words) => {
            const p = doc.createElement('p');
            p.className = 'fct-hp-attr__note';
            p.textContent = words;
            notes.appendChild(p);
        };
        if (Object.keys(selection).length >= limits.groups) {
            note(t('Up to %d attributes. Remove one to add another.').replace('%d', limits.groups));
        }
        if (Object.values(selection).some((ids) => ids.length >= limits.terms)) {
            note(t('Up to %d terms per attribute.').replace('%d', limits.terms));
        }

        // A control that went away (Load more after the last page) leaves focus in the search box, not on the page.
        if (focusKey) (root.querySelector(`[data-focus-key="${focusKey}"]`) || input).focus();
    }

    // Back from Manage attributes or another tab, the lists load again in place; a picker that was closed stops
    // listening.
    const refresh = () => {
        if (!owns()) {
            doc.removeEventListener('visibilitychange', refresh);
            return;
        }
        if (doc.visibilityState !== 'visible') return;
        forget();
        const text = query();
        Object.keys(state.views).forEach((key) => {
            if (key !== '' && key !== text) delete state.views[key];
        });
        loadPage('', true);
        if (text) loadPage(text, true);
        Object.keys(state.terms).forEach((groupId) => loadTerms(Number(groupId)));
    };
    doc.addEventListener('visibilitychange', refresh);

    render();
    loadPage('');
    // The chosen terms need their names before their attribute opens.
    Object.keys(read()).forEach((key) => loadTerms(Number(key.slice(5))));

    return root;
}
