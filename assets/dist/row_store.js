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

    reset(rows) {
        this.#rows = [];
        this.#positions = new Map();

        return this.append(rows);
    }
}
