import { expect, test } from '@playwright/test';
import { scrollToBottom, waitForController } from './support.js';

async function signInFrom(page, path) {
    await page.goto(path);
    await expect(page).toHaveURL(/\/login$/);
    await page.waitForLoadState('networkidle');
    await page.getByLabel('Identifiant').fill('reader');
    await page.getByLabel('Mot de passe').fill('reader');
    await page.getByRole('button', { name: 'Se connecter' }).click();
}

test('a login submitted by Turbo leads to the page of the listing', async ({ page }) => {
    await signInFrom(page, '/private/books');

    await expect(page).toHaveURL(/\/private\/books$/);
    await expect(page.locator('#books-rows > tr')).toHaveCount(25);
});

test('a batch asked after the end of the session leads to the login', async ({ page, context }) => {
    await signInFrom(page, '/private/books');
    await waitForController(page, 'books');
    await context.clearCookies();

    await scrollToBottom(page);

    await expect(page).toHaveURL(/\/login$/);
});

for (const [request, ask] of [
    ['a batch', scrollToBottom],
    ['a reload', (page) => page.evaluate(() => window.dispatchEvent(new CustomEvent('books:reload')))],
]) {
    test(`${request} redirected to another page reloads the page once`, async ({ page }) => {
        await page.goto('/books');
        await waitForController(page, 'books');
        await page.route(/(cursor|until)=/, (route) => route.fulfill({ status: 302, headers: { location: '/login' } }));

        const reload = page.waitForEvent('framenavigated');
        await ask(page);
        await reload;

        await expect(page).toHaveURL(/\/books$/);
        await waitForController(page, 'books');
        let reloads = 0;
        page.on('framenavigated', () => reloads++);
        await ask(page);
        await expect(page.getByRole('button', { name: 'Réessayer' })).toBeVisible();
        expect(reloads).toBe(0);
    });
}
