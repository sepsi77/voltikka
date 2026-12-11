// Google Consent Mode v2 for the GTM container (VOL-76). The layout inlines this file in <head>
// before the GTM snippet, because the consent default must reach the data layer before gtm.js
// loads. It is a plain script, not a Vite module (Vite modules run after the parser).
//
// Everything starts denied. A stored choice younger than CHOICE_MAX_AGE_DAYS is applied at
// once with a consent update, still before gtm.js. The banner (resources/js/cookie-consent.js)
// calls window.voltikkaConsent.set() when the visitor chooses; that stores the choice, sends
// the update and pushes one `voltikka_consent` event that GTM can use as a trigger. A choice made
// in another tab (`storage`) or a page restored from the back/forward cache (`pageshow`) is
// applied with an update only, so an earlier grant never outlives a later rejection.
//
// Every state change also pushes `voltikka_consent_state` ('granted' or 'denied'). GA4 and Ads
// triggers in GTM require it to equal 'granted': HTML from before this script never sets it, so
// those tags cannot fire there, whatever GTM does with an unset consent signal.
// See app/Services/Analytics/AGENTS.md ("Cookie consent").
(function (w) {
    var STORAGE_KEY = 'voltikka_consent_v1';
    var CHOICE_MAX_AGE_DAYS = 365;
    var DAY_MS = 24 * 60 * 60 * 1000;

    w.dataLayer = w.dataLayer || [];
    // GTM reads consent commands only as Arguments objects, so gtag pushes `arguments`.
    w.gtag = w.gtag || function () {
        w.dataLayer.push(arguments);
    };

    function signals(choice) {
        var value = choice === 'granted' ? 'granted' : 'denied';

        return {
            ad_storage: value,
            ad_user_data: value,
            ad_personalization: value,
            analytics_storage: value,
        };
    }

    function storedChoice() {
        try {
            var stored = JSON.parse(w.localStorage.getItem(STORAGE_KEY) || 'null');
            var age = Date.now() - (stored && stored.at);

            if (stored && (stored.choice === 'granted' || stored.choice === 'denied') && age >= 0 && age < CHOICE_MAX_AGE_DAYS * DAY_MS) {
                return stored.choice;
            }
        } catch (error) {
            // Blocked or broken storage means no stored choice: the banner asks again.
        }

        return null;
    }

    // Sends the consent update and the state variable GTM triggers check.
    function apply(choice) {
        w.gtag('consent', 'update', signals(choice));
        w.dataLayer.push({ voltikka_consent_state: choice === 'granted' ? 'granted' : 'denied' });
    }

    var defaults = signals('denied');
    defaults.security_storage = 'granted';
    w.gtag('consent', 'default', defaults);
    w.gtag('set', 'ads_data_redaction', true);
    w.dataLayer.push({ voltikka_consent_state: 'denied' });

    var consent = {
        choice: storedChoice(),
        set: function (choice) {
            if (choice !== 'granted' && choice !== 'denied') {
                return;
            }

            consent.choice = choice;

            try {
                w.localStorage.setItem(STORAGE_KEY, JSON.stringify({ choice: choice, at: Date.now() }));
            } catch (error) {
                // The choice still applies to this page. Remove any older stored choice, so a
                // stale grant cannot come back on the next page; the banner then asks again.
                try {
                    w.localStorage.removeItem(STORAGE_KEY);
                } catch (removeError) {
                    // Storage is fully blocked, so nothing older can be read back either.
                }
            }

            apply(choice);
            w.dataLayer.push({ event: 'voltikka_consent', consent_choice: choice });
        },
    };

    if (consent.choice) {
        apply(consent.choice);
    }

    // Follow a choice stored by another tab, or a change made while this page sat in the
    // back/forward cache. A missing or expired choice falls back to denied. The banner listens
    // to `voltikka-consent-change` to show or hide itself; GTM gets no `voltikka_consent` event,
    // because the visitor made no choice on this page.
    function sync() {
        var choice = storedChoice();

        if (choice !== consent.choice) {
            consent.choice = choice;
            apply(choice);

            if (w.dispatchEvent && typeof w.CustomEvent === 'function') {
                w.dispatchEvent(new w.CustomEvent('voltikka-consent-change'));
            }
        }
    }

    if (w.addEventListener) {
        w.addEventListener('storage', function (event) {
            if (event.key === STORAGE_KEY || event.key === null) {
                sync();
            }
        });
        w.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                sync();
            }
        });
    }

    w.voltikkaConsent = consent;
})(window);
