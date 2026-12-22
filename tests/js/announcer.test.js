import assert from 'node:assert/strict';
import { test } from 'node:test';
import { announcement } from '../../assets/dist/announcer.js';

const COUNTS = [0, 1, 2, 3, 5, 6, 7, 11, 21, 100, 1000000];

function messagesOf(loaded, loadedOf, formOf) {
    const formOfCount = Object.fromEntries(COUNTS.map((count) => [count, formOf(count)]));

    return { loaded: { forms: loaded, formOfCount }, loadedOf: { forms: loadedOf, formOfCount } };
}

const french = messagesOf(
    ['%loaded% ligne chargée', '%loaded% lignes chargées'],
    ['%loaded% ligne chargée sur %total%', '%loaded% lignes chargées sur %total%'],
    (count) => (count < 2 ? 0 : 1),
);

test('announces the loaded rows out of the total with the locale plural and digits', () => {
    assert.equal(announcement(french, 'fr', 1250, 12000), '1 250 lignes chargées sur 12 000');
    assert.equal(announcement(french, 'fr', 1, 1), '1 ligne chargée sur 1');
});

test('announces the loaded rows alone when the total is unknown', () => {
    assert.equal(announcement(french, 'fr', 25, -1), '25 lignes chargées');
    assert.equal(announcement(french, 'fr', 0, -1), '0 ligne chargée');
});

test('uses the English plural rules for an English page', () => {
    const english = messagesOf(
        ['%loaded% row loaded', '%loaded% rows loaded'],
        ['%loaded% row loaded of %total%', '%loaded% rows loaded of %total%'],
        (count) => (count === 1 ? 0 : 1),
    );
    assert.equal(announcement(english, 'en', 0, 10), '0 rows loaded of 10');
    assert.equal(announcement(english, 'en', 1, 10), '1 row loaded of 10');
});

test('picks among the three plural forms of a Polish page', () => {
    const polish = messagesOf(
        ['%loaded% wiersz', '%loaded% wiersze', '%loaded% wierszy'],
        ['%loaded% wiersz z %total%', '%loaded% wiersze z %total%', '%loaded% wierszy z %total%'],
        (count) => (count === 1 ? 0 : count % 10 >= 2 && count % 10 <= 4 && (count % 100 < 12 || count % 100 > 14) ? 1 : 2),
    );
    assert.equal(announcement(polish, 'pl', 1, -1), '1 wiersz');
    assert.equal(announcement(polish, 'pl', 24, -1), '24 wiersze');
    assert.equal(announcement(polish, 'pl', 25, -1), '25 wierszy');
    assert.equal(announcement(polish, 'pl', 112, -1), '112 wierszy');
});

test('says nothing when a message is missing', () => {
    assert.equal(announcement({}, 'fr', 3, 10), '');
});
