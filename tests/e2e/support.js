export const CONTROLLER = 'ogmdev--infinite-listing-bundle--listing';

export function watchSecurityViolations(page) {
    const violations = [];
    page.on('console', (message) => {
        if (message.type() === 'error' && /Content Security Policy|Refused to (apply|execute|load)/i.test(message.text())) {
            violations.push(message.text());
        }
    });
    page.on('pageerror', (error) => violations.push(error.message));

    return violations;
}

export async function waitForController(page, prefix) {
    await page.locator(`[data-infinite-listing="${prefix}"][data-controller="${CONTROLLER}"]`).waitFor();
    await page.waitForLoadState('networkidle');
}

export async function scrollToBottom(page) {
    await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
}


export async function scrollToOffset(page, offset) {
    await page.evaluate((top) => new Promise((resolve) => {
        window.addEventListener('scroll', () => requestAnimationFrame(resolve), { once: true });
        window.scrollTo(0, top);
    }), offset);
}

export async function leaveAndComeBack(page, origin, link, destination) {
    await page.getByRole('link', { name: link, exact: true }).dispatchEvent('click');
    await waitForController(page, destination);
    await scrollEventsDelivered(page);
    await page.goBack();
    await waitForController(page, origin);
}

async function scrollEventsDelivered(page) {
    await page.evaluate(() => new Promise((resolve) => {
        requestAnimationFrame(() => requestAnimationFrame(resolve));
    }));
}

export function requestsOfPage(page, path) {
    const requests = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.pathname === path && !url.searchParams.has('cursor')) {
            requests.push(request.url());
        }
    });

    return requests;
}
