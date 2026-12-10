const { test, expect } = require('@playwright/test');
const { wpEval, findVariableProduct, makePage, deletePage, widget, container } = require('./helpers');

// Product SKU in a Buy Section follows its picker; standalone it can pin a variation (#158).
let product;
let start;
let pin;
let pick;
let pinnedSku;
let pageId;

test.beforeAll(() => {
    product = findVariableProduct();
    const startId = wpEval(`echo \\FluentCart\\App\\Services\\Renderer\\ProductRenderer::startingVariant(\\FluentCart\\App\\Models\\Product::with('variants')->find(${product.id}))->id;`);
    start = product.variations.find((v) => String(v.id) === startId);
    const others = product.variations.filter((v) => v !== start);
    pick = others[0];
    pin = others[others.length - 1];

    const own = { source: 'custom', product_id: String(product.id) };
    pinnedSku = widget('fluentcart_product_sku', { ...own, variant_id: String(pin.id) });
    pageId = makePage([container([
        widget('fluentcart_product_buy_section', own, [container([
            widget('fluentcart_variation_selector'),
            widget('fluentcart_product_sku'),
            widget('fluent_cart_add_to_cart'),
        ], { content_width: 'full' })]),
        pinnedSku,
    ])]);
});

test.afterAll(() => deletePage(pageId));

test('storefront: the section SKU follows the pick, the pinned SKU shows its variation', async ({ page }) => {
    await page.goto('/?page_id=' + pageId);
    const section = page.locator('.fct_buy_section');
    const sectionSku = section.locator('.fct-product-sku__value:visible');
    const pinned = page.locator(`[data-fct-pinned-variant="${pin.id}"] .fct-product-sku__value`);

    await expect(section.locator('.fct-product-variant-item.selected')).toHaveAttribute('data-cart-id', String(start.id));
    await expect(sectionSku).toHaveText(start.sku);
    await expect(pinned).toHaveText(pin.sku);

    await section.locator(`.fct-product-variant-item[data-cart-id="${pick.id}"]`).click();
    await expect(sectionSku).toHaveText(pick.sku);
    // Core's rule: the pin sets the load state only; a shopper's pick moves it too.
    await expect(pinned).toHaveText(pick.sku);

    await section.locator(`.fct-product-variant-item[data-cart-id="${start.id}"]`).click();
    await expect(sectionSku).toHaveText(start.sku);
    await expect(pinned).toHaveText(start.sku);
});

test('editor: the pinned SKU\'s Variation control offers only its product\'s variations', async ({ page }) => {
    const other = wpEval(`echo get_posts(['post_type' => 'fluent-products', 'post_status' => 'publish', 'exclude' => [${product.id}], 'numberposts' => 1, 'fields' => 'ids'])[0];`);
    await page.goto(`/wp-admin/post.php?post=${pageId}&action=elementor`);
    const preview = page.frameLocator('#elementor-preview-iframe');
    await page.waitForFunction((id) => {
        try {
            return !!window.elementor.getContainer(id);
        } catch (e) {
            return false; // the editor is still loading
        }
    }, pinnedSku.id);
    await page.evaluate((id) => window.$e.run('document/elements/select', { container: window.elementor.getContainer(id) }), pinnedSku.id);

    const control = page.locator('.elementor-control-variant_id');
    await control.locator('.select2-selection').click();
    const options = page.locator('.select2-results__options--nested > .select2-results__option');
    await expect(page.locator('.select2-results__group')).toHaveText([product.title]);
    await expect(options).toHaveText(product.variations.map((v) => v.title));

    await page.locator('.select2-search__field').fill(pick.title);
    await expect(options).toHaveText(product.variations.filter((v) => v.title.toLowerCase().includes(pick.title.toLowerCase())).map((v) => v.title));
    await options.getByText(pick.title, { exact: true }).click();
    await expect(preview.locator(`.elementor-element-${pinnedSku.id} [data-fct-pinned-variant="${pick.id}"] .fct-product-sku__value`)).toHaveText(pick.sku);

    const variantSetting = () => page.evaluate((id) => window.elementor.getContainer(id).settings.get('variant_id'), pinnedSku.id);
    expect(String(await variantSetting())).toBe(String(pick.id));

    await page.evaluate(([id, productId]) => window.$e.run('document/elements/settings', { container: window.elementor.getContainer(id), settings: { product_id: productId } }), [pinnedSku.id, other]);
    expect(await variantSetting()).toBe('');
});
