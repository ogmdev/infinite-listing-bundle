import { RowStore, rowsFromNodes } from './row_store.js';

const SIZE_SELECTOR = '[data-infinite-listing-spacer-size]';
const INDEX_ATTRIBUTE = 'data-index';
const MAX_RENDER_PASSES = 5;

function createSpacer(template) {
    const spacer = template.content.firstElementChild?.cloneNode(true);
    if (!(spacer instanceof Element)) {
        throw new Error('The spacer template of an infinite listing must hold one element.');
    }
    const size = spacer.matches(SIZE_SELECTOR) ? spacer : spacer.querySelector(SIZE_SELECTOR) ?? spacer;
    size.style.padding = '0';
    size.style.border = '0';

    return { spacer, size };
}

function buildRow(html) {
    const template = document.createElement('template');
    template.innerHTML = html;
    const node = template.content.firstElementChild;
    if (!node) {
        throw new Error('An infinite listing row must be one element.');
    }

    return document.importNode(node, true);
}

export class VirtualWindow {
    #core;
    #rows;
    #spacerTemplate;
    #idPrefix;
    #overscan;
    #estimatedRowHeight;
    #store = new RowStore();
    #nodes = new Map();
    #cleanups = [];
    #virtualizer = null;
    #top = null;
    #bottom = null;
    #rendering = false;
    #renderRequested = false;

    constructor({ core, rows, spacerTemplate, idPrefix, overscan, estimatedRowHeight }) {
        this.#core = core;
        this.#rows = rows;
        this.#spacerTemplate = spacerTemplate;
        this.#idPrefix = idPrefix;
        this.#overscan = overscan;
        this.#estimatedRowHeight = estimatedRowHeight;
    }

    get count() {
        return this.#store.count;
    }

    get mounted() {
        return this.#nodes.size;
    }

    start() {
        this.#top = createSpacer(this.#spacerTemplate);
        this.#bottom = createSpacer(this.#spacerTemplate);
        this.#fitSpacerToColumns(this.#top.size);
        this.#fitSpacerToColumns(this.#bottom.size);
        this.#rows.before(this.#top.spacer);
        this.#rows.after(this.#bottom.spacer);

        this.#store.append(rowsFromNodes(this.#rows.children, this.#idPrefix));
        this.#rows.replaceChildren();

        const core = this.#core;
        this.#virtualizer = new core.Virtualizer({
            count: this.#store.count,
            getScrollElement: () => window,
            estimateSize: () => this.#estimatedRowHeight,
            overscan: this.#overscan,
            getItemKey: (index) => this.#store.idAt(index) ?? index,
            scrollMargin: this.#listTop(),
            indexAttribute: INDEX_ATTRIBUTE,
            observeElementRect: core.observeWindowRect,
            observeElementOffset: core.observeWindowOffset,
            scrollToFn: core.windowScroll,
            onChange: () => this.render(),
        });
        this.#cleanups.push(this.#virtualizer._didMount());

        const syncMargin = () => {
            const margin = this.#listTop();
            if (this.#virtualizer && margin !== this.#virtualizer.options.scrollMargin) {
                this.#virtualizer.setOptions({ ...this.#virtualizer.options, scrollMargin: margin });
                this.render();
            }
        };
        const layoutAbove = new ResizeObserver(() => requestAnimationFrame(syncMargin));
        layoutAbove.observe(document.body);
        this.#cleanups.push(() => layoutAbove.disconnect());

        this.render();
    }

    stop() {
        this.#cleanups.forEach((cleanup) => cleanup());
        this.#cleanups = [];
        this.#virtualizer = null;
        this.#nodes.clear();
        this.#top?.spacer.remove();
        this.#bottom?.spacer.remove();
    }

    append(rows) {
        const added = this.#store.append(rows);
        this.#refreshCount();

        return added;
    }

    replace(rows) {
        this.#nodes.forEach((node) => node.remove());
        this.#nodes.clear();
        this.#store.reset(rows);
        this.#refreshCount();
    }

    render() {
        if (this.#rendering) {
            this.#renderRequested = true;

            return;
        }
        this.#rendering = true;
        try {
            let passes = 0;
            do {
                this.#renderRequested = false;
                this.#renderWindow();
                passes++;
            } while (this.#renderRequested && passes < MAX_RENDER_PASSES);
        } finally {
            this.#rendering = false;
        }
        if (this.#renderRequested) {
            requestAnimationFrame(() => this.render());
        }
    }

    #refreshCount() {
        if (!this.#virtualizer) {
            return;
        }
        this.#virtualizer.setOptions({ ...this.#virtualizer.options, count: this.#store.count });
        this.render();
    }

    #renderWindow() {
        const virtualizer = this.#virtualizer;
        if (!virtualizer) {
            return;
        }
        virtualizer._willUpdate();
        const items = virtualizer.getVirtualItems();
        const margin = virtualizer.options.scrollMargin;

        const wanted = new Set();
        for (const item of items) {
            const id = this.#store.idAt(item.index);
            if (id !== undefined) {
                wanted.add(id);
            }
        }
        for (const [id, node] of this.#nodes) {
            if (!wanted.has(id)) {
                node.remove();
                this.#nodes.delete(id);
            }
        }

        let previous = null;
        for (const item of items) {
            const id = this.#store.idAt(item.index);
            const html = this.#store.htmlAt(item.index);
            if (id === undefined || html === undefined) {
                continue;
            }
            let node = this.#nodes.get(id);
            const fresh = node === undefined;
            if (fresh) {
                node = buildRow(html);
                this.#nodes.set(id, node);
            }
            node.setAttribute(INDEX_ATTRIBUTE, String(item.index));
            if (previous === null) {
                if (this.#rows.firstElementChild !== node) {
                    this.#rows.prepend(node);
                }
            } else if (previous.nextElementSibling !== node) {
                previous.after(node);
            }
            if (fresh) {
                virtualizer.measureElement(node);
            }
            previous = node;
        }

        const first = items[0];
        const last = items[items.length - 1];
        const totalSize = virtualizer.getTotalSize();
        this.#top.size.style.height = `${first ? Math.max(0, first.start - margin) : 0}px`;
        this.#bottom.size.style.height = `${last ? Math.max(0, totalSize - (last.end - margin)) : totalSize}px`;
    }

    #listTop() {
        const anchor = this.#top?.spacer ?? this.#rows;

        return anchor.getBoundingClientRect().top + window.scrollY;
    }

    #fitSpacerToColumns(size) {
        if (!(size instanceof HTMLTableCellElement)) {
            return;
        }
        const table = this.#rows.closest('table');
        const columns = table?.tHead?.rows[0]?.cells.length ?? 1;
        size.colSpan = Math.max(1, columns);
    }
}
