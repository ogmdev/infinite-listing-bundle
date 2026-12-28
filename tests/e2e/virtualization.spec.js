import { expect, test } from '@playwright/test';
import { leaveAndComeBack, scrollToBottom, waitForController, watchSecurityViolations } from './support.js';

const mountedRows = '#virtual-books-rows > tr';

async function openVirtualBooks(page) {
    await page.goto('/virtual-books');
    await waitForController(page, 'virtual-books');
    await expect(page.locator('[data-infinite-listing-spacer]')).toHaveCount(2);
}

async function receiveStream(page, attributes, content = '') {
    await page.evaluate(
        (html) => document.body.insertAdjacentHTML('beforeend', html),
        `<turbo-stream ${attributes}><template>${content}</template></turbo-stream>`,
    );
    await expect(page.locator('turbo-stream')).toHaveCount(0);
}

async function scrollAwayFrom(page, row) {
    await scrollToBottom(page);
    await expect(row).toHaveCount(0);
}

async function scrollBackToTop(page) {
    await page.evaluate(() => window.scrollTo(0, 0));
    await expect(page.locator(mountedRows).first()).toHaveAttribute('aria-rowindex', '2');
}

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

test('a row edited by a stream stays edited, once, wherever the window is', async ({ page }) => {
    await openVirtualBooks(page);
    const id = await page.locator(mountedRows).nth(2).getAttribute('id');
    const row = page.locator(`[id="${id}"]`);

    await receiveStream(page, `action="replace" target="${id}"`, `<tr id="${id}" aria-rowindex="4"><td id="edited-title">Mounted</td><td>—</td><td>—</td></tr>`);
    await page.mouse.wheel(0, 60);
    await expect(row).toHaveCount(1);
    await expect(row).toContainText('Mounted');

    await scrollAwayFrom(page, row);
    await receiveStream(page, 'action="update" target="edited-title"', 'Unmounted');
    await expect(row).toHaveCount(0);

    await scrollBackToTop(page);
    await expect(row).toHaveCount(1);
    await expect(row).toContainText('Unmounted');
    await expect(page.locator(mountedRows).nth(2)).toHaveAttribute('id', id);
});

test('a row removed or inserted by a stream stays so after a scroll', async ({ page }) => {
    await openVirtualBooks(page);
    const [first, second, third] = await page.locator(mountedRows).evaluateAll((rows) => rows.map((row) => row.id));

    await receiveStream(page, `action="remove" target="${second}"`);
    await receiveStream(page, `action="after" target="${first}"`, '<tr id="virtual-books-row-new"><td>Inserted</td><td>—</td><td>—</td></tr>');
    await receiveStream(page, 'action="prepend" target="virtual-books-rows"', '<tr id="virtual-books-row-top" aria-rowindex="2"><td>Prepended</td><td>—</td><td>—</td></tr>');
    await scrollAwayFrom(page, page.locator(`[id="${first}"]`));
    await scrollBackToTop(page);

    const ids = await page.locator(mountedRows).evaluateAll((rows) => rows.map((row) => row.id));
    expect(ids.slice(0, 4)).toEqual(['virtual-books-row-top', first, 'virtual-books-row-new', third]);
});

test('a morphed page restarts the window from the rows it brings', async ({ page }) => {
    await openVirtualBooks(page);
    await page.mouse.wheel(0, 3000);
    await expect(page.locator('[data-infinite-listing="virtual-books"] [role="status"]')).toHaveText(/lignes chargées/);
    await page.evaluate(() => {
        document.addEventListener('turbo:morph', () => document.documentElement.setAttribute('data-morphed', ''), { once: true });
    });

    await receiveStream(page, 'action="refresh" method="morph" scroll="preserve"');
    await expect(page.locator('html[data-morphed]')).toHaveCount(1);

    await expect(page.locator('[data-infinite-listing-spacer]')).toHaveCount(2);
    await scrollBackToTop(page);
    await scrollToBottom(page);
    await expect.poll(async () => Number(await page.locator(mountedRows).last().getAttribute('aria-rowindex'))).toBeGreaterThan(26);
    const ids = await page.locator(mountedRows).evaluateAll((rows) => rows.map((row) => row.id));
    expect(new Set(ids).size).toBe(ids.length);
    expect(ids.length).toBeLessThanOrEqual(40);
});

test('coming back through the history keeps the edits of the first batch', async ({ page }) => {
    await openVirtualBooks(page);
    const [removed, edited] = await page.locator(mountedRows).evaluateAll((rows) => rows.map((row) => row.id));
    await receiveStream(page, `action="remove" target="${removed}"`);
    await receiveStream(page, `action="replace" target="${edited}"`, `<tr id="${edited}" aria-rowindex="3"><td>Edited</td><td>—</td><td>—</td></tr>`);

    await leaveAndComeBack(page, 'virtual-books', 'Documents', 'documents');

    await expect(page.locator(mountedRows).first()).toHaveAttribute('id', edited);
    await expect(page.locator(mountedRows).first()).toContainText('Edited');
});

test('a morphed page keeps the block that follows the rows', async ({ page }) => {
    const totals = '<tbody class="totals"><tr><td>Total</td></tr></tbody>';
    await openVirtualBooks(page);
    await page.evaluate((html) => document.querySelector('table').insertAdjacentHTML('beforeend', html), totals);
    await page.route(/\/virtual-books$/, async (route) => {
        const response = await route.fetch();
        const body = (await response.text()).replace('</tbody></table>', `</tbody>${totals}</table>`);
        await route.fulfill({ response, body });
    });
    await page.evaluate(() => {
        document.addEventListener('turbo:morph', () => document.documentElement.setAttribute('data-morphed', ''), { once: true });
    });

    await receiveStream(page, 'action="refresh" method="morph" scroll="preserve"');
    await expect(page.locator('html[data-morphed]')).toHaveCount(1);

    await expect(page.locator('[data-infinite-listing-spacer]')).toHaveCount(2);
    await expect(page.locator('tbody.totals')).toHaveText('Total');
});

test('a row edited by a stream rendered with a delay stays edited', async ({ page }) => {
    await page.addInitScript(() => {
        document.addEventListener('turbo:before-stream-render', (event) => {
            const render = event.detail.render;
            event.detail.render = async (element) => {
                await new Promise((resolve) => setTimeout(resolve, 150));
                await render(element);
            };
        });
    });
    await openVirtualBooks(page);
    const [removed, edited] = await page.locator(mountedRows).evaluateAll((rows) => rows.map((row) => row.id));

    await receiveStream(page, `action="remove" target="${removed}"`);
    await scrollAwayFrom(page, page.locator(`[id="${edited}"]`));
    await receiveStream(page, `action="replace" target="${edited}"`, `<tr id="${edited}" aria-rowindex="2"><td>Edited</td><td>—</td><td>—</td></tr>`);
    await scrollBackToTop(page);

    await expect(page.locator(mountedRows).first()).toHaveAttribute('id', edited);
    await expect(page.locator(mountedRows).first()).toContainText('Edited');
    await expect(page.locator(`[id="${removed}"]`)).toHaveCount(0);
});

test('a row edited by a stream while Turbo takes its snapshot stays edited', async ({ page }) => {
    await page.goto('/virtual-books');
    await waitForController(page, 'virtual-books');
    await expect(page.locator('[data-infinite-listing-spacer]')).toHaveCount(2);
    const id = await page.locator(mountedRows).nth(2).getAttribute('id');

    await page.evaluate((row) => {
        document.addEventListener('turbo:before-stream-render', (event) => {
            const render = event.detail.render;
            event.detail.render = (stream) => {
                document.dispatchEvent(new CustomEvent('turbo:before-cache'));
                document.documentElement.setAttribute('data-snapshot', '');

                return render(stream);
            };
        }, { once: true });
        document.body.insertAdjacentHTML('beforeend', `<turbo-stream action="replace" target="${row}"><template><tr id="${row}"><td>Edited</td><td>-</td><td>-</td></tr></template></turbo-stream>`);
    }, id);

    await expect(page.locator('html[data-snapshot]')).toHaveCount(1);
    await expect(page.locator('turbo-stream')).toHaveCount(0);
    await expect(page.locator('[data-infinite-listing-spacer]')).toHaveCount(2);
    await expect(page.locator(`[id="${id}"]`)).toContainText('Edited');
});

test('a batch arriving while the page is morphed leaves no gap', async ({ page }) => {
    await openVirtualBooks(page);
    await page.evaluate(async () => {
        const { morphElements } = await import('@hotwired/turbo');
        const html = await (await fetch('/virtual-books')).text();
        const listing = () => document.querySelector('[data-infinite-listing="virtual-books"]');
        let batches = 0;
        document.addEventListener('turbo:before-stream-render', (event) => {
            if (event.target.getAttribute('target') === 'virtual-books-next' && ++batches === 2) {
                const fresh = new DOMParser().parseFromString(html, 'text/html');
                morphElements(listing(), fresh.querySelector('[data-infinite-listing="virtual-books"]'));
                document.documentElement.setAttribute('data-morphed', '');
            }
        });
    });
    await expect(async () => {
        await scrollToBottom(page);
        await expect(page.locator('html[data-morphed]')).toHaveCount(1, { timeout: 100 });
    }).toPass();

    const seen = new Set();
    await expect(async () => {
        await scrollToBottom(page);
        expect(Number(await page.locator(mountedRows).last().getAttribute('aria-rowindex'))).toBeGreaterThan(76);
    }).toPass();
    const bottom = await page.evaluate(() => document.documentElement.scrollHeight);
    for (let top = 0; top < bottom; top += 400) {
        await page.evaluate((offset) => window.scrollTo(0, offset), top);
        await page.waitForTimeout(50);
        (await page.locator(mountedRows).evaluateAll((rows) => rows.map((row) => Number(row.getAttribute('aria-rowindex'))))).forEach((index) => seen.add(index));
    }
    expect([...Array(75).keys()].map((index) => index + 2).filter((index) => !seen.has(index))).toEqual([]);
});

test('coming back through the history keeps the order of a list whose window never started', async ({ page }) => {
    await page.route(/virtual-core/, (route) => route.abort());
    await page.goto('/virtual-books');
    await waitForController(page, 'virtual-books');
    await scrollToBottom(page);
    await expect(page.locator(mountedRows)).toHaveCount(50);
    await scrollToBottom(page);
    await expect(page.locator(mountedRows)).toHaveCount(75);

    await leaveAndComeBack(page, 'virtual-books', 'Documents', 'documents');
    await scrollToBottom(page);

    await expect.poll(() => page.locator(mountedRows).count()).toBeGreaterThan(75);
    const indexes = await page.locator(mountedRows).evaluateAll((rows) => rows.map((row) => Number(row.getAttribute('aria-rowindex'))));
    expect(indexes).toEqual(indexes.map((_, position) => position + 2));
});

test('a frame navigation that changes the URL keeps the virtualized list, and coming back restarts it', async ({ page }) => {
    await openVirtualBooks(page);
    await page.route(/\/documents$/, async (route) => {
        const response = await route.fetch();
        await route.fulfill({ response, body: (await response.text()).replace('<h1>', '<turbo-frame id="detail">Detail</turbo-frame><h1>') });
    });
    await page.evaluate(() => document.querySelector('h1').insertAdjacentHTML(
        'afterend',
        '<a href="/documents" data-turbo-frame="detail" data-turbo-action="advance">Open</a><turbo-frame id="detail"></turbo-frame>',
    ));
    const status = page.locator('[data-infinite-listing="virtual-books"] [role="status"]');
    await expect(async () => {
        await scrollToBottom(page);
        await expect(status).toHaveText(/^(7[5-9]|[89]\d|\d{3}) lignes chargées$/, { timeout: 100 });
    }).toPass();
    await page.evaluate(() => window.scrollTo(0, 2400));
    const firstIndex = async () => Number(await page.locator(mountedRows).first().getAttribute('aria-rowindex'));
    await expect.poll(firstIndex).toBeGreaterThan(45);
    const [announced, before] = [await status.textContent(), await firstIndex()];

    await page.getByRole('link', { name: 'Open' }).dispatchEvent('click');
    await expect(page).toHaveURL(/\/documents$/);
    await expect(page.locator('#detail')).toHaveText('Detail');
    await page.waitForTimeout(200);

    await expect(page.locator('[data-infinite-listing-spacer]')).toHaveCount(2);
    expect(await page.evaluate(() => window.scrollY)).toBe(2400);
    expect(await firstIndex()).toBe(before);
    await expect(status).toHaveText(announced);

    await page.goBack();
    await expect(page).toHaveURL(/\/virtual-books$/);
    await page.evaluate(() => window.scrollTo(0, 0));
    await expect(page.locator(mountedRows).first()).toHaveAttribute('aria-rowindex', '2');
    await expect(page.locator('[data-infinite-listing-spacer]')).toHaveCount(2);
});
