// Hand-Picked Products: the block's Product attributes picker in the Elementor panel. Attributes in library order, 50
// a page with Load more; an attribute opens on its terms with their product counts; a term saves the block's selection
// and shows a chip; select all, the shop's limits and a search by term name work as in the block; focus stays put.
// A late select all saves only while its control is still there, and not after a later change; a return to the tab
// reloads the lists. Usage: node tests/js/hand-picked-attributes.mjs
import assert from 'node:assert/strict';
import { build } from 'esbuild';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const descendants = (el) => el.children.flatMap((child) => [child, ...descendants(child)]);
function element(tag) {
    const el = {
        tag, children: [], attributes: {}, listeners: {}, style: {}, className: '', textContent: '', parentNode: null,
        appendChild(child) { this.children.push(child); child.parentNode = this; return child; },
        removeChild(child) { this.children.splice(this.children.indexOf(child), 1); child.parentNode = null; },
        get firstChild() { return this.children[0] || null; },
        setAttribute(key, value) { this.attributes[key] = String(value); },
        getAttribute(key) { return key in this.attributes ? this.attributes[key] : null; },
        addEventListener(event, fn) { (this.listeners[event] ||= []).push(fn); },
        removeEventListener(event, fn) { this.listeners[event] = (this.listeners[event] || []).filter((each) => each !== fn); },
        focus() { if (!this.disabled) document.activeElement = this; },
        contains(node) { for (let n = node; n; n = n.parentNode) if (n === this) return true; return false; },
        querySelector(selector) {
            const key = /\[data-focus-key="([^"]+)"\]/.exec(selector);
            return descendants(this).find((child) => key ? child.getAttribute('data-focus-key') === key[1] : child.tag === selector) || null;
        },
    };
    return el;
}
const settle = (ms = 20) => new Promise((resolve) => setTimeout(resolve, ms));
const fire = (el, type = 'change') => (el.listeners[type] || []).forEach((fn) => fn({ key: '', stopPropagation() {} }));

globalThis.document = { ...element('document'), createElement: element, activeElement: null, visibilityState: 'visible' };

// Core's routes, as the block reads them: 50 attributes a page, terms 100 a page with product counts.
const requests = [];
const pages = {
    1: [{ id: 2, title: 'Size', serial: 2, terms_count: 3 }, { id: 1, title: 'Color', serial: 1, terms_count: 2 }, { id: 3, title: 'Huge', serial: 3, terms_count: 500 }],
    2: [{ id: 4, title: 'Material', serial: 4, terms_count: 1 }],
    3: [{ id: 5, title: 'Pattern', serial: 5, terms_count: 1 }],
};
const terms = { 1: [{ id: 1, title: 'Red' }, { id: 2, title: 'Blue' }], 2: [{ id: 11, title: 'S' }, { id: 12, title: 'M' }, { id: 13, title: 'L' }], 4: [{ id: 41, title: 'Cotton' }], 5: [{ id: 51, title: 'Stripes' }] };
const found = { red: [pages[1][1]], pattern: [pages[3][0]] };
// While set, term lists wait for it, as on a slow server.
let slow = null;
globalThis.fetch = async (url) => {
    requests.push(url);
    const params = Object.fromEntries(new URL(url).searchParams);
    const termsMatch = /\/options\/attr\/group\/(\d+)\/terms/.exec(url);
    if (termsMatch && slow) await slow;
    const body = termsMatch
        ? { terms: { data: [...(terms[termsMatch[1]] || [])], last_page: 1 }, product_counts: { 1: 2, 2: 1, 3: 1, 11: 0, 12: 3, 13: 1, 14: 1, 41: 1, 51: 1 } }
        : params.search
            ? { groups: { data: found[params.search] || [], last_page: 1 } }
            : { groups: { data: pages[params.page] || [], last_page: 3 } };
    return { ok: true, json: async () => body };
};

const dir = await mkdtemp(join(tmpdir(), 'fce-hand-picked-attributes-'));
try {
    const outfile = join(dir, 'test.mjs');
    await build({
        entryPoints: [fileURLToPath(new URL('../../resources/elementor/hand-picked-attribute-picker.js', import.meta.url))],
        bundle: true, format: 'esm', outfile, logLevel: 'error',
    });
    const { buildAttributeTermsPicker } = await import(pathToFileURL(outfile).href);

    // The control's saved value, and whether the control is still in the panel.
    let saved = '';
    let alive = true;
    const root = buildAttributeTermsPicker({
        doc: document,
        read: () => saved,
        write: (value) => { saved = value; },
        owns: () => alive,
        session: {},
        restUrl: 'https://example.test/wp-json/fluent-cart/v2/',
        nonce: 'n',
        limits: { groups: 2, terms: 200 },
        attributesUrl: 'https://example.test/wp-admin/admin.php?page=fluent-cart#/products/attributes',
        strings: {},
    });
    document.body = element('body'); document.body.appendChild(root);
    await settle();
    const byKey = (key) => root.querySelector(`[data-focus-key="${key}"]`);
    const texts = () => descendants(root).filter((el) => el.textContent && !el.children.length).map((el) => el.textContent);
    const button = (text) => descendants(root).find((el) => el.tag === 'button' && el.textContent === text);
    const savedSelection = () => JSON.parse(saved || '{}');

    const words = texts();
    const search = descendants(root).find((el) => el.tag === 'input' && el.type === 'search');
    const typeSearch = async (text) => { search.value = text; fire(search, 'input'); await settle(380); };
    assert.ok(requests[0].startsWith('https://example.test/wp-json/fluent-cart/v2/options/attr/groups?'), 'core\'s own attribute route, under the add-on\'s REST root');
    assert.deepEqual(words.filter((w) => ['Color', 'Size', 'Huge'].includes(w)), ['Color', 'Size', 'Huge'], 'attributes in library order');
    assert.ok(['2 terms', '3 terms', '500 terms', 'Product attributes', 'Manage attributes'].every((w) => words.includes(w)), 'term counts, label and the library link');
    assert.ok(byKey('g-3').disabled && words.includes('Over 200 terms: choose them one by one.'), 'an attribute past the term limit has no select all, with the block\'s note');

    // B-EA1F75BA: a search result from a page not loaded yet stays out of the full list.
    await typeSearch('pattern');
    assert.ok(texts().includes('Pattern') && !texts().includes('Size'), 'a search finds an attribute on a later page');
    await typeSearch('');
    assert.ok(texts().includes('Size') && !texts().includes('Pattern'), 'clearing the search shows only the loaded pages');

    // B-BD9B7F6D: the focused Load more keeps focus while it loads and after.
    byKey('more').focus();
    fire(button('Load more attributes'), 'click');
    assert.equal(document.activeElement.getAttribute('data-focus-key'), 'more', 'Load more keeps focus while it loads');
    assert.equal(document.activeElement.getAttribute('aria-disabled'), 'true', 'and says it is busy');
    fire(document.activeElement, 'click');
    await settle();
    assert.ok(texts().includes('Material') && !texts().includes('Pattern'), 'Load more adds the next page');
    assert.ok(document.activeElement === byKey('more') && document.activeElement.textContent === 'Load more attributes', 'focus stays on Load more while pages remain');
    fire(button('Load more attributes'), 'click');
    await settle();
    assert.ok(texts().includes('Pattern') && !button('Load more attributes'), 'after the last page the button goes away');
    assert.equal(document.activeElement, search, 'and focus goes to the search box');

    fire(byKey('o-1'), 'click');
    await settle();
    assert.ok(['Red', 'Blue', '2 products', '1 product'].every((w) => texts().includes(w)), 'an attribute opens on its terms with their product counts');

    const red = byKey('t-1');
    red.focus(); red.checked = true; fire(red);
    assert.deepEqual(savedSelection(), { attr_1: [1] }, 'a ticked term saves the block\'s selection');
    assert.equal(document.activeElement.getAttribute('data-focus-key'), 't-1', 'focus stays on the term just ticked');
    assert.ok(document.activeElement !== red && root.contains(document.activeElement), 'on the redrawn checkbox, not a removed one');
    assert.ok(descendants(root).some((el) => el.getAttribute('aria-label') === 'Remove Red'), 'the chosen term shows as a chip');

    // B-261D79CF: select all reads the term list again, so a term added in the library is chosen too.
    fire(byKey('o-2'), 'click');
    await settle();
    terms[2].push({ id: 14, title: 'XL' });
    const size = byKey('g-2'); size.checked = true; fire(size);
    await settle();
    assert.deepEqual(savedSelection(), { attr_1: [1], attr_2: [11, 12, 13, 14] }, 'select all ticks every term of the attribute, new ones too');
    assert.ok(texts().includes('XL'), 'the open attribute shows the new term');
    assert.ok(byKey('g-4').disabled && texts().includes('Up to 2 attributes. Remove one to add another.'), 'at the attribute limit, another attribute cannot be added');

    fire(descendants(root).find((el) => el.getAttribute('aria-label') === 'Remove Red'), 'click');
    assert.deepEqual(savedSelection(), { attr_2: [11, 12, 13, 14] }, 'a chip removes its term');
    const sizeAgain = byKey('g-2'); sizeAgain.checked = false; fire(sizeAgain);
    assert.equal(saved, '', 'clearing every term saves nothing');

    // B-3583936C: unticking before a slow select all finishes keeps the attribute clear.
    let release;
    slow = new Promise((resolve) => { release = resolve; });
    const color = byKey('g-1'); color.checked = true; fire(color);
    const colorAgain = byKey('g-1'); colorAgain.checked = false; fire(colorAgain);
    slow = null; release();
    await settle();
    assert.equal(saved, '', 'a select all undone before it finished is not saved');

    // B-8ABD2AB0: a slow select all does not save once its control has gone (another widget opened meanwhile).
    slow = new Promise((resolve) => { release = resolve; });
    const colorLater = byKey('g-1'); colorLater.checked = true; fire(colorLater);
    alive = false;
    slow = null; release();
    await settle();
    alive = true;
    assert.equal(saved, '', 'a select all that finishes after its control has gone is dropped');

    await typeSearch('red');
    assert.ok(requests.some((url) => /search=red/.test(url) && /match_terms=1/.test(url)), 'a search asks core for attributes whose name or terms match');
    const shown = texts();
    assert.ok(shown.includes('Red') && !shown.includes('Blue') && !shown.includes('Size'), 'an attribute found by a term shows open on that term');

    // B-3031F221: that search result can be closed.
    fire(byKey('o-1'), 'click');
    assert.ok(!texts().includes('Red') && byKey('o-1').getAttribute('aria-expanded') === 'false', 'a search result found by a term closes');
    fire(byKey('o-1'), 'click');
    assert.ok(texts().includes('Red') && byKey('o-1').getAttribute('aria-expanded') === 'true', 'and opens again');

    // B-261D79CF: coming back to the tab (as from Manage attributes) loads the lists again.
    await typeSearch('');
    terms[1].push({ id: 3, title: 'Green' });
    fire(document, 'visibilitychange');
    await settle();
    assert.ok(texts().includes('Green'), 'a term added in the library shows after a return to the tab');

    console.log('hand-picked-attributes: 29 checks, 0 failures');
} finally {
    await rm(dir, { recursive: true, force: true });
}
