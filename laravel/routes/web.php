<?php

use App\Http\Controllers\Cms\ContentPageController;
use App\Http\Controllers\Cms\MediaController;
use App\Http\Controllers\ContractPriceStatisticsCsvController;
use App\Http\Controllers\DefaultSupplyController;
use App\Http\Controllers\DefaultSupplyCsvController;
use App\Http\Controllers\MarketReviewCsvController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SpotPriceCsvController;
use App\Livewire\AboutPage;
use App\Livewire\CheapestContracts;
use App\Livewire\CompanyDetail;
use App\Livewire\CompanyList;
use App\Livewire\ConsumptionCalculator;
use App\Livewire\ContractDetail;
use App\Livewire\ContractPriceStatistics;
use App\Livewire\FixedContractPriceForecast;
use App\Livewire\HomePage;
use App\Livewire\LocationsList;
use App\Livewire\MarketReview;
use App\Livewire\PrivacyPolicy;
use App\Livewire\SahkosopimusIndex;
use App\Livewire\SeoContractsList;
use App\Livewire\SolarCalculator;
use App\Livewire\SpotPrice;
use App\Livewire\TermsOfService;
use App\Livewire\VarttiKerrallaanPage;
use App\Models\Municipality;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Main pages (keep at root level)
Route::get('/', HomePage::class);
Route::get('/tietoa', AboutPage::class)->name('about');
Route::get('/tietosuoja', PrivacyPolicy::class)->name('privacy');
Route::get('/kayttoehdot', TermsOfService::class)->name('terms');

// Pictures of the CMS media library, only while published content uses them
Route::get('/media/{asset}/{file}', MediaController::class)
    ->where(['asset' => '[a-z0-9-]+', 'file' => '[a-z0-9]+\.(?:webp|jpg)'])
    ->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('cms.media');

Route::get('/spot-price', SpotPrice::class)
    ->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('spot-price');
Route::get('/spot-price.csv', SpotPriceCsvController::class)
    ->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('spot-price.csv');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// =============================================================================
// All electricity contract related pages under /sahkosopimus/
// =============================================================================

// Calculator
Route::get('/sahkosopimus/laskuri', ConsumptionCalculator::class)->name('calculator');

// "Am I paying too much?" — bill-anchored contract comparison
Route::get('/maksatko-liikaa', \App\Livewire\BillComparison::class)->name('bill.comparison');

// Solar panel section
Route::get('/aurinkopaneelit/laskuri', SolarCalculator::class)->name('solar.calculator');
Route::redirect('/aurinkopaneelit', '/aurinkopaneelit/laskuri', 302);

// Heat pump section
Route::get('/lampopumput/laskuri', \App\Livewire\HeatPumpCalculator::class)->name('heatpump.calculator');
Route::redirect('/lampopumput', '/lampopumput/laskuri', 302);

// Contract detail
Route::get('/sahkosopimus/sopimus/{contractId}', ContractDetail::class)
    ->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('contract.detail');

// Old company detail URL - redirect to new location
// (Route added in redirects section below)

$publicListingWithoutMiddleware = [
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
];

Route::withoutMiddleware($publicListingWithoutMiddleware)
    ->group(function () {
        // Location pages
        // Municipality browser (no param) - lists all municipalities for browsing
        Route::get('/sahkosopimus/paikkakunnat', LocationsList::class)->name('locations');

        // City pages with local flavor - individual city contract listings
        Route::get('/sahkosopimus/paikkakunnat/{location}', SeoContractsList::class)
            ->name('seo.city')
            ->where('location', '[a-z0-9-]+');

        // SEO Housing Type Routes
        Route::get('/sahkosopimus/omakotitalo', SeoContractsList::class)
            ->name('seo.housing.omakotitalo')
            ->defaults('housingType', 'omakotitalo');
        Route::get('/sahkosopimus/kerrostalo', SeoContractsList::class)
            ->name('seo.housing.kerrostalo')
            ->defaults('housingType', 'kerrostalo');
        Route::get('/sahkosopimus/rivitalo', SeoContractsList::class)
            ->name('seo.housing.rivitalo')
            ->defaults('housingType', 'rivitalo');

        // SEO Energy Source Routes
        Route::get('/sahkosopimus/tuulisahko', SeoContractsList::class)
            ->name('seo.energy.tuulisahko')
            ->defaults('energySource', 'tuulisahko');
        Route::get('/sahkosopimus/aurinkosahko', SeoContractsList::class)
            ->name('seo.energy.aurinkosahko')
            ->defaults('energySource', 'aurinkosahko');
        Route::get('/sahkosopimus/vihrea-sahko', SeoContractsList::class)
            ->name('seo.energy.vihrea-sahko')
            ->defaults('energySource', 'vihrea-sahko');

        // SEO Pricing Type Routes
        Route::get('/sahkosopimus/porssisahko', SeoContractsList::class)
            ->name('seo.pricing.porssisahko')
            ->defaults('pricingType', 'Spot');
        Route::get('/sahkosopimus/kiintea-hinta', SeoContractsList::class)
            ->name('seo.pricing.kiintea-hinta')
            ->defaults('pricingType', 'FixedPrice');
        Route::get('/sahkosopimus/kvartaalisahko', SeoContractsList::class)
            ->name('seo.pricing.kvartaalisahko')
            ->defaults('pricingType', 'Quarterly');
        Route::get('/sahkosopimus/aikasahko', SeoContractsList::class)
            ->name('seo.pricing.aikasahko')
            ->defaults('pricingType', 'TimeOfUse');
        Route::get('/sahkosopimus/kausisahko', SeoContractsList::class)
            ->name('seo.pricing.kausisahko')
            ->defaults('pricingType', 'Seasonal');
        Route::get('/sahkosopimus/joustosahko', SeoContractsList::class)
            ->name('seo.pricing.joustosahko')
            ->defaults('pricingType', 'Hybrid');
        Route::get('/sahkosopimus/yleissahko', SeoContractsList::class)
            ->name('seo.pricing.yleissahko')
            ->defaults('pricingType', 'GeneralElectricity');
        Route::get('/sahkosopimus/kulutusvaikutus', SeoContractsList::class)
            ->name('seo.pricing.kulutusvaikutus')
            ->defaults('pricingType', 'ConsumptionEffect');

        // Price statistics page (must come BEFORE city catch-all)
        Route::get('/sahkosopimus/tilastot', ContractPriceStatistics::class)
            ->name('contract.price-statistics');

        // CSV download for the statistics page (CC BY 4.0)
        Route::get('/sahkosopimus/tilastot.csv', ContractPriceStatisticsCsvController::class)
            ->name('contract.price-statistics.csv');

        // Fixed-term contract price forecast page (must come BEFORE city catch-all)
        Route::get('/sahkosopimus/sahkon-hintaennuste', FixedContractPriceForecast::class)
            ->name('contract.price-forecast');

        // Cheapest contracts page (must come BEFORE city catch-all)
        Route::get('/sahkosopimus/halvin-sahkosopimus', CheapestContracts::class)
            ->name('cheapest.contracts');

        // Company contracts page (must come BEFORE city catch-all)
        Route::get('/sahkosopimus/yritykselle', SeoContractsList::class)
            ->name('company.contracts')
            ->defaults('targetGroup', 'Company');

        // SEO Contract Duration Routes
        Route::get('/sahkosopimus/maaraaikainen-6-kk', SeoContractsList::class)
            ->name('seo.duration.maaraaikainen-6-kk')
            ->defaults('contractDuration', 'FixedTerm')
            ->defaults('fixedTimeRange', 'Fixed6');
        Route::get('/sahkosopimus/maaraaikainen-12-kk', SeoContractsList::class)
            ->name('seo.duration.maaraaikainen-12-kk')
            ->defaults('contractDuration', 'FixedTerm')
            ->defaults('fixedTimeRange', 'Fixed12');
        Route::get('/sahkosopimus/maaraaikainen-24-kk', SeoContractsList::class)
            ->name('seo.duration.maaraaikainen-24-kk')
            ->defaults('contractDuration', 'FixedTerm')
            ->defaults('fixedTimeRange', 'Fixed24');
        Route::get('/sahkosopimus/maaraaikainen', SeoContractsList::class)
            ->name('seo.duration.maaraaikainen')
            ->defaults('contractDuration', 'FixedTerm');
        Route::get('/sahkosopimus/toistaiseksi', SeoContractsList::class)
            ->name('seo.duration.toistaiseksi')
            ->defaults('contractDuration', 'OpenEnded');

        // SEO Energy Source Routes (additional)
        Route::get('/sahkosopimus/fossiiliton', SeoContractsList::class)
            ->name('seo.energy.fossiiliton')
            ->defaults('energySource', 'fossiiliton');
        Route::get('/sahkosopimus/uusiutuva-sahko', SeoContractsList::class)
            ->name('seo.energy.uusiutuva-sahko')
            ->defaults('energySource', 'uusiutuva-sahko');
        Route::get('/sahkosopimus/ydinvoima', SeoContractsList::class)
            ->name('seo.energy.ydinvoima')
            ->defaults('energySource', 'ydinvoima');

        // SEO Consumption Level Routes
        Route::get('/sahkosopimus/kulutus/2000-kwh', SeoContractsList::class)
            ->name('seo.consumption.2000')
            ->defaults('consumptionLevel', '2000');
        Route::get('/sahkosopimus/kulutus/5000-kwh', SeoContractsList::class)
            ->name('seo.consumption.5000')
            ->defaults('consumptionLevel', '5000');
        Route::get('/sahkosopimus/kulutus/10000-kwh', SeoContractsList::class)
            ->name('seo.consumption.10000')
            ->defaults('consumptionLevel', '10000');
        Route::get('/sahkosopimus/kulutus/18000-kwh', SeoContractsList::class)
            ->name('seo.consumption.18000')
            ->defaults('consumptionLevel', '18000');
        Route::get('/sahkosopimus/kulutus/20000-kwh', SeoContractsList::class)
            ->name('seo.consumption.20000')
            ->defaults('consumptionLevel', '20000');

        // SEO Promotion/Offer Route (must come BEFORE city catch-all)
        Route::get('/sahkosopimus/sahkotarjous', SeoContractsList::class)
            ->name('seo.offer.sahkotarjous')
            ->defaults('offerType', 'promotion');

        // Company list page (all companies)
        Route::get('/sahkosopimus/sahkoyhtiot', CompanyList::class)
            ->name('companies.list');
    });

// Company detail page (canonical URL)
Route::get('/sahkosopimus/sahkoyhtiot/{companySlug}', CompanyDetail::class)
    ->name('company.detail');

// SEO Article: Kannattaako pörssisähkö
Route::get('/sahkosopimus/kannattaako-porssisahko', \App\Livewire\ArticleSpotElectricity::class)
    ->name('article.spot-electricity');

// SEO Article: Kannattaako määräaikainen sähkösopimus
Route::get('/sahkosopimus/kannattaako-maaraaikainen', \App\Livewire\ArticleFixedTermContract::class)
    ->name('article.fixed-term-contract');

// Song page of the music video "Vartti kerrallaan" (VOL-61). Root-level URL is temporary
// (user, 2026-12-07); a shared article path comes with content management (VOL-62).
Route::get(VarttiKerrallaanPage::URL_PATH, VarttiKerrallaanPage::class)
    ->name('song.vartti-kerrallaan');

// Monthly market review: the stable URL shows the latest review, and each review has its own
// URL. Both are self-canonical (config/market_reviews.php, App\Support\MarketReviews).
Route::get('/markkinakatsaus', MarketReview::class)
    ->name('market-review.latest');
Route::get('/markkinakatsaus/{month}.csv', MarketReviewCsvController::class)
    ->where('month', '\d{4}-\d{2}')
    ->name('market-review.csv');
Route::get('/markkinakatsaus/{month}', MarketReview::class)
    ->where('month', '\d{4}-\d{2}')
    ->name('market-review.show');

// Sähkön postinumerolotto (VOL-77): default-supply electricity by network area, from the frozen
// data file resources/default-supply/areas.php. Plain GET controllers; any query is noindex.
// Stateless like the public listings: no session cookie on the page or the cacheable CSV.
Route::get('/postinumerolotto.csv', DefaultSupplyCsvController::class)
    ->withoutMiddleware($publicListingWithoutMiddleware)
    ->name('default-supply.csv');
Route::get(DefaultSupplyController::PATH, DefaultSupplyController::class)
    ->withoutMiddleware($publicListingWithoutMiddleware)
    ->name('default-supply');

// CMS articles and categories (VOL-62): the tree decides which nested paths exist
// (app/Services/Cms/AGENTS.md). Lowercase only: MySQL compares paths without case.
Route::withoutMiddleware($publicListingWithoutMiddleware)->group(function () {
    Route::get('/artikkeli', [ContentPageController::class, 'index'])->name('cms.index');
    Route::get('/artikkeli/{path}', [ContentPageController::class, 'show'])
        ->where('path', '[a-z0-9-]+(?:/[a-z0-9-]+)*')
        ->name('cms.content');
});

// Main comparison index page (must come BEFORE city catch-all)
Route::get('/sahkosopimus', SahkosopimusIndex::class)
    ->withoutMiddleware($publicListingWithoutMiddleware)
    ->name('sahkosopimus.index');

// SEO City Routes - 301 redirect from old URLs to new /paikkakunnat/ pattern
// (must come AFTER specific routes to avoid overriding them)
Route::get('/sahkosopimus/{city}', function ($city) {
    abort_unless(Municipality::where('slug', $city)->exists(), 404);

    return redirect("/sahkosopimus/paikkakunnat/{$city}", 301);
})->where('city', '[a-z0-9-]+');

// =============================================================================
// 301 Redirects from old URLs to new URLs (for SEO preservation)
// =============================================================================

// Redirect old /laskuri to new location
Route::redirect('/laskuri', '/sahkosopimus/laskuri', 301);

// Redirect old /sopimus/{id} to new location
Route::get('/sopimus/{contractId}', function ($contractId) {
    return redirect()->route('contract.detail', ['contractId' => $contractId], 301);
});

// Redirect old /yritys/{slug} to new location under /sahkosopimus/sahkoyhtiot/
Route::get('/yritys/{companySlug}', function ($companySlug) {
    return redirect()->route('company.detail', ['companySlug' => $companySlug], 301);
});

// Redirect old /sahkosopimus/yritys/{slug} to new location under /sahkosopimus/sahkoyhtiot/
Route::get('/sahkosopimus/yritys/{companySlug}', function ($companySlug) {
    return redirect()->route('company.detail', ['companySlug' => $companySlug], 301);
});

// Redirect old /paikkakunnat to new location
Route::get('/paikkakunnat/{location?}', function ($location = null) {
    if ($location) {
        return redirect("/sahkosopimus/paikkakunnat/{$location}", 301);
    }

    return redirect()->route('locations', [], 301);
});
