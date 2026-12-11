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
    const documentObject = {
        activeElement: null,
        documentElement: { style: { setProperty() {}, removeProperty() {} } },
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

    return { banner, choiceButton, documentObject, listeners, sessionValues, consent, tick, pending };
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
    const { banner, listeners, pending } = setup({ choice: 'granted' });
    const openButton = {
        closest: (selector) => (selector === '[data-consent-open]' ? openButton : null),
    };
    Object.setPrototypeOf(openButton, banner.constructor.prototype);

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
