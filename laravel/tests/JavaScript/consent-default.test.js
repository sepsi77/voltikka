import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const SOURCE = readFileSync(new URL('../../resources/js/consent-default.js', import.meta.url), 'utf8');
const DAY_MS = 86_400_000;
const NOW = Date.UTC(2026, 11, 11);
const DENIED = { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied' };
const GRANTED = { ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted', analytics_storage: 'granted' };

function memoryStorage(initial = {}) {
    const values = new Map(Object.entries(initial));

    return {
        getItem: (key) => (values.has(key) ? values.get(key) : null),
        setItem: (key, value) => values.set(key, value),
        values,
    };
}

// Runs the inline script the way the layout does: as a classic script on a fresh window.
function run({ storage = memoryStorage(), now = NOW } = {}) {
    const window = { localStorage: storage };
    const FixedDate = class extends Date {
        static now() {
            return now;
        }
    };

    vm.runInNewContext(SOURCE, { window, Date: FixedDate, JSON });

    // gtag pushes Arguments objects; turn them into arrays. The JSON round trip moves the
    // sandbox's objects into this realm so deepStrictEqual compares values, not prototypes.
    const entries = () => JSON.parse(JSON.stringify(window.dataLayer.map((entry) => (entry?.length !== undefined ? Array.from(entry) : entry))));

    return { window, storage, entries };
}

function stored(choice, at) {
    return memoryStorage({ voltikka_consent_v1: JSON.stringify({ choice, at }) });
}

test('a first visit sends denied defaults first, with no update and no stored choice', () => {
    const { window, entries } = run();

    assert.deepEqual(entries(), [
        ['consent', 'default', { ...DENIED, security_storage: 'granted' }],
        ['set', 'ads_data_redaction', true],
    ]);
    assert.equal(window.voltikkaConsent.choice, null);
});

test('gtag pushes an Arguments object, which GTM requires for consent commands', () => {
    const { window } = run();

    assert.equal(Object.prototype.toString.call(window.dataLayer[0]), '[object Arguments]');
});

test('a stored choice is applied as an update right after the defaults', () => {
    const granted = run({ storage: stored('granted', NOW - 10 * DAY_MS) });

    assert.deepEqual(granted.entries()[2], ['consent', 'update', GRANTED]);
    assert.equal(granted.window.voltikkaConsent.choice, 'granted');

    const denied = run({ storage: stored('denied', NOW - DAY_MS) });

    assert.deepEqual(denied.entries()[2], ['consent', 'update', DENIED]);
    assert.equal(denied.window.voltikkaConsent.choice, 'denied');
});

test('a choice older than 365 days, from the future, or malformed asks again', () => {
    for (const storage of [
        stored('granted', NOW - 366 * DAY_MS),
        stored('granted', NOW + DAY_MS),
        stored('maybe', NOW),
        stored('granted', 'yesterday'),
        memoryStorage({ voltikka_consent_v1: '{broken' }),
    ]) {
        const { window, entries } = run({ storage });

        assert.equal(window.voltikkaConsent.choice, null);
        assert.equal(entries().length, 2);
    }
});

test('blocked storage still sets the defaults and lets the visitor choose for this page', () => {
    const storage = {
        getItem() {
            throw new Error('blocked');
        },
        setItem() {
            throw new Error('blocked');
        },
    };
    const { window, entries } = run({ storage });

    window.voltikkaConsent.set('granted');

    assert.equal(window.voltikkaConsent.choice, 'granted');
    assert.deepEqual(entries().slice(2), [
        ['consent', 'update', GRANTED],
        { event: 'voltikka_consent', consent_choice: 'granted' },
    ]);
});

test('set() stores the choice, sends the update and one voltikka_consent event', () => {
    const { window, storage, entries } = run();

    window.voltikkaConsent.set('granted');
    window.voltikkaConsent.set('denied');

    assert.deepEqual(entries().slice(2), [
        ['consent', 'update', GRANTED],
        { event: 'voltikka_consent', consent_choice: 'granted' },
        ['consent', 'update', DENIED],
        { event: 'voltikka_consent', consent_choice: 'denied' },
    ]);
    assert.deepEqual(JSON.parse(storage.values.get('voltikka_consent_v1')), { choice: 'denied', at: NOW });
    assert.equal(window.voltikkaConsent.choice, 'denied');
});

test('set() ignores anything but granted or denied', () => {
    const { window, storage, entries } = run();

    window.voltikkaConsent.set('yes');

    assert.equal(entries().length, 2);
    assert.equal(storage.values.size, 0);
    assert.equal(window.voltikkaConsent.choice, null);
});
