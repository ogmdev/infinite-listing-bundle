import { Controller } from '@hotwired/stimulus';
import { announcement } from './announcer.js';
import { rowsFromNodes } from './row_store.js';

const STREAM_MEDIA_TYPE = 'text/vnd.turbo-stream.html';
const UNAUTHORIZED = 401;
const UNPROCESSABLE_CONTENT = 422;
const HEADER_ROWS = 1;
const ARIA_UNKNOWN_COUNT = -1;
const RELOAD_LOOP_WINDOW_MS = 60000;

function leadsToAnotherPage(response) {
    const isStream = (response.headers.get('Content-Type') ?? '').startsWith(STREAM_MEDIA_TYPE);

    return response.status === UNAUTHORIZED || (response.redirected && response.ok && !isStream);
}

function pageWasJustReloaded() {
    const [navigation] = performance.getEntriesByType('navigation');

    return navigation?.type === 'reload' && performance.now() < RELOAD_LOOP_WINDOW_MS;
}

export default class extends Controller {
    static targets = ['rows', 'spacer', 'error', 'retry', 'status', 'more'];

    static values = {
        prefix: String,
        total: { type: Number, default: -1 },
        loaded: { type: Number, default: 0 },
        lastCursor: String,
        reloadUrl: String,
        untilParameter: { type: String, default: 'until' },
        virtualize: Boolean,
        overscan: { type: Number, default: 8 },
        estimatedRowHeight: { type: Number, default: 48 },
        locale: { type: String, default: 'en' },
        messages: Object,
    };

    #virtual = null;
    #firstBatch = null;
    #failedReload = false;
    #pageIsStale = false;
    #onStreamRender = (event) => this.#interceptStream(event);
    #onBeforeCache = () => this.#settleForPageCache();
    #onReloadRequest = () => this.reload();

    connect() {
        document.addEventListener('turbo:before-stream-render', this.#onStreamRender);
        document.addEventListener('turbo:before-cache', this.#onBeforeCache);
        window.addEventListener(`${this.prefixValue}:reload`, this.#onReloadRequest);

        if (this.virtualizeValue && this.hasRowsTarget && this.hasSpacerTarget) {
            this.#firstBatch = {
                rows: this.rowsTarget.innerHTML,
                more: this.hasMoreTarget ? this.moreTarget.innerHTML : null,
                loaded: this.loadedValue,
                total: this.totalValue,
                lastCursor: this.lastCursorValue,
            };
            this.#startVirtualization();
        }
    }

    disconnect() {
        document.removeEventListener('turbo:before-stream-render', this.#onStreamRender);
        document.removeEventListener('turbo:before-cache', this.#onBeforeCache);
        window.removeEventListener(`${this.prefixValue}:reload`, this.#onReloadRequest);
        this.#virtual?.stop();
        this.#virtual = null;
    }

    requestStarted(event) {
        if (!this.#isPagerFrame(event.target)) {
            return;
        }
        this.#setBusy(true);
        this.#hideFailure();
    }

    responseReceived(event) {
        if (!this.#isPagerFrame(event.target)) {
            return;
        }
        this.#setBusy(false);
        const { fetchResponse } = event.detail;
        if (leadsToAnotherPage(fetchResponse.response)) {
            event.preventDefault();
            this.#leaveForAnotherPage(event.target);

            return;
        }
        if (!fetchResponse.succeeded) {
            event.preventDefault();
            this.#showFailure(event.target, fetchResponse.statusCode === UNPROCESSABLE_CONTENT);
        }
    }

    requestFailed(event) {
        if (!this.#isPagerFrame(event.target)) {
            return;
        }
        this.#setBusy(false);
        this.#showFailure(event.target);
    }

    frameMissing(event) {
        if (!this.#isPagerFrame(event.target)) {
            return;
        }
        event.preventDefault();
        this.#setBusy(false);
        this.#showFailure(event.target);
    }

    retry() {
        if (this.#pageIsStale) {
            window.location.reload();

            return;
        }
        const retryHadFocus = this.hasRetryTarget && this.retryTarget === document.activeElement;
        this.#hideFailure();
        if (retryHadFocus) {
            this.#focusPager();
        }
        if (this.#failedReload) {
            this.#failedReload = false;
            this.reload();

            return;
        }
        const frame = this.#pagerFrame();
        if (!frame) {
            return;
        }
        frame.hidden = false;
        frame.reload();
    }

    async reload() {
        if (this.lastCursorValue === '' || this.reloadUrlValue === '') {
            return;
        }
        const url = new URL(this.reloadUrlValue, window.location.href);
        url.searchParams.set(this.untilParameterValue, this.lastCursorValue);
        this.#setBusy(true);
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: STREAM_MEDIA_TYPE, 'Turbo-Frame': this.#pagerId },
            });
            if (leadsToAnotherPage(response)) {
                this.#leaveForAnotherPage(null);

                return;
            }
            if (!response.ok) {
                this.#failedReload = true;
                this.#showFailure(null, response.status === UNPROCESSABLE_CONTENT);

                return;
            }
            const { renderStreamMessage } = await import('@hotwired/turbo');
            renderStreamMessage(await response.text());
        } catch {
            this.#failedReload = true;
            this.#showFailure(null);
        } finally {
            this.#setBusy(false);
        }
    }

    #leaveForAnotherPage(frame) {
        if (pageWasJustReloaded()) {
            this.#showFailure(frame, true);

            return;
        }
        window.location.reload();
    }

    get #rowsId() {
        return `${this.prefixValue}-rows`;
    }

    get #pagerId() {
        return `${this.prefixValue}-next`;
    }

    get #rowIdPrefix() {
        return `${this.prefixValue}-row-`;
    }

    #isPagerFrame(element) {
        return element instanceof Element && element.id === this.#pagerId;
    }

    #pagerFrame() {
        const frame = document.getElementById(this.#pagerId);

        return frame && this.element.contains(frame) ? frame : null;
    }

    async #startVirtualization() {
        const [{ VirtualWindow }, core] = await Promise.all([
            import('./virtual_window.js'),
            import('@tanstack/virtual-core'),
        ]);
        if (!this.element.isConnected || this.#virtual !== null) {
            return;
        }
        this.#virtual = new VirtualWindow({
            core,
            rows: this.rowsTarget,
            spacerTemplate: this.spacerTarget,
            idPrefix: this.#rowIdPrefix,
            overscan: this.overscanValue,
            estimatedRowHeight: this.estimatedRowHeightValue,
        });
        this.#virtual.start();
    }

    #interceptStream(event) {
        const stream = event.target;
        if (!(stream instanceof Element) || stream.getAttribute('target') !== this.#rowsId) {
            return;
        }
        const action = stream.getAttribute('action');
        const cursor = stream.dataset.cursor ?? '';
        const total = stream.dataset.total === undefined ? null : Number(stream.dataset.total);
        const virtual = this.#virtual;

        if (virtual !== null) {
            event.detail.render = (element) => {
                const rows = rowsFromNodes(element.templateContent.children, this.#rowIdPrefix);
                if (action === 'update') {
                    virtual.replace(rows);
                    this.#rowsReceived(rows.length, cursor, true, total);
                } else {
                    virtual.append(rows);
                    this.#rowsReceived(rows.length, cursor, false, total);
                }
            };

            return;
        }

        const render = event.detail.render;
        event.detail.render = async (element) => {
            const count = rowsFromNodes(element.templateContent.children, this.#rowIdPrefix).length;
            await render(element);
            this.#rowsReceived(count, cursor, action === 'update', total);
        };
    }

    #rowsReceived(count, cursor, replaced, total) {
        this.loadedValue = replaced ? count : this.loadedValue + count;
        if (cursor !== '') {
            this.lastCursorValue = cursor;
        }
        if (total !== null) {
            this.#setTotal(total);
        } else if (this.totalValue >= 0 && this.loadedValue > this.totalValue) {
            this.#setTotal(this.loadedValue);
        }
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = announcement(this.messagesValue, this.localeValue, this.loadedValue, this.totalValue);
        }
        this.dispatch('loaded', {
            prefix: this.prefixValue,
            detail: { loaded: this.loadedValue, total: this.totalValue, added: count },
        });
    }

    #setTotal(total) {
        this.totalValue = total;
        if (this.hasRowsTarget) {
            this.rowsTarget.closest('[aria-rowcount]')?.setAttribute('aria-rowcount', String(total >= 0 ? total + HEADER_ROWS : ARIA_UNKNOWN_COUNT));
        }
    }

    #setBusy(busy) {
        this.element.setAttribute('aria-busy', busy ? 'true' : 'false');
        this.dispatch('busy', { prefix: this.prefixValue, detail: { busy } });
    }

    #showFailure(frame, pageIsStale = false) {
        this.#pageIsStale = pageIsStale;
        if (frame instanceof HTMLElement) {
            frame.hidden = true;
        }
        if (this.hasErrorTarget) {
            this.errorTarget.hidden = false;
        }
        if (this.hasRetryTarget) {
            this.retryTarget.hidden = false;
        }
        this.dispatch('failed', { prefix: this.prefixValue });
    }

    #hideFailure() {
        if (this.hasErrorTarget) {
            this.errorTarget.hidden = true;
        }
        if (this.hasRetryTarget) {
            this.retryTarget.hidden = true;
        }
    }

    #focusPager() {
        const pager = this.hasMoreTarget ? this.moreTarget : this.element;
        if (!pager.hasAttribute('tabindex')) {
            pager.setAttribute('tabindex', '-1');
        }
        pager.focus({ preventScroll: true });
    }

    #settleForPageCache() {
        this.element.setAttribute('aria-busy', 'false');
        this.#hideFailure();
        if (this.#firstBatch === null) {
            const frame = this.#pagerFrame();
            if (frame) {
                frame.hidden = false;
            }

            return;
        }
        this.#restoreFirstBatch(this.#firstBatch);
    }

    #restoreFirstBatch(firstBatch) {
        this.#virtual?.stop();
        this.#virtual = null;
        this.rowsTarget.innerHTML = firstBatch.rows;
        if (this.hasMoreTarget && firstBatch.more !== null) {
            this.moreTarget.innerHTML = firstBatch.more;
        }
        this.loadedValue = firstBatch.loaded;
        this.#setTotal(firstBatch.total);
        this.lastCursorValue = firstBatch.lastCursor;
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = '';
        }
    }
}
