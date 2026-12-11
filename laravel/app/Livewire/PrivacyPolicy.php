<?php

namespace App\Livewire;

use App\Support\Season;
use Illuminate\Support\Carbon;
use Livewire\Component;

/**
 * /tietosuoja — privacy & cookie statement.
 *
 * The public site has no user registration, contact form, or purchase processing.
 * Analytics uses cookieless Plausible (loaded through Google Tag Manager) and first-party seller-link events without visitor
 * or session IDs. Google Ads sets cookies unless the visitor rejects them (granted default, user decision 2026-12-11; VOL-76, x-site.consent-banner). Ordinary server and error logs can also exist.
 *
 * Section #toimittajat (VOL-58) covers the journalist data in press-db and the outreach email;
 * its facts come from press-db/README.md and press-db/AGENTS.md. Keep it in step with them.
 *
 * Contact email reuses AboutPage::CONTACT_EMAIL via the click-to-reveal <x-obfuscated-email>
 * so the address is not harvested from the HTML source.
 */
class PrivacyPolicy extends Component
{
    /**
     * Content last-updated date (ISO). Single source of truth for both the on-page
     * "Päivitetty viimeksi" stamp and the sitemap <lastmod>. Bump only when the policy
     * text actually changes — not on every deploy.
     */
    public const LAST_UPDATED = '2026-12-11';

    public function render()
    {
        return view('livewire.privacy-policy', [
            'lastUpdated' => Carbon::parse(self::LAST_UPDATED)->format('j.n.Y'),
        ])->layout('layouts.app', [
            // Painted hero: the top bar sits over it in the same tone (outside any cache).
            'heroTone' => Season::heroTone('legal-hero'),
            'title' => 'Tietosuoja ja evästeet | Voltikka',
            'metaDescription' => 'Miten Voltikka käsittelee kävijätietoja ja evästeitä. Plausible toimii ilman evästeitä, ja Google Adsin evästeet voi hylätä.',
            'canonical' => config('app.url').'/tietosuoja',
        ]);
    }
}
