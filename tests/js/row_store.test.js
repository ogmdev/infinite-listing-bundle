import assert from 'node:assert/strict';
import { test } from 'node:test';
import { RowStore, rowsFromNodes } from '../../assets/dist/row_store.js';

const row = (id, html = `<tr id="${id}"></tr>`) => ({ id, html });

test('appends rows in order and skips a row it already holds', () => {
    const store = new RowStore();

    assert.equal(store.append([row('books-row-1'), row('books-row-2')]), 2);
    assert.equal(store.append([row('books-row-2', '<tr id="books-row-2" data-fresh></tr>'), row('books-row-3')]), 1);

    assert.equal(store.count, 3);
    assert.deepEqual([0, 1, 2].map((index) => store.idAt(index)), ['books-row-1', 'books-row-2', 'books-row-3']);
    assert.equal(store.htmlAt(1), '<tr id="books-row-2" data-fresh></tr>');
});

test('reset replaces every row', () => {
    const store = new RowStore();
    store.append([row('books-row-1'), row('books-row-2')]);

    store.reset([row('books-row-9')]);

    assert.equal(store.count, 1);
    assert.equal(store.idAt(0), 'books-row-9');
    assert.equal(store.idAt(1), undefined);
});

test('replacing a row puts the new rows at its place, once each', () => {
    const store = new RowStore();
    store.append([row('books-row-1'), row('books-row-2'), row('books-row-3'), row('books-row-4')]);

    store.replaceRow('books-row-2', [row('books-row-4', 'moved'), row('books-row-2', 'edited')]);
    store.replaceRow('books-row-3', []);
    store.prepend([row('books-row-0')]);

    assert.deepEqual([0, 1, 2, 3].map((index) => store.idAt(index)), ['books-row-0', 'books-row-1', 'books-row-4', 'books-row-2']);
    assert.equal(store.count, 4);
    assert.equal(store.htmlOf(new Set(['books-row-2', 'books-row-4'])), 'movededited');
});

test('finds the row holding an element by its id', () => {
    const store = new RowStore();
    store.append([row('books-row-1'), row('books-row-2', '<tr id="books-row-2"><td id="price-2" data-id="price-3"></td></tr>')]);

    assert.equal(store.idHolding('books-row-1'), 'books-row-1');
    assert.equal(store.idHolding('price-2'), 'books-row-2');
    assert.equal(store.idHolding('price-3'), undefined);
});

test('reads only the rows of its listing from a node list', () => {
    const nodes = [
        { nodeType: 1, id: 'books-row-1', outerHTML: '<tr id="books-row-1"></tr>' },
        { nodeType: 3, id: '', outerHTML: '' },
        { nodeType: 1, id: 'authors-row-1', outerHTML: '<tr id="authors-row-1"></tr>' },
        { nodeType: 1, id: '', outerHTML: '<tr></tr>' },
    ];

    assert.deepEqual(rowsFromNodes(nodes, 'books-row-'), [{ id: 'books-row-1', html: '<tr id="books-row-1"></tr>' }]);
});
