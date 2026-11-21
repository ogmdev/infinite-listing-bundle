import assert from 'node:assert/strict';
import { test } from 'node:test';
import { announcement } from '../../assets/dist/announcer.js';

const messages = {
    loadedOne: '%loaded% ligne chargée',
    loadedOther: '%loaded% lignes chargées',
    loadedOfOne: '%loaded% ligne chargée sur %total%',
    loadedOfOther: '%loaded% lignes chargées sur %total%',
};

test('announces the loaded rows out of the total with the locale plural and digits', () => {
    assert.equal(announcement(messages, 'fr', 1250, 12000), '1 250 lignes chargées sur 12 000');
    assert.equal(announcement(messages, 'fr', 1, 1), '1 ligne chargée sur 1');
});

test('announces the loaded rows alone when the total is unknown', () => {
    assert.equal(announcement(messages, 'fr', 25, -1), '25 lignes chargées');
    assert.equal(announcement(messages, 'fr', 0, -1), '0 ligne chargée');
});

test('uses the English plural rules for an English page', () => {
    const english = {
        loadedOne: '%loaded% row loaded',
        loadedOther: '%loaded% rows loaded',
        loadedOfOne: '%loaded% row loaded of %total%',
        loadedOfOther: '%loaded% rows loaded of %total%',
    };
    assert.equal(announcement(english, 'en', 0, 10), '0 rows loaded of 10');
    assert.equal(announcement(english, 'en', 1, 10), '1 row loaded of 10');
});

test('says nothing when a message is missing', () => {
    assert.equal(announcement({}, 'fr', 3, 10), '');
});
