const { test, expect } = require('@playwright/test');
const { findVariableProduct, makePage, deletePage, widget, container } = require('./helpers');

// Picking a variation in the Buy Section shows that variation's price.
let product;
let pageId;

test.beforeAll(() => {
    product = findVariableProduct();
    pageId = makePage([container([widget('fluentcart_product_buy_section', { source: 'custom', product_id: String(product.id) })])]);
});

test.afterAll(() => deletePage(pageId));

test('a variation pick swaps the price', async ({ page }) => {
    await page.goto('/?page_id=' + pageId);
    const section = page.locator('.fct_buy_section');
    const start = await section.locator('.fct-product-variant-item.selected').getAttribute('data-cart-id');
    const other = product.variations.find((v) => String(v.id) !== start);

    await expect(section.locator(`.fct-product-item-price[data-variation-id="${start}"]`)).toBeVisible();
    await expect(section.locator(`.fct-product-item-price[data-variation-id="${other.id}"]`)).toBeHidden();

    await section.locator(`.fct-product-variant-item[data-cart-id="${other.id}"]`).click();
    await expect(section.locator(`.fct-product-item-price[data-variation-id="${other.id}"]`)).toBeVisible();
    await expect(section.locator(`.fct-product-item-price[data-variation-id="${start}"]`)).toBeHidden();
});
