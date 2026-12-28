export function rowsFromNodes(nodes, idPrefix) {
    const rows = [];
    for (const node of nodes) {
        if (node.nodeType !== 1 || !node.id.startsWith(idPrefix)) {
            continue;
        }
        rows.push({ id: node.id, html: node.outerHTML });
    }

    return rows;
}

export class RowStore {
    #rows = [];
    #positions = new Map();

    get count() {
        return this.#rows.length;
    }

    idAt(index) {
        return this.#rows[index]?.id;
    }

    htmlAt(index) {
        return this.#rows[index]?.html;
    }

    idHolding(elementId) {
        if (this.#positions.has(elementId)) {
            return elementId;
        }

        return this.#rows.find((row) => row.html.includes(` id="${elementId}"`))?.id;
    }

    htmlOf(ids) {
        return this.#rows.filter((row) => ids.has(row.id)).map((row) => row.html).join('');
    }

    append(rows) {
        let added = 0;
        for (const row of rows) {
            const position = this.#positions.get(row.id);
            if (position !== undefined) {
                this.#rows[position] = row;
                continue;
            }
            this.#positions.set(row.id, this.#rows.length);
            this.#rows.push(row);
            added++;
        }

        return added;
    }

    prepend(rows) {
        this.reset([...rows, ...this.#without(rows, this.#rows)]);
    }

    replaceRow(id, rows) {
        const position = this.#positions.get(id);
        if (position === undefined) {
            return;
        }
        this.reset([
            ...this.#without(rows, this.#rows.slice(0, position)),
            ...rows,
            ...this.#without(rows, this.#rows.slice(position + 1)),
        ]);
    }

    reset(rows) {
        this.#rows = [];
        this.#positions = new Map();

        return this.append(rows);
    }

    #without(excluded, rows) {
        const ids = new Set(excluded.map((row) => row.id));

        return rows.filter((row) => !ids.has(row.id));
    }
}
