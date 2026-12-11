import assert from 'node:assert/strict';
import test from 'node:test';
import { createCookieConsent } from '../../resources/js/cookie-consent.js';

// A minimal window: one banner element, manual timers and in-memory session storage.
function setup({ choice = null, sessionHidden = false, sessionBlocked = false } = {}) {
    class Element {}
    const timers = [];
    const listeners = {};
    const sessionValues = new Map(sessionHidden ? [['voltikka_consent_banner_hidden', '1']] : []);
    const choiceButton = Object.assign(new Element(), { focus() {} });
    const banner = Object.assign(new Element(), {
        hidden: true,
        hovered: false,
        offsetHeight: 120,
        matches: (selector) => selector === ':hover' && banner.hovered,
        contains: (node) => node === banner || node === choiceButton,
        querySelector: () => choiceButton,
    });
    choiceButton.closest = (selector) => (selector === '[data-consent-choice]' ? choiceButton : null);
    choiceButton.dataset = { consentChoice: 'denied' };
    const styles = new Map();
    const documentObject = {
        activeElement: null,
        documentElement: {
            style: {
                setProperty: (name, value) => styles.set(name, value),
                removeProperty: (name) => styles.delete(name),
            },
        },
        querySelector: () => banner,
        addEventListener: (type, listener) => {
            listeners[`document:${type}`] = listener;
        },
    };
    const consent = {
        choice,
        set(value) {
            consent.choice = value;
        },
    };
    const windowObject = {
        document: documentObject,
        Element,
        voltikkaConsent: consent,
        sessionStorage: {
            getItem: (key) => {
                if (sessionBlocked) throw new Error('blocked');
                return sessionValues.has(key) ? sessionValues.get(key) : null;
            },
            setItem: (key, value) => {
                if (sessionBlocked) throw new Error('blocked');
                sessionValues.set(key, value);
            },
        },
        setTimeout: (callback, ms) => timers.push({ callback, ms }) - 1,
        clearTimeout: (id) => {
            if (id !== null && timers[id]) timers[id].cancelled = true;
        },
        addEventListener: (type, listener) => {
            listeners[type] = listener;
        },
    };
    // Runs the newest pending timer, as if its delay had passed.
    const tick = () => {
        const timer = timers.findLast((entry) => !entry.cancelled && !entry.ran);
        assert.ok(timer, 'a pending timer');
        timer.ran = true;
        timer.callback();

        return timer.ms;
    };
    const pending = () => timers.filter((entry) => !entry.cancelled && !entry.ran).length;

    createCookieConsent({ windowObject }).start();

    const openButton = Object.assign(new Element(), {
        closest: (selector) => (selector === '[data-consent-open]' ? openButton : null),
    });

    return { banner, choiceButton, openButton, documentObject, listeners, sessionValues, styles, consent, tick, pending };
}

test('a first-visit banner hides itself after 20 s and stays hidden for the session', () => {
    const { banner, sessionValues, tick } = setup();

    assert.equal(banner.hidden, false);
    assert.equal(tick(), 20000);
    assert.equal(banner.hidden, true);
    assert.equal(sessionValues.get('voltikka_consent_banner_hidden'), '1');
});

test('the banner stays hidden on later pages of the same session, but shows when the session is new', () => {
    assert.equal(setup({ sessionHidden: true }).banner.hidden, true);
    assert.equal(setup().banner.hidden, false);
});

test('a stored choice shows no banner and starts no timer', () => {
    const { banner, pending } = setup({ choice: 'granted' });

    assert.equal(banner.hidden, true);
    assert.equal(pending(), 0);
});

test('the banner waits while the pointer is over it or focus is inside it', () => {
    const { banner, documentObject, choiceButton, tick } = setup();

    banner.hovered = true;
    tick();
    assert.equal(banner.hidden, false);

    banner.hovered = false;
    documentObject.activeElement = choiceButton;
    assert.equal(tick(), 5000);
    assert.equal(banner.hidden, false);

    documentObject.activeElement = null;
    tick();
    assert.equal(banner.hidden, true);
});

test('a choice cancels the timer', () => {
    const { banner, choiceButton, listeners, consent, pending } = setup();

    listeners['document:click']({ target: choiceButton });

    assert.equal(consent.choice, 'denied');
    assert.equal(banner.hidden, true);
    assert.equal(pending(), 0);
});

test('a banner opened from Evästeasetukset never hides on its own', () => {
    const { banner, openButton, listeners, pending } = setup({ choice: 'granted' });

    listeners['document:click']({ target: openButton });

    assert.equal(banner.hidden, false);
    assert.equal(pending(), 0);
});

test('without session storage the banner still hides after 20 s on the current page', () => {
    const { banner, tick } = setup({ sessionBlocked: true });

    assert.equal(banner.hidden, false);
    tick();
    assert.equal(banner.hidden, true);
});

test('a choice made in another tab hides the prompt, cancels its timer and frees the reserved space', () => {
    const { banner, listeners, styles, consent, pending } = setup();

    assert.equal(styles.get('--vk-consent-height'), '120px');
    consent.choice = 'denied';
    listeners['voltikka-consent-change']();

    assert.equal(banner.hidden, true);
    assert.equal(pending(), 0);
    assert.equal(styles.has('--vk-consent-height'), false);

    // Cleared again in that tab: one new prompt with one timer.
    consent.choice = null;
    listeners['voltikka-consent-change']();

    assert.equal(banner.hidden, false);
    assert.equal(pending(), 1);
});

test('a choice made in another tab leaves a banner opened from Evästeasetukset open', () => {
    const { banner, openButton, listeners, consent } = setup({ choice: 'granted' });

    listeners['document:click']({ target: openButton });
    consent.choice = 'denied';
    listeners['voltikka-consent-change']();

    assert.equal(banner.hidden, false);
});

test('a page restored from the back/forward cache hides its prompt once the session flag is set', () => {
    const { banner, listeners, sessionValues, styles, pending } = setup();

    // The banner hid itself on a later page; then the visitor goes Back.
    sessionValues.set('voltikka_consent_banner_hidden', '1');
    listeners.pageshow({ persisted: false });
    assert.equal(banner.hidden, false);

    listeners.pageshow({ persisted: true });
    assert.equal(banner.hidden, true);
    assert.equal(pending(), 0);
    assert.equal(styles.has('--vk-consent-height'), false);
});

test('a restored page keeps a banner opened from Evästeasetukset', () => {
    const { banner, openButton, listeners } = setup({ choice: 'granted', sessionHidden: true });

    listeners['document:click']({ target: openButton });
    listeners.pageshow({ persisted: true });

    assert.equal(banner.hidden, false);
});
