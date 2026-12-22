import { expect, test } from '@playwright/test';
import { leaveAndComeBack, waitForController, watchSecurityViolations } from './support.js';

test('keeps the DOM bounded while scrolling through every row', async ({ page }) => {
    const violations = watchSecurityViolations(page);
    await page.goto('/virtual-books');
    await waitForController(page, 'virtual-books');
    const status = page.locator('[data-infinite-listing="virtual-books"] [role="status"]');
    const mounted = page.locator('#virtual-books-rows > tr');
    let maximum = 0;
    await expect(page.locator('[data-infinite-listing="virtual-books"] table')).toHaveAttribute('aria-rowcount', '-1');

    for (let step = 0; step < 400 && (await status.textContent()) !== '600 lignes chargées sur 600'; step++) {
        await page.mouse.wheel(0, 1600);
        await page.waitForTimeout(40);
        maximum = Math.max(maximum, await mounted.count());
    }

    await expect(status).toHaveText('600 lignes chargées sur 600');
    await expect(page.locator('[data-infinite-listing="virtual-books"] table')).toHaveAttribute('aria-rowcount', '601');
    expect(maximum).toBeGreaterThan(0);
    expect(maximum).toBeLessThanOrEqual(40);
    await expect(page.locator('[data-infinite-listing-spacer]')).toHaveCount(2);

    await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
    await expect(page.locator('#virtual-books-rows > tr').last()).toHaveAttribute('aria-rowindex', '601');
    expect(violations).toEqual([]);
});

test('mounted rows stay in order with their row index', async ({ page }) => {
    await page.goto('/virtual-books');
    await waitForController(page, 'virtual-books');
    await page.mouse.wheel(0, 3000);
    await page.waitForTimeout(200);

    const indexes = await page.locator('#virtual-books-rows > tr').evaluateAll((rows) => rows.map((row) => Number(row.getAttribute('aria-rowindex'))));
    expect(indexes.length).toBeGreaterThan(5);
    indexes.forEach((index, position) => {
        if (position > 0) {
            expect(index).toBe(indexes[position - 1] + 1);
        }
    });
});

test('coming back through the history restarts a virtualized list from its first batch', async ({ page }) => {
    await page.goto('/virtual-books');
    await waitForController(page, 'virtual-books');
    const status = page.locator('[data-infinite-listing="virtual-books"] [role="status"]');
    const mounted = page.locator('#virtual-books-rows > tr');
    await page.mouse.wheel(0, 3000);
    await expect(status).toHaveText(/^\d+ lignes chargées$/);

    await leaveAndComeBack(page, 'virtual-books', 'Documents', 'documents');

    await page.evaluate(() => window.scrollTo(0, 0));
    await expect(mounted.first()).toHaveAttribute('aria-rowindex', '2');
    await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
    await expect.poll(async () => Number(await mounted.last().getAttribute('aria-rowindex'))).toBeGreaterThan(26);
});
