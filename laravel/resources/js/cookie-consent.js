// Cookie banner UI (x-site.consent-banner). The consent logic itself is in consent-default.js,
// which the layout inlines before GTM and which defines window.voltikkaConsent. The banner is
// rendered hidden for every visitor, so cached HTML stays shared; this module shows it only
// when the visitor has no valid stored choice, or when an "Evästeasetukset" button opens it.
//
// While the banner is open, --vk-consent-height on <html> holds its height. redesign-shell.css
// uses it to keep the end of the page, focused elements and the contract-detail sticky bar
// out from under the fixed banner.
export function createCookieConsent({ windowObject }) {
    const documentObject = windowObject.document;
    const root = documentObject.documentElement;
    let opener = null;
    let resizeObserver = null;

    function banner() {
        return documentObject.querySelector('[data-consent-banner]');
    }

    function reserveSpace(element) {
        root.style.setProperty('--vk-consent-height', `${element.offsetHeight}px`);
    }

    function show() {
        const element = banner();

        if (!element) {
            return null;
        }

        element.hidden = false;
        reserveSpace(element);

        if (!resizeObserver && windowObject.ResizeObserver) {
            resizeObserver = new windowObject.ResizeObserver(() => reserveSpace(element));
        }

        resizeObserver?.observe(element);

        return element;
    }

    function hide() {
        const element = banner();

        if (element) {
            element.hidden = true;
            resizeObserver?.unobserve(element);
        }

        root.style.removeProperty('--vk-consent-height');
    }

    function onClick(event) {
        const consent = windowObject.voltikkaConsent;
        const target = event.target instanceof windowObject.Element ? event.target : null;
        const choiceButton = target?.closest('[data-consent-choice]');

        if (choiceButton && consent) {
            consent.set(choiceButton.dataset.consentChoice);
            hide();
            // Keyboard focus goes back to the button that reopened the banner, if any.
            opener?.focus();
            opener = null;

            return;
        }

        const openButton = target?.closest('[data-consent-open]');

        if (openButton) {
            opener = openButton;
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
            // A choice made in another tab, or cleared there: the first-visit prompt follows it.
            // A banner the visitor opened from Evästeasetukset stays open until they choose.
            windowObject.addEventListener('voltikka-consent-change', () => {
                if (!consent.choice) {
                    show();
                } else if (!opener) {
                    hide();
                }
            });

            if (!consent.choice) {
                show();
            }
        },
    };
}
