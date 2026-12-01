<?php

namespace Webkul\Sitemap\Console\Commands;

use Illuminate\Console\Command;
use Webkul\Sitemap\Jobs\ProcessSitemap;
use Webkul\Sitemap\Repositories\SitemapRepository;

class Generate extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sitemap:generate';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Regenerate the sitemaps created in Marketing > Search & SEO > Sitemaps';

    /**
     * Execute the console command.
     */
    public function handle(SitemapRepository $sitemapRepository): int
    {
        $sitemaps = $sitemapRepository->all();

        if ($sitemaps->isEmpty()) {
            $this->warn('There is no sitemap to generate.');

            return self::SUCCESS;
        }

        foreach ($sitemaps as $sitemap) {
            ProcessSitemap::dispatchSync($sitemap);

            $this->info('Generated '.$sitemap->file_name);
        }

        return self::SUCCESS;
    }
}
