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
    #measured = new WeakSet();
    #edits = new Map();
    #cleanups = [];
    #virtualizer = null;
    #top = null;
    #bottom = null;
    #rendering = false;
    #renderRequested = false;
    #paused = false;

    constructor({ core, rows, spacerTemplate, idPrefix, overscan, estimatedRowHeight }) {
        this.#core = core;
        this.#rows = rows;
        this.#spacerTemplate = spacerTemplate;
        this.#idPrefix = idPrefix;
        this.#overscan = overscan;
        this.#estimatedRowHeight = estimatedRowHeight;
    }

    start() {
        this.#top = createSpacer(this.#spacerTemplate);
        this.#bottom = createSpacer(this.#spacerTemplate);
        this.#fitSpacerToColumns(this.#top.size);
        this.#fitSpacerToColumns(this.#bottom.size);
        this.attachSpacers();

        this.#store.append(rowsFromNodes(this.#rows.children, this.#idPrefix));
        this.#rows.replaceChildren();

        const core = this.#core;
        this.#virtualizer = new core.Virtualizer({
            count: this.#store.count,
            getScrollElement: () => window,
            estimateSize: () => this.#estimatedRowHeight,
            overscan: this.#overscan,
            getItemKey: this.#itemKeys(),
            scrollMargin: this.#listTop(),
            indexAttribute: INDEX_ATTRIBUTE,
            observeElementRect: core.observeWindowRect,
            observeElementOffset: core.observeWindowOffset,
            scrollToFn: core.windowScroll,
            onChange: () => this.render(),
        });
        this.#cleanups.push(this.#virtualizer._didMount());

        const syncMargin = () => {
            if (this.#paused) {
                return;
            }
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
        this.#edits.clear();
        this.detachSpacers();
    }

    get paused() {
        return this.#paused;
    }

    pause() {
        this.#paused = true;
        this.#nodes.clear();
        this.#edits.clear();
        this.detachSpacers();
    }

    resume() {
        this.#paused = false;
        this.#rows.replaceChildren();
        this.attachSpacers();
        this.render();
    }

    attachSpacers() {
        this.#rows.before(this.#top.spacer);
        this.#rows.after(this.#bottom.spacer);
    }

    detachSpacers() {
        this.#top?.spacer.remove();
        this.#bottom?.spacer.remove();
    }

    append(rows) {
        this.#unmount(rows.map((row) => row.id));
        this.#store.append(rows);
        this.#storeChanged();
    }

    prepend(rows) {
        this.#unmount(rows.map((row) => row.id));
        this.#store.prepend(rows);
        this.#storeChanged();
    }

    replace(rows) {
        this.#unmount([...this.#nodes.keys()]);
        this.#store.reset(rows);
        this.#storeChanged();
    }

    htmlOf(ids) {
        return this.#store.htmlOf(ids);
    }

    async edit(elementId, change) {
        const id = this.#rowHolding(elementId);
        if (id === undefined) {
            return change();
        }
        const edit = this.#openEdit(id);
        try {
            return await change();
        } finally {
            this.#closeEdit(id, edit);
        }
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

    #rowHolding(elementId) {
        const element = document.getElementById(elementId);
        if (element === null) {
            return this.#store.idHolding(elementId);
        }

        return [...this.#nodes.keys()].find((id) => this.#nodesOf(id).some((node) => node.contains(element)));
    }

    #nodesOf(id) {
        const edit = this.#edits.get(id);
        if (edit === undefined) {
            return this.#nodes.has(id) ? [this.#nodes.get(id)] : [];
        }
        const nodes = [edit.start];
        while (nodes.at(-1) !== edit.end) {
            nodes.push(nodes.at(-1).nextSibling);
        }

        return nodes;
    }

    #openEdit(id) {
        let edit = this.#edits.get(id);
        if (edit === undefined) {
            const row = this.#nodes.get(id) ?? this.#mount(id);
            edit = { start: document.createComment(''), end: document.createComment(''), pending: 0 };
            row.before(edit.start);
            row.after(edit.end);
            this.#edits.set(id, edit);
        }
        edit.pending++;

        return edit;
    }

    #closeEdit(id, edit) {
        edit.pending--;
        if (this.#edits.get(id) !== edit) {
            edit.start.remove();
            edit.end.remove();

            return;
        }
        if (edit.pending > 0) {
            return;
        }
        const rows = this.#nodesOf(id).filter((node) => node instanceof Element && node.id.startsWith(this.#idPrefix));
        this.#nodesOf(id).filter((node) => !rows.includes(node)).forEach((node) => node.remove());
        this.#edits.delete(id);
        this.#nodes.delete(id);
        this.#unmount(rows.filter((row) => this.#nodes.get(row.id) !== row).map((row) => row.id));
        rows.forEach((row) => this.#nodes.set(row.id, row));
        this.#store.replaceRow(id, rowsFromNodes(rows, this.#idPrefix));
        this.#storeChanged();
    }

    #mount(id) {
        const node = buildRow(this.#store.htmlOf(new Set([id])));
        this.#rows.append(node);
        this.#nodes.set(id, node);

        return node;
    }

    #unmount(ids) {
        for (const id of ids) {
            this.#nodesOf(id).forEach((node) => node.remove());
            this.#edits.delete(id);
            this.#nodes.delete(id);
        }
    }

    #itemKeys() {
        return (index) => this.#store.idAt(index) ?? index;
    }

    #storeChanged() {
        if (!this.#virtualizer) {
            return;
        }
        this.#virtualizer.setOptions({ ...this.#virtualizer.options, count: this.#store.count, getItemKey: this.#itemKeys() });
        this.render();
    }

    #renderWindow() {
        const virtualizer = this.#virtualizer;
        if (!virtualizer || this.#paused) {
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
        this.#unmount([...this.#nodes.keys()].filter((id) => !wanted.has(id) && !this.#edits.has(id)));

        let previous = null;
        for (const item of items) {
            const id = this.#store.idAt(item.index);
            const html = this.#store.htmlAt(item.index);
            if (id === undefined || html === undefined) {
                continue;
            }
            let node = this.#nodes.get(id);
            if (node === undefined) {
                node = buildRow(html);
                this.#nodes.set(id, node);
            }
            node.setAttribute(INDEX_ATTRIBUTE, String(item.index));
            const mounted = this.#nodesOf(id);
            if (previous === null) {
                if (this.#rows.firstChild !== mounted[0]) {
                    this.#rows.prepend(...mounted);
                }
            } else if (previous.nextSibling !== mounted[0]) {
                previous.after(...mounted);
            }
            if (!this.#measured.has(node)) {
                this.#measured.add(node);
                virtualizer.measureElement(node);
            }
            previous = mounted.at(-1);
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
