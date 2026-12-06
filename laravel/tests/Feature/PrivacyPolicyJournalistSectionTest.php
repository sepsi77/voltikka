<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /tietosuoja#toimittajat (VOL-58): the opt-out line of every outreach email links to this anchor.
 */
class PrivacyPolicyJournalistSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_policy_renders_the_journalist_section_and_its_toc_link(): void
    {
        $response = $this->get('/tietosuoja')->assertOk();

        $response->assertSee('id="toimittajat"', false);
        $response->assertSee('href="#toimittajat"', false);
        $response->assertSee('Toimittajien tiedot');
        $response->assertSee('oikeutettu etu');
        $response->assertSee('Bouncer');
        $response->assertSee('Google Workspace');
        $response->assertSee('DataForSEO');
        $response->assertSee('Firecrawl');
        $response->assertSee('Task Buddy');
        $response->assertDontSee('Voltikkan');
        $response->assertSee('”ei kiitos”', false);
    }
}
