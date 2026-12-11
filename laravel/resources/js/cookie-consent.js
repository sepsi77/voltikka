// Cookie banner UI (x-site.consent-banner). The consent logic itself is in consent-default.js,
// which the layout inlines before GTM and which defines window.voltikkaConsent. The banner is
// rendered hidden for every visitor, so cached HTML stays shared; this module shows it only
// when the visitor has no valid stored choice, or when an "Evästeasetukset" button opens it.
//
// A banner shown on its own hides itself after AUTO_HIDE_MS without a choice and stays hidden for
// the rest of the browser session (sessionStorage), so it asks again on a later visit. The
// granted default then stays in force (user decision 2026-12-11). It does not hide while the
// pointer is over it or focus is inside it, and a banner opened from Evästeasetukset never
// hides on its own. A page restored from the back/forward cache follows the session flag.
//
// While the banner is open, --vk-consent-height on <html> holds its height. redesign-shell.css
// uses it to keep the end of the page, focused elements and the contract-detail sticky bar
// out from under the fixed banner.
const AUTO_HIDE_MS = 20000;
const AUTO_HIDE_RETRY_MS = 5000;
const SESSION_KEY = 'voltikka_consent_banner_hidden';

export function createCookieConsent({ windowObject, autoHideMs = AUTO_HIDE_MS }) {
    const documentObject = windowObject.document;
    const root = documentObject.documentElement;
    let opener = null;
    let resizeObserver = null;
    let autoHideTimer = null;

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

    function hiddenThisSession() {
        try {
            return windowObject.sessionStorage.getItem(SESSION_KEY) === '1';
        } catch {
            return false;
        }
    }

    function cancelAutoHide() {
        windowObject.clearTimeout(autoHideTimer);
        autoHideTimer = null;
    }

    function autoHide() {
        const element = banner();

        if (!element || element.hidden || opener) {
            autoHideTimer = null;

            return;
        }

        if (element.matches(':hover') || element.contains(documentObject.activeElement)) {
            autoHideTimer = windowObject.setTimeout(autoHide, AUTO_HIDE_RETRY_MS);

            return;
        }

        autoHideTimer = null;
        hide();

        try {
            windowObject.sessionStorage.setItem(SESSION_KEY, '1');
        } catch {
            // Without session storage the banner shows again on the next page.
        }
    }

    // The first-visit prompt: shown on its own, so it hides itself after a while.
    function prompt() {
        if (hiddenThisSession() || !show()) {
            return;
        }

        cancelAutoHide();
        autoHideTimer = windowObject.setTimeout(autoHide, autoHideMs);
    }

    function onClick(event) {
        const consent = windowObject.voltikkaConsent;
        const target = event.target instanceof windowObject.Element ? event.target : null;
        const choiceButton = target?.closest('[data-consent-choice]');

        if (choiceButton && consent) {
            cancelAutoHide();
            consent.set(choiceButton.dataset.consentChoice);
            hide();
            // Keyboard focus goes back to the button that reopened the banner, if any.
            opener?.focus();
            opener = null;

            return;
        }

        const openButton = target?.closest('[data-consent-open]');

        if (openButton) {
            cancelAutoHide();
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
                if (opener) {
                    return;
                }

                if (consent.choice) {
                    cancelAutoHide();
                    hide();
                } else {
                    prompt();
                }
            });

            // A page restored from the back/forward cache keeps its old DOM. If the banner hid
            // itself on a later page of this session, hide this restored copy too.
            windowObject.addEventListener('pageshow', (event) => {
                if (event.persisted && !opener && hiddenThisSession()) {
                    cancelAutoHide();
                    hide();
                }
            });

            if (!consent.choice) {
                prompt();
            }
        },
    };
}
