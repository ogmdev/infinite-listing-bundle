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

