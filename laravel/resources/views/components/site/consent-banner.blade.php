{{--
    Cookie banner (VOL-76). Rendered hidden for every visitor so shared cached HTML stays the same;
    resources/js/cookie-consent.js shows it when there is no stored choice and hides it after 20 s
    without one; consent is granted until the visitor chooses Hylkää (user decision 2026-12-11).
    The two choices have equal weight on purpose: rejecting must be as easy as accepting. The layout renders it only
    when a GTM container is configured. See app/Services/Analytics/AGENTS.md ("Cookie consent").
--}}
<section data-consent-banner hidden class="vk-consent" aria-labelledby="vk-consent-title">
    <div class="vk-consent-body">
        <h2 id="vk-consent-title" class="vk-consent-title">Voltikka käyttää evästeitä</h2>
        <p class="vk-consent-text">
            Evästeillä mitataan Voltikan mainonnan tuloksia ja kohdennetaan Voltikan mainoksia sivustolla käyneille.
            Jos et halua tätä, valitse Hylkää. Sivusto toimii samoin kummallakin valinnalla, ja valintaa voi muuttaa
            sivun alareunan Evästeasetukset-painikkeesta.
            <a href="/tietosuoja#evasteet" class="vk-consent-link vk-focus">Lue lisää</a>
        </p>
    </div>
    <div class="vk-consent-actions">
        <button type="button" data-consent-choice="granted" class="vk-consent-button vk-focus">Hyväksy</button>
        <button type="button" data-consent-choice="denied" class="vk-consent-button vk-focus">Hylkää</button>
    </div>
</section>
