{{--
    Cookie banner (VOL-76). Rendered hidden for every visitor so shared cached HTML stays the same;
    resources/js/cookie-consent.js shows it when there is no stored choice. The two choices have
    equal weight on purpose: rejecting must be as easy as accepting. The layout renders it only
    when a GTM container is configured. See app/Services/Analytics/AGENTS.md ("Cookie consent").
--}}
<section data-consent-banner hidden class="vk-consent" aria-labelledby="vk-consent-title">
    <div class="vk-consent-body">
        <h2 id="vk-consent-title" class="vk-consent-title">Saako Voltikka käyttää evästeitä?</h2>
        <p class="vk-consent-text">
            Jos hyväksyt, Google Analytics mittaa sivuston käyttöä ja Google Ads Voltikan omien mainosten tuloksia.
            Google voi silloin myös näyttää Voltikan mainoksia sivustolla käyneille. Sivusto toimii samoin kummallakin
            valinnalla, ja valintaa voi muuttaa sivun alareunan Evästeasetukset-painikkeesta.
            <a href="/tietosuoja#evasteet" class="vk-consent-link vk-focus">Lue lisää</a>
        </p>
    </div>
    <div class="vk-consent-actions">
        <button type="button" data-consent-choice="granted" class="vk-consent-button vk-focus">Hyväksy</button>
        <button type="button" data-consent-choice="denied" class="vk-consent-button vk-focus">Hylkää</button>
    </div>
</section>
