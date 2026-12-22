import { expect, test } from '@playwright/test';
import { scrollToBottom, waitForController, watchSecurityViolations } from './support.js';

test('loads the next batches at the bottom and announces them', async ({ page }) => {
    const violations = watchSecurityViolations(page);
    await page.goto('/books');
    await waitForController(page, 'books');
    const rows = page.locator('#books-rows > tr');
    await expect(rows).toHaveCount(25);

    await scrollToBottom(page);
    await expect(rows).toHaveCount(50);
    await expect(page.locator('[data-infinite-listing="books"] [role="status"]')).toHaveText('50 lignes chargées sur 600');
    await expect(page.locator('[data-infinite-listing="books"]')).toHaveAttribute('aria-busy', 'false');
    await expect(rows.nth(49)).toHaveAttribute('aria-rowindex', '51');

    expect(violations).toEqual([]);
});

async function readEveryDocument(page) {
    await page.goto('/documents');
    await waitForController(page, 'documents');
    const rows = page.locator('#documents-rows > [role="row"]');

    for (let attempt = 0; attempt < 30 && await page.locator('turbo-frame#documents-next').count() > 0; attempt++) {
        const before = await rows.count();
        await scrollToBottom(page);
        await expect.poll(() => rows.count()).toBeGreaterThan(before);
    }

    return rows;
}

test('reaches the end of the list and removes the sentinel', async ({ page }) => {
    const rows = await readEveryDocument(page);

    await expect(rows).toHaveCount(120);
    await expect(page.locator('turbo-frame#documents-next')).toHaveCount(0);
    await expect(page.locator('[data-infinite-listing="documents"] [role="status"]')).toHaveText('120 lignes chargées sur 120');
    await expect(page.locator('[data-infinite-listing="documents"] [role="table"]')).toHaveAttribute('aria-rowcount', '121');
});

test('a sort link restarts the list from its first batch in the URL', async ({ page }) => {
    await page.goto('/books');
    await waitForController(page, 'books');
    await scrollToBottom(page);
    await expect(page.locator('#books-rows > tr')).toHaveCount(50);

    await page.getByRole('link', { name: 'Auteur' }).click();

    await expect(page).toHaveURL(/sort=author&direction=asc/);
    await expect(page.locator('th[data-sort-key="author"]')).toHaveAttribute('aria-sort', 'ascending');
    await expect(page.locator('#books-rows > tr')).toHaveCount(25);
});

test('a failed batch offers a retry that resumes the list', async ({ page }) => {
    await page.goto('/books');
    await waitForController(page, 'books');
    await page.route(/cursor=/, (route) => route.abort('connectionfailed'));

    await scrollToBottom(page);

    const retry = page.getByRole('button', { name: 'Réessayer' });
    await expect(retry).toBeVisible();
    await expect(page.getByText('Le chargement des lignes suivantes a échoué.')).toBeVisible();
    await expect(page.locator('[data-infinite-listing="books"]')).toHaveAttribute('aria-busy', 'false');

    await page.unroute(/cursor=/);
    await retry.click();

    await expect(page.locator('#books-rows > tr')).toHaveCount(50);
    await expect(retry).toBeHidden();
});

test('a server error shows the retry instead of Turbo content missing', async ({ page }) => {
    await page.goto('/books');
    await waitForController(page, 'books');
    await page.route(/cursor=/, (route) => route.fulfill({ status: 500, contentType: 'text/html', body: '<p>boom</p>' }));

    await scrollToBottom(page);

    await expect(page.getByRole('button', { name: 'Réessayer' })).toBeVisible();
    await expect(page.getByText('Content missing')).toHaveCount(0);
});

test('a 401 on a batch reloads the page', async ({ page }) => {
    await page.goto('/books');
    await waitForController(page, 'books');
    await page.route(/cursor=/, (route) => route.fulfill({ status: 401, body: '' }));

    const reload = page.waitForEvent('framenavigated');
    await scrollToBottom(page);
    await reload;

    await expect(page).toHaveURL(/\/books$/);
});

test('coming back through the history forgets the total learnt at the end', async ({ page }) => {
    await readEveryDocument(page);
    await expect(page.locator('[role="table"]')).toHaveAttribute('aria-rowcount', '121');

    await page.getByRole('link', { name: 'Livres', exact: true }).click();
    await expect(page).toHaveURL(/\/books$/);
    await page.goBack();

    await expect(page.locator('#documents-rows > [role="row"]')).toHaveCount(10);
    await expect(page.locator('[role="table"]')).toHaveAttribute('aria-rowcount', '-1');
});

test('coming back through the history restores a working first batch', async ({ page }) => {
    await page.goto('/books');
    await waitForController(page, 'books');
    await scrollToBottom(page);
    await expect(page.locator('#books-rows > tr')).toHaveCount(50);

    await page.getByRole('link', { name: 'Documents' }).click();
    await expect(page).toHaveURL(/\/documents$/);
    await page.goBack();

    await expect(page.locator('#books-rows > tr')).toHaveCount(25);
    await scrollToBottom(page);
    await expect(page.locator('#books-rows > tr')).toHaveCount(50);
});
