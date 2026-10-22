<?php

namespace App\Http\Controllers;

use App\Services\SitemapService;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function __construct(private readonly SitemapService $sitemap) {}

    /**
     * robots.txt: сайты открыты для обхода, а индексацию на простом и среднем уровнях запрещает мета robots
     */
    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Allow: /site/',
            'Disallow: /api/',
            'Sitemap: '.route('sitemap'),
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        return response($this->sitemap->xml(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
