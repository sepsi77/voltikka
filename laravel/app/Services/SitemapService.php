<?php

namespace App\Services;

use App\Livewire\PrivacyPolicy;
use App\Livewire\TermsOfService;
use App\Models\Company;
use App\Models\ElectricityContract;
use App\Models\Postcode;
use App\Services\Cms\CmsSitemap;
use App\Support\DefaultSupplyAreas;
use App\Support\MarketReviews;
use Carbon\Carbon;

class SitemapService
{
    // v6: stored with its CMS tree version (VOL-62); v5: /postinumerolotto (VOL-77); v4: the song page /vartti-kerrallaan (VOL-61). A new key keeps a sitemap cached before the deploy from being served.
    public const CACHE_KEY = 'sitemap_xml_v6';

    /**
     * Housing types for SEO pages.
     */
    protected array $housingTypes = [
        'omakotitalo',
        'kerrostalo',
        'rivitalo',
    ];

    /**
     * Energy sources for SEO pages.
     */
    protected array $energySources = [
        'tuulisahko',
        'aurinkosahko',
        'vihrea-sahko',
        'fossiiliton',
        'uusiutuva-sahko',
        'ydinvoima',
    ];

    /**
     * Contract durations for SEO pages.
     */
    protected array $contractDurations = [
        'maaraaikainen',
        'maaraaikainen-6-kk',
        'maaraaikainen-12-kk',
        'maaraaikainen-24-kk',
        'toistaiseksi',
    ];

    /**
     * Consumption levels for SEO pages.
     */
    protected array $consumptionLevels = [
        '2000-kwh',
        '5000-kwh',
        '10000-kwh',
        '18000-kwh',
        '20000-kwh',
    ];

    /**
     * Pricing types for SEO pages.
     */
    protected array $pricingTypes = [
        'porssisahko',
        'kiintea-hinta',
        'kvartaalisahko',
        'aikasahko',
        'kausisahko',
        'joustosahko',
        'yleissahko',
        'kulutusvaikutus',
    ];

    /**
     * Get all URLs for the sitemap.
     */
    public function getAllUrls(): array
    {
        return array_merge(
            $this->getMainPageUrls(),
            $this->getMarketReviewUrls(),
            app(CmsSitemap::class)->urls(),
            $this->getPricingTypeUrls(),
            $this->getHousingTypeUrls(),
            $this->getEnergySourceUrls(),
            $this->getContractDurationUrls(),
            $this->getConsumptionLevelUrls(),
            $this->getOfferUrls(),
            $this->getContractUrls(),
            $this->getCompanyUrls(),
            $this->getCityUrls()
        );
    }

    /**
     * Get main page URLs with priority and changefreq.
     */
    public function getMainPageUrls(): array
    {
        $baseUrl = config('app.url');
        $today = Carbon::today()->toDateString();

        return [
            [
                'loc' => $baseUrl,
                'lastmod' => $today,
                'changefreq' => 'daily',
                'priority' => 1.0,
            ],
            [
                'loc' => $baseUrl.'/spot-price',
                'lastmod' => $today,
                'changefreq' => 'hourly',
                'priority' => 0.9,
            ],
            [
                'loc' => $baseUrl.'/sahkosopimus/paikkakunnat',
                'lastmod' => $today,
                'changefreq' => 'weekly',
                'priority' => 0.7,
            ],
            [
                'loc' => $baseUrl.'/sahkosopimus/laskuri',
                'lastmod' => $today,
                'changefreq' => 'monthly',
                'priority' => 0.6,
            ],
            [
                'loc' => $baseUrl.'/maksatko-liikaa',
                'lastmod' => $today,
                'changefreq' => 'monthly',
                'priority' => 0.7,
            ],
            [
                // Default supply by network area (VOL-77): frozen data, so lastmod is the data's latest
                // check date, not the generation day.
                'loc' => $baseUrl.'/postinumerolotto',
                'lastmod' => app(DefaultSupplyAreas::class)->lastCheckedOn() ?? $today,
                'changefreq' => 'monthly',
                'priority' => 0.8,
            ],
            [
                'loc' => $baseUrl.'/sahkosopimus',
                'lastmod' => $today,
                'changefreq' => 'daily',
                'priority' => 0.95,
            ],
            [
                'loc' => $baseUrl.'/sahkosopimus/halvin-sahkosopimus',
                'lastmod' => $today,
                'changefreq' => 'daily',
                'priority' => 0.9,
            ],
            [
                'loc' => $baseUrl.'/sahkosopimus/tilastot',
                'lastmod' => $today,
                'changefreq' => 'daily',
                'priority' => 0.85,
            ],
            [
                'loc' => $baseUrl.'/sahkosopimus/sahkoyhtiot',
                'lastmod' => $today,
                'changefreq' => 'weekly',
                'priority' => 0.85,
            ],
            [
                'loc' => $baseUrl.'/sahkosopimus/yritykselle',
                'lastmod' => $today,
                'changefreq' => 'weekly',
                'priority' => 0.8,
            ],
            [
                'loc' => $baseUrl.'/aurinkopaneelit/laskuri',
                'lastmod' => $today,
                'changefreq' => 'monthly',
                'priority' => 0.7,
            ],
            [
                'loc' => $baseUrl.'/lampopumput/laskuri',
                'lastmod' => $today,
                'changefreq' => 'monthly',
                'priority' => 0.7,
            ],
            [
                // Song page of the music video (VOL-61); its content changes rarely.
                'loc' => $baseUrl.'/vartti-kerrallaan',
                'lastmod' => '2026-12-07',
                'changefreq' => 'yearly',
                'priority' => 0.5,
            ],
            [
                'loc' => $baseUrl.'/tietoa',
                'lastmod' => $today,
                'changefreq' => 'monthly',
                'priority' => 0.5,
            ],
            [
                // Static legal page: lastmod must reflect the real content date, not the
                // daily sitemap regeneration, so it stays accurate between policy edits.
                'loc' => $baseUrl.'/tietosuoja',
                'lastmod' => PrivacyPolicy::LAST_UPDATED,
                'changefreq' => 'yearly',
                'priority' => 0.3,
            ],
            [
                'loc' => $baseUrl.'/kayttoehdot',
                'lastmod' => TermsOfService::LAST_UPDATED,
                'changefreq' => 'yearly',
                'priority' => 0.3,
            ],
        ];
    }

    /**
     * Published monthly market reviews: the stable latest-review URL and every dated review
     * (both are self-canonical). Drafts are never listed, even when show_drafts is on.
     */
    public function getMarketReviewUrls(): array
    {
        $published = MarketReviews::published();
        if ($published === []) {
            return [];
        }

        $baseUrl = config('app.url');
        $urls = [[
            'loc' => $baseUrl.'/markkinakatsaus',
            'lastmod' => reset($published)['published_on'],
            'changefreq' => 'monthly',
            'priority' => 0.8,
        ]];
        foreach ($published as $month => $review) {
            $urls[] = [
                'loc' => $baseUrl.'/markkinakatsaus/'.$month,
                'lastmod' => $review['published_on'],
                'changefreq' => 'yearly',
                'priority' => 0.6,
            ];
        }

        return $urls;
    }

    /**
     * Get pricing type SEO page URLs.
     */
    public function getPricingTypeUrls(): array
    {
        $baseUrl = config('app.url');
        $today = Carbon::today()->toDateString();

        return array_map(function ($type) use ($baseUrl, $today) {
            return [
                'loc' => $baseUrl.'/sahkosopimus/'.$type,
                'lastmod' => $today,
                'changefreq' => 'daily',
                'priority' => 0.9,
            ];
        }, $this->pricingTypes);
    }

    /**
     * Get housing type SEO page URLs.
     */
    public function getHousingTypeUrls(): array
    {
        $baseUrl = config('app.url');
        $today = Carbon::today()->toDateString();

        return array_map(function ($type) use ($baseUrl, $today) {
            return [
                'loc' => $baseUrl.'/sahkosopimus/'.$type,
                'lastmod' => $today,
                'changefreq' => 'weekly',
                'priority' => 0.8,
            ];
        }, $this->housingTypes);
    }

    /**
     * Get energy source SEO page URLs.
     */
    public function getEnergySourceUrls(): array
    {
        $baseUrl = config('app.url');
        $today = Carbon::today()->toDateString();

        return array_map(function ($source) use ($baseUrl, $today) {
            return [
                'loc' => $baseUrl.'/sahkosopimus/'.$source,
                'lastmod' => $today,
                'changefreq' => 'weekly',
                'priority' => 0.8,
            ];
        }, $this->energySources);
    }

    /**
     * Get contract duration SEO page URLs.
     */
    public function getContractDurationUrls(): array
    {
        $baseUrl = config('app.url');
        $today = Carbon::today()->toDateString();

        return array_map(function ($duration) use ($baseUrl, $today) {
            return [
                'loc' => $baseUrl.'/sahkosopimus/'.$duration,
                'lastmod' => $today,
                'changefreq' => 'daily',
                'priority' => 0.85,
            ];
        }, $this->contractDurations);
    }

    /**
     * Get consumption level SEO page URLs.
     */
    public function getConsumptionLevelUrls(): array
    {
        $baseUrl = config('app.url');
        $today = Carbon::today()->toDateString();

        return array_map(function ($level) use ($baseUrl, $today) {
            return [
                'loc' => $baseUrl.'/sahkosopimus/kulutus/'.$level,
                'lastmod' => $today,
                'changefreq' => 'weekly',
                'priority' => 0.8,
            ];
        }, $this->consumptionLevels);
    }

    /**
     * Get offer/promotion SEO page URLs.
     */
    public function getOfferUrls(): array
    {
        $baseUrl = config('app.url');
        $today = Carbon::today()->toDateString();

        return [
            [
                'loc' => $baseUrl.'/sahkosopimus/sahkotarjous',
                'lastmod' => $today,
                'changefreq' => 'daily',
                'priority' => 0.85,
            ],
        ];
    }

    /**
     * Get individual contract page URLs.
     */
    public function getContractUrls(): array
    {
        $baseUrl = config('app.url');
        $today = Carbon::today()->toDateString();

        $contracts = ElectricityContract::query()
            ->whereHas('activeContract')
            ->select('id')
            ->pluck('id')
            ->toArray();

        return array_map(function ($contractId) use ($baseUrl, $today) {
            return [
                'loc' => $baseUrl.'/sahkosopimus/sopimus/'.$contractId,
                'lastmod' => $today,
                'changefreq' => 'weekly',
                'priority' => 0.7,
            ];
        }, $contracts);
    }

    /**
     * Get company page URLs.
     */
    public function getCompanyUrls(): array
    {
        $baseUrl = config('app.url');
        $today = Carbon::today()->toDateString();

        $companies = Company::select('name_slug')
            ->whereNotNull('name_slug')
            ->pluck('name_slug')
            ->filter()
            ->values()
            ->toArray();

        return array_map(function ($slug) use ($baseUrl, $today) {
            return [
                'loc' => $baseUrl.'/sahkosopimus/sahkoyhtiot/'.$slug,
                'lastmod' => $today,
                'changefreq' => 'weekly',
                'priority' => 0.7,
            ];
        }, $companies);
    }

    /**
     * Get city SEO page URLs based on municipalities in database.
     * Uses the unified /sahkosopimus/paikkakunnat/{slug} URL pattern.
     */
    public function getCityUrls(): array
    {
        $baseUrl = config('app.url');
        $today = Carbon::today()->toDateString();

        // Get unique municipalities from postcodes
        $cities = Postcode::select('municipal_name_fi_slug')
            ->whereNotNull('municipal_name_fi_slug')
            ->distinct()
            ->pluck('municipal_name_fi_slug')
            ->filter()
            ->values()
            ->toArray();

        return array_map(function ($citySlug) use ($baseUrl, $today) {
            return [
                'loc' => $baseUrl.'/sahkosopimus/paikkakunnat/'.$citySlug,
                'lastmod' => $today,
                'changefreq' => 'weekly',
                'priority' => 0.6,
            ];
        }, $cities);
    }

    /**
     * Generate XML sitemap content.
     */
    public function generateXml(): string
    {
        $urls = $this->getAllUrls();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as $url) {
            $xml .= '  <url>'."\n";
            $xml .= '    <loc>'.htmlspecialchars($url['loc'], ENT_XML1, 'UTF-8').'</loc>'."\n";
            $xml .= '    <lastmod>'.$url['lastmod'].'</lastmod>'."\n";
            $xml .= '    <changefreq>'.$url['changefreq'].'</changefreq>'."\n";
            $xml .= '    <priority>'.number_format($url['priority'], 1, '.', '').'</priority>'."\n";
            $xml .= '  </url>'."\n";
        }

        $xml .= '</urlset>';

        return $xml;
    }

    /**
     * Save sitemap to public directory.
     */
    public function saveToFile(?string $path = null): string
    {
        $path = $path ?? public_path('sitemap.xml');
        $xml = $this->generateXml();

        file_put_contents($path, $xml);

        return $path;
    }

    /**
     * Get total URL count.
     */
    public function getUrlCount(): int
    {
        return count($this->getAllUrls());
    }
}
