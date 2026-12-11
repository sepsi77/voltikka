<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleTagManagerLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_loads_the_configured_container_and_no_direct_plausible_script(): void
    {
        config()->set('services.google_tag_manager.container_id', 'GTM-TEST123');

        $html = $this->get('/tietosuoja')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'https://www.googletagmanager.com/gtm.js?id='));
        $this->assertStringContainsString("(window,document,'script','dataLayer','GTM-TEST123')", $html);
        $this->assertStringNotContainsString('plausible.io/js/', $html);
        $this->assertStringNotContainsString('plausible.init', $html);
    }

    public function test_layout_has_no_container_script_without_an_id(): void
    {
        config()->set('services.google_tag_manager.container_id', null);

        $html = $this->get('/tietosuoja')->assertOk()->getContent();

        $this->assertStringNotContainsString('googletagmanager.com', $html);
    }

    public function test_consent_defaults_run_before_the_container_loads(): void
    {
        config()->set('services.google_tag_manager.container_id', 'GTM-TEST123');

        $html = $this->get('/tietosuoja')->assertOk()->getContent();

        $consentDefault = strpos($html, "gtag('consent', 'default'");
        $containerSnippet = strpos($html, 'https://www.googletagmanager.com/gtm.js?id=');

        $this->assertNotFalse($consentDefault);
        $this->assertNotFalse($containerSnippet);
        $this->assertLessThan($containerSnippet, $consentDefault);
        $this->assertSame(1, substr_count($html, "gtag('consent', 'default'"));
    }

    public function test_banner_is_rendered_hidden_with_two_equal_choices_and_reopen_buttons(): void
    {
        config()->set('services.google_tag_manager.container_id', 'GTM-TEST123');

        $html = $this->get('/tietosuoja')->assertOk()->getContent();

        // Hidden in the shared HTML; resources/js/cookie-consent.js shows it when no choice is stored.
        $this->assertMatchesRegularExpression('/<section data-consent-banner hidden class="vk-consent"/', $html);
        $this->assertMatchesRegularExpression('/data-consent-choice="granted" class="vk-consent-button vk-focus">Hyväksy</', $html);
        $this->assertMatchesRegularExpression('/data-consent-choice="denied" class="vk-consent-button vk-focus">Hylkää</', $html);
        // Footer and the privacy page both reopen the banner.
        $this->assertSame(2, substr_count($html, 'data-consent-open'));
    }

    public function test_no_consent_script_or_banner_without_a_container(): void
    {
        config()->set('services.google_tag_manager.container_id', null);

        $html = $this->get('/tietosuoja')->assertOk()->getContent();

        $this->assertStringNotContainsString("gtag('consent'", $html);
        $this->assertStringNotContainsString('data-consent-banner', $html);
        $this->assertStringNotContainsString('data-consent-open', $html);
    }

    public function test_privacy_policy_names_google_tag_manager(): void
    {
        $this->get('/tietosuoja')
            ->assertOk()
            ->assertSee('Googlen Tag Manager -työkalun avulla');
    }
}
