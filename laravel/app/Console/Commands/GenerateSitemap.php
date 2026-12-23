<?php

namespace App\Console\Commands;

use App\Services\SitemapService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class GenerateSitemap extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'sitemap:generate';

    /**
     * The console command description.
     */
    protected $description = 'Write the current sitemap to storage/app/sitemap.xml and clear the cached /sitemap.xml';

    /**
     * Execute the console command.
     */
    public function handle(SitemapService $sitemapService): int
    {
        $this->info('Generating sitemap...');

        Cache::forget(SitemapService::CACHE_KEY);

        // Never in public/: the web server would answer /sitemap.xml with this file, and a CMS
        // publication would no longer change that address (SitemapController).
        $path = $sitemapService->saveToFile(storage_path('app/sitemap.xml'));
        $count = $sitemapService->getUrlCount();

        $this->info("Sitemap generated with {$count} URLs.");
        $this->info("Saved to: {$path}");

        return Command::SUCCESS;
    }
}
