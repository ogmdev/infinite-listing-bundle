import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { scrollToBottom, waitForController } from './support.js';

const WCAG_21_AA = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

for (const colorScheme of ['light', 'dark']) {
    for (const [path, prefix] of [['/books', 'books'], ['/documents', 'documents'], ['/virtual-books', 'virtual-books']]) {
        test(`${path} passes axe WCAG 2.1 AA in ${colorScheme} mode`, async ({ page }) => {
            await page.emulateMedia({ colorScheme, reducedMotion: 'reduce' });
            await page.goto(path);
            await waitForController(page, prefix);
            await scrollToBottom(page);
            await expect(page.locator(`[data-infinite-listing="${prefix}"] [role="status"]`)).not.toBeEmpty();

            const results = await new AxeBuilder({ page }).withTags(WCAG_21_AA).analyze();

            expect(results.violations.map((violation) => `${violation.id}: ${violation.nodes.map((node) => node.target.join(' ')).join(', ')}`)).toEqual([]);
        });
    }
}

test('the failure message and the retry button are reachable by keyboard', async ({ page }) => {
    await page.goto('/books');
    await waitForController(page, 'books');
    await page.route(/cursor=/, (route) => route.abort('connectionfailed'));
    await scrollToBottom(page);

    const retry = page.getByRole('button', { name: 'Réessayer' });
    await expect(retry).toBeVisible();
    await retry.focus();
    await expect(retry).toBeFocused();

    const results = await new AxeBuilder({ page }).withTags(WCAG_21_AA).analyze();
    expect(results.violations).toEqual([]);
});
