<?php

namespace App\Services;

use App\Enums\SiteTier;
use App\Models\Project;
use Illuminate\Support\Facades\Cache;

/**
 * Карта сайта: только готовые сайты, которые индексируются (видимый уровень с флагом seo).
 */
class SitemapService
{
    /** Сколько секунд хранить готовый XML в кеше */
    private const int CACHE_TTL = 3600;

    public const string CACHE_KEY = 'sitemap.xml';

    public function __construct(private readonly TierService $tiers) {}

    /**
     * XML карты сайта (кешируется на час)
     */
    public function xml(): string
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, fn (): string => $this->render());
    }

    private function render(): string
    {
        $urls = '';

        // На время теста индексация выключена: карта сайта пустая
        if (! config('app.sites_indexing')) {
            return $this->wrap($urls);
        }

        Project::completed()
            ->with('user')
            ->whereIn('tier', array_map(
                fn (SiteTier $tier) => $tier->value,
                array_filter(SiteTier::cases(), fn (SiteTier $tier) => $this->tiers->settings($tier)->seo),
            ))
            ->orderBy('id')
            ->each(function (Project $project) use (&$urls): void {
                if (! $project->isIndexable()) {
                    return;
                }

                $location = htmlspecialchars($project->url, ENT_XML1);
                $lastModified = $project->updated_at?->toAtomString();
                $urls .= "  <url>\n    <loc>{$location}</loc>\n"
                    .($lastModified ? "    <lastmod>{$lastModified}</lastmod>\n" : '')
                    ."  </url>\n";
            });

        return $this->wrap($urls);
    }

    private function wrap(string $urls): string
    {
        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            ."<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n{$urls}</urlset>\n";
    }
}
