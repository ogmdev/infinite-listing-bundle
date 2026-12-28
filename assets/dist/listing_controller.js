import { Controller } from '@hotwired/stimulus';
import { announcement } from './announcer.js';
import { rowsFromNodes } from './row_store.js';

const HTML_MEDIA_TYPE = 'text/html';
const STREAM_MEDIA_TYPE = 'text/vnd.turbo-stream.html';
const UNFOLLOWED_REDIRECT = 'opaqueredirect';
const UNAUTHORIZED = 401;
const UNPROCESSABLE_CONTENT = 422;
const HEADER_ROWS = 1;
const ARIA_UNKNOWN_COUNT = -1;
const RELOAD_LOOP_WINDOW_MS = 60000;
const WINDOWED_ATTRIBUTE = 'data-infinite-listing-windowed';

function leadsToAnotherPage(response) {
    const isStream = (response.headers.get('Content-Type') ?? '').startsWith(STREAM_MEDIA_TYPE);

    return response.status === UNAUTHORIZED
        || response.type === UNFOLLOWED_REDIRECT
        || (response.redirected && response.ok && !isStream);
}

function afterTurboClonedThePage(callback) {
    setTimeout(() => setTimeout(callback));
}

function pageWasJustReloaded() {
    const [navigation] = performance.getEntriesByType('navigation');

    return navigation?.type === 'reload' && performance.now() < RELOAD_LOOP_WINDOW_MS;
}

export default class extends Controller {
    static targets = ['content', 'rows', 'spacer', 'error', 'retry', 'status', 'more'];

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
    #batches = null;
    #snapshotTaken = null;
    #onStreamRender = (event) => this.#interceptStream(event);
    #onBeforeCache = () => this.#settleForPageCache();
    #onReloadRequest = () => this.reload();
    #onBeforeMorph = (event) => {
        const virtual = this.#virtual;
        if (event.target !== this.element || virtual === null) {
            return;
        }
        virtual.detachSpacers();
        queueMicrotask(() => {
            if (this.#virtual === virtual) {
                virtual.attachSpacers();
            }
        });
    };
    #onMorph = (event) => {
        if (event.target === this.element) {
            this.#virtualizePage();
        }
    };

    connect() {
        document.addEventListener('turbo:before-stream-render', this.#onStreamRender);
        document.addEventListener('turbo:before-cache', this.#onBeforeCache);
        window.addEventListener(`${this.prefixValue}:reload`, this.#onReloadRequest);
        this.element.addEventListener('turbo:before-morph-element', this.#onBeforeMorph);
        this.element.addEventListener('turbo:morph-element', this.#onMorph);
        if (!this.#isCopyOfAWindow) {
            this.#virtualizePage();
        } else if (!document.documentElement.hasAttribute('data-turbo-preview')) {
            this.reload();
        }
    }

    disconnect() {
        document.removeEventListener('turbo:before-stream-render', this.#onStreamRender);
        document.removeEventListener('turbo:before-cache', this.#onBeforeCache);
        window.removeEventListener(`${this.prefixValue}:reload`, this.#onReloadRequest);
        this.element.removeEventListener('turbo:before-morph-element', this.#onBeforeMorph);
        this.element.removeEventListener('turbo:morph-element', this.#onMorph);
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
        if (this.lastCursorValue === '' || this.#isCopyOfAWindow) {
            await this.#reloadFromThePage();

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

    async #reloadFromThePage() {
        this.#setBusy(true);
        let listing = null;
        try {
            const response = await fetch(this.reloadUrlValue, {
                credentials: 'same-origin',
                headers: { Accept: HTML_MEDIA_TYPE },
                redirect: 'manual',
            });
            if (leadsToAnotherPage(response)) {
                this.#leaveForAnotherPage(null);

                return;
            }
            if (response.ok || response.status === UNPROCESSABLE_CONTENT) {
                const page = new DOMParser().parseFromString(await response.text(), HTML_MEDIA_TYPE);
                listing = page.querySelector(`[data-infinite-listing="${this.prefixValue}"]`);
            }
        } catch {
            listing = null;
        } finally {
            this.#setBusy(false);
        }
        const content = listing?.querySelector(this.#targetSelector('content')) ?? null;
        if (content === null || !this.hasContentTarget) {
            this.#failedReload = true;
            this.#showFailure(null);

            return;
        }
        this.#adopt(listing, content);
    }

    #adopt(listing, content) {
        for (const value of ['loaded', 'total', 'last-cursor']) {
            const attribute = `data-${this.identifier}-${value}-value`;
            this.element.setAttribute(attribute, listing.getAttribute(attribute) ?? '');
        }
        this.#failedReload = false;
        this.#hideFailure();
        this.contentTarget.replaceWith(document.importNode(content, true));
        if (this.hasMoreTarget) {
            this.moreTarget.innerHTML = listing.querySelector(this.#targetSelector('more'))?.innerHTML ?? '';
        }
        this.#virtualizePage();
        this.#rowsReceived(this.loadedValue, this.lastCursorValue, true, this.totalValue);
    }

    #targetSelector(name) {
        return `[data-${this.identifier}-target~="${name}"]`;
    }

    #leaveForAnotherPage(frame) {
        if (pageWasJustReloaded()) {
            this.#showFailure(frame, true);

            return;
        }
        window.location.reload();
    }

    get #isCopyOfAWindow() {
        return this.#virtual === null && this.element.hasAttribute(WINDOWED_ATTRIBUTE);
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

    #virtualizePage() {
        this.#virtual?.stop();
        this.#virtual = null;
        this.element.removeAttribute(WINDOWED_ATTRIBUTE);
        this.#firstBatch = null;
        if (!this.virtualizeValue || !this.hasRowsTarget || !this.hasSpacerTarget) {
            return;
        }
        this.#firstBatch = {
            ids: new Set(rowsFromNodes(this.rowsTarget.children, this.#rowIdPrefix).map((row) => row.id)),
            ...this.#pagerState(),
        };
        this.#startVirtualization();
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
        this.element.setAttribute(WINDOWED_ATTRIBUTE, '');
    }

    #interceptStream(event) {
        const stream = event.target;
        if (!(stream instanceof Element)) {
            return;
        }
        const target = stream.getAttribute('target');
        if (target === this.#rowsId) {
            this.#interceptRows(event, stream);
        } else if (target === this.#pagerId) {
            this.#renderPagerUnlessOutdated(event);
        } else if (target !== null && this.virtualizeValue) {
            const render = event.detail.render;
            event.detail.render = (element) => (this.#virtual === null
                ? render(element)
                : this.#virtual.edit(target, () => render(element)));
        } else {
            return;
        }
        this.#renderOnceSnapshotTaken(event);
    }

    #renderOnceSnapshotTaken(event) {
        const render = event.detail.render;
        event.detail.render = async (element) => {
            await this.#snapshotTaken;
            await render(element);
        };
    }

    #interceptRows(event, stream) {
        const action = stream.getAttribute('action');
        const cursor = stream.dataset.cursor ?? '';
        const total = stream.dataset.total === undefined ? null : Number(stream.dataset.total);
        const render = event.detail.render;

        event.detail.render = async (element) => {
            const rows = rowsFromNodes(element.templateContent.children, this.#rowIdPrefix);
            if (this.#virtual === null) {
                await render(element);
            } else if (action === 'update') {
                this.#virtual.replace(rows);
            } else {
                this.#virtual[action === 'prepend' ? 'prepend' : 'append'](rows);
            }
            this.#rowsReceived(rows.length, cursor, action === 'update', total);
        };
        if (action === 'append' && cursor !== '') {
            this.#renderRowsUnlessOutdated(event);
        }
    }

    #renderRowsUnlessOutdated(event) {
        const batches = this.#batchesOfThePager();
        const render = event.detail.render;
        event.detail.render = (element) => (this.#pagerSource === batches.nextSource ? render(element) : undefined);
    }

    #renderPagerUnlessOutdated(event) {
        const batches = this.#batchesOfThePager();
        const render = event.detail.render;
        event.detail.render = async (element) => {
            if (this.#pagerSource !== batches.nextSource) {
                return;
            }
            await render(element);
            batches.nextSource = this.#pagerSource;
        };
    }

    #batchesOfThePager() {
        const nextSource = this.#pagerSource;
        if (this.#batches === null || this.#batches.nextSource !== nextSource) {
            this.#batches = { nextSource };
        }

        return this.#batches;
    }

    get #pagerSource() {
        return this.#pagerFrame()?.getAttribute('src');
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
        const frame = this.#pagerFrame();
        if (frame) {
            frame.hidden = false;
        }
        const virtual = this.#virtual;
        if (virtual === null || virtual.paused) {
            return;
        }
        const left = window.scrollX;
        const top = window.scrollY;
        const current = this.#pagerState();
        const status = this.hasStatusTarget ? this.statusTarget.textContent : '';

        virtual.pause();
        this.element.removeAttribute(WINDOWED_ATTRIBUTE);
        this.rowsTarget.innerHTML = virtual.htmlOf(this.#firstBatch.ids);
        this.#restorePager(this.#firstBatch, '');

        this.#snapshotTaken = new Promise((resolve) => afterTurboClonedThePage(resolve)).then(() => {
            this.#snapshotTaken = null;
            if (this.#virtual !== virtual || !this.element.isConnected) {
                return;
            }
            this.#restorePager(current, status);
            this.element.setAttribute(WINDOWED_ATTRIBUTE, '');
            virtual.resume();
            window.scrollTo({ left, top, behavior: 'instant' });
        });
    }

    #pagerState() {
        return {
            more: this.hasMoreTarget ? this.moreTarget.innerHTML : null,
            loaded: this.loadedValue,
            total: this.totalValue,
            lastCursor: this.lastCursorValue,
        };
    }

    #restorePager({ more, loaded, total, lastCursor }, status) {
        if (this.hasMoreTarget && more !== null) {
            this.moreTarget.innerHTML = more;
        }
        this.loadedValue = loaded;
        this.#setTotal(total);
        this.lastCursorValue = lastCursor;
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = status;
        }
    }
}
