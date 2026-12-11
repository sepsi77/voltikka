// Cookie banner UI (x-site.consent-banner). The consent logic itself is in consent-default.js,
// which the layout inlines before GTM and which defines window.voltikkaConsent. The banner is
// rendered hidden for every visitor, so cached HTML stays shared; this module shows it only
// when the visitor has no valid stored choice, or when an "Evästeasetukset" button opens it.
export function createCookieConsent({ windowObject }) {
    const documentObject = windowObject.document;

    function banner() {
        return documentObject.querySelector('[data-consent-banner]');
    }

    function show() {
        const element = banner();

        if (element) {
            element.hidden = false;
        }

        return element;
    }

    function onClick(event) {
        const consent = windowObject.voltikkaConsent;
        const target = event.target instanceof windowObject.Element ? event.target : null;
        const choiceButton = target?.closest('[data-consent-choice]');

        if (choiceButton && consent) {
            consent.set(choiceButton.dataset.consentChoice);

            const element = banner();

            if (element) {
                element.hidden = true;
            }

            return;
        }

        if (target?.closest('[data-consent-open]')) {
            show()?.querySelector('[data-consent-choice]')?.focus();
        }
    }

    return {
        start() {
            const consent = windowObject.voltikkaConsent;

            if (!consent) {
                return;
            }

            documentObject.addEventListener('click', onClick);

            if (!consent.choice) {
                show();
            }
        },
    };
}
