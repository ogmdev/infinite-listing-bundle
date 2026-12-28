import { expect, test } from '@playwright/test';
import { leaveAndComeBack, requestsOfPage, scrollToBottom, scrollToOffset, waitForController, watchSecurityViolations } from './support.js';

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
    await expect(page.getByRole('alert')).toHaveText('Le chargement des lignes suivantes a échoué.');
    await expect(page.locator('[data-infinite-listing="books"]')).toHaveAttribute('aria-busy', 'false');

    await page.unroute(/cursor=/);
    await retry.click();

    await expect(page.locator('#books-more')).toBeFocused();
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

test('a reload asked on an empty list brings its first rows without leaving the page', async ({ page }) => {
    await page.goto('/books?q=nothing-matches');
    await waitForController(page, 'books');
    await expect(page.locator('[data-infinite-listing-empty]')).toBeVisible();
    const loaded = await page.evaluateHandle(() => {
        const counts = [];
        window.addEventListener('books:loaded', (event) => counts.push(event.detail.loaded));
        document.documentElement.setAttribute('data-kept', '');
        document.querySelector('[data-infinite-listing="books"]').insertAdjacentHTML('afterbegin', '<input id="search-in-listing">');

        return counts;
    });
    await page.locator('#search-in-listing').fill('typed');
    await page.route(/q=nothing-matches/, (route) => route.continue({ url: new URL('/books', route.request().url()).href }));

    await page.evaluate(() => window.dispatchEvent(new CustomEvent('books:reload')));

    await expect(page.locator('#books-rows > tr')).toHaveCount(25);
    await expect(page.locator('html[data-kept]')).toHaveCount(1);
    await expect(page.locator('#search-in-listing')).toHaveValue('typed');
    await expect(page.locator('#search-in-listing')).toBeFocused();
    await expect(page.locator('[data-infinite-listing="books"] [role="status"]')).toHaveText(/^25 lignes chargées/);
    expect(await loaded.jsonValue()).toEqual([25]);
    await scrollToBottom(page);
    await expect(page.locator('#books-rows > tr')).toHaveCount(50);
});

test('the retry of an empty list takes the rows of a page with an invalid form and keeps the focus', async ({ page }) => {
    await page.goto('/books?q=nothing-matches');
    await waitForController(page, 'books');
    const rows = await (await page.request.get('/books')).text();
    let status = 500;
    await page.route(/q=nothing-matches/, (route) => route.fulfill({ status, contentType: 'text/html', body: status === 500 ? '' : rows }));
    await page.evaluate(() => window.dispatchEvent(new CustomEvent('books:reload')));
    const retry = page.getByRole('button', { name: 'Réessayer' });
    await expect(retry).toBeVisible();

    status = 422;
    await retry.press('Enter');

    await expect(page.locator('#books-rows > tr')).toHaveCount(25);
    await expect(retry).toBeHidden();
    await expect(page.locator('#books-more')).toBeFocused();
});

test('a reload of an empty list sent to a login on another origin reloads the page', async ({ page }) => {
    await page.goto('/books?q=nothing-matches');
    await waitForController(page, 'books');
    await page.route(/q=nothing-matches/, (route) => (route.request().isNavigationRequest()
        ? route.continue()
        : route.fulfill({ status: 302, headers: { Location: 'https://login.example.com/' } })));

    const reload = page.waitForEvent('framenavigated');
    await page.evaluate(() => window.dispatchEvent(new CustomEvent('books:reload')));
    await reload;

    await expect(page).toHaveURL(/\/books\?q=nothing-matches$/);
});

test('rows rendered with a delay by the application are all kept in order', async ({ page }) => {
    await page.goto('/books');
    await waitForController(page, 'books');
    await page.evaluate(() => document.addEventListener('turbo:before-stream-render', (event) => {
        if (event.target.getAttribute('action') !== 'append') {
            return;
        }
        const render = event.detail.render;
        event.detail.render = async (stream) => {
            await new Promise((resolve) => setTimeout(resolve, 100));
            await render(stream);
        };
    }));

    await expect(async () => {
        await scrollToBottom(page);
        expect(await page.locator('#books-rows > tr').count()).toBeGreaterThanOrEqual(100);
    }).toPass();

    const indexes = await page.locator('#books-rows > tr').evaluateAll((rows) => rows.map((row) => Number(row.getAttribute('aria-rowindex'))));
    expect(indexes).toEqual(indexes.map((_, position) => position + 2));
});

test('the retry of a refused cursor reloads the page', async ({ page }) => {
    await page.goto('/books');
    await waitForController(page, 'books');
    await page.route(/cursor=/, (route) => route.continue({ url: route.request().url().replace(/cursor=[^&]+/, 'cursor=stale') }));

    await scrollToBottom(page);
    const retry = page.getByRole('button', { name: 'Réessayer' });
    await expect(retry).toBeVisible();
    await page.unroute(/cursor=/);
    const reload = page.waitForEvent('framenavigated');
    await retry.click();
    await reload;

    await waitForController(page, 'books');
    await scrollToBottom(page);
    await expect(page.locator('#books-rows > tr')).toHaveCount(50);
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

test('coming back through the history gives the rows and the position back', async ({ page }) => {
    await page.goto('/books');
    await waitForController(page, 'books');
    const rows = page.locator('#books-rows > tr');
    await scrollToBottom(page);
    await expect(rows).toHaveCount(50);
    await scrollToOffset(page, 900);
    const pageRequests = requestsOfPage(page, '/books');

    await leaveAndComeBack(page, 'books', 'Documents', 'documents');

    await expect(rows).toHaveCount(50);
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(900);
    expect(pageRequests).toEqual([]);
    await scrollToBottom(page);
    await expect(rows).toHaveCount(75);
    await expect(page.locator('[data-infinite-listing="books"] [role="status"]')).toHaveText('75 lignes chargées sur 600');
});

test('coming back through the history keeps a list read to its end', async ({ page }) => {
    const rows = await readEveryDocument(page);
    const table = page.locator('[data-infinite-listing="documents"] [role="table"]');
    await expect(table).toHaveAttribute('aria-rowcount', '121');

    await leaveAndComeBack(page, 'documents', 'Livres', 'books');

    await expect(rows).toHaveCount(120);
    await expect(page.locator('turbo-frame#documents-next')).toHaveCount(0);
    await expect(table).toHaveAttribute('aria-rowcount', '121');
});

test('a list left on a failed batch loads again when coming back', async ({ page }) => {
    await page.goto('/books');
    await waitForController(page, 'books');
    await page.route(/cursor=/, (route) => route.abort('connectionfailed'));
    await scrollToBottom(page);
    const retry = page.getByRole('button', { name: 'Réessayer' });
    await expect(retry).toBeVisible();
    await page.unroute(/cursor=/);

    await leaveAndComeBack(page, 'books', 'Documents', 'documents');

    await expect(retry).toBeHidden();
    await scrollToBottom(page);
    await expect(page.locator('#books-rows > tr')).toHaveCount(50);
});
