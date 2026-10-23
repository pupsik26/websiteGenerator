<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TelegramInitDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteIndexingTest extends TestCase
{
    use RefreshDatabase;

    private int $telegramId = 100;

    private function user(?SiteTier $subscribed = null): User
    {
        $user = User::create(['name' => 'Иван', 'telegram_id' => ++$this->telegramId, 'first_name' => 'Иван']);

        if ($subscribed !== null) {
            Subscription::create([
                'user_id' => $user->id,
                'tier' => $subscribed,
                'provider' => 'manual',
                'status' => SubscriptionStatus::ACTIVE,
                'current_period_end' => now()->addDays(10),
            ]);
        }

        return $user;
    }

    private function project(User $user, SiteTier $tier, array $overrides = []): Project
    {
        return Project::create(array_merge([
            'user_id' => $user->id,
            'slug' => 'site-'.uniqid(),
            'raw_data' => ['name_niche' => 'Иван, ремонт', 'services' => 'Плитка', 'phone' => '+79991234567', 'city' => 'Москва'],
            'ai_content' => [
                'hero' => ['headline' => 'Заголовок', 'subheadline' => 'Подзаголовок', 'cta_button' => 'Позвонить'],
                'services' => [['title' => 'Плитка', 'description' => 'Ровно', 'icon' => 'wrench']],
                'about' => ['title' => 'Обо мне', 'text' => 'Текст'],
            ],
            'theme' => ProjectTheme::OCEAN,
            'layout' => ['hero', 'about', 'services', 'contacts'],
            'status' => ProjectStatus::COMPLETED,
            'tier' => $tier,
        ], $overrides));
    }

    public function test_premium_site_is_indexable_with_canonical(): void
    {
        $project = $this->project($this->user(SiteTier::PREMIUM), SiteTier::PREMIUM);

        $this->get("/site/{$project->slug}")
            ->assertOk()
            ->assertSee('<meta name="robots" content="index,follow">', false)
            ->assertSee('<link rel="canonical" href="'.$project->url.'">', false)
            ->assertHeader('X-Robots-Tag', 'index,follow');
    }

    public function test_standard_site_and_downgraded_premium_site_are_noindex(): void
    {
        $standard = $this->project($this->user(SiteTier::STANDARD), SiteTier::STANDARD);
        $downgraded = $this->project($this->user(SiteTier::STANDARD), SiteTier::PREMIUM);

        foreach ([$standard, $downgraded] as $project) {
            $this->get("/site/{$project->slug}")
                ->assertOk()
                ->assertSee('<meta name="robots" content="noindex,nofollow">', false)
                ->assertDontSee('rel="canonical"', false)
                ->assertHeader('X-Robots-Tag', 'noindex,nofollow');
        }
    }

    public function test_robots_txt_allows_sites_and_points_to_sitemap(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Allow: /site/')
            ->assertSee('Sitemap: '.route('sitemap'));
    }

    public function test_sitemap_lists_only_completed_sites_with_visible_premium_tier(): void
    {
        $premiumUser = $this->user(SiteTier::PREMIUM);
        $listed = $this->project($premiumUser, SiteTier::PREMIUM, ['slug' => 'listed']);
        $this->project($premiumUser, SiteTier::PREMIUM, ['slug' => 'pending', 'status' => ProjectStatus::PENDING]);
        $this->project($premiumUser, SiteTier::STANDARD, ['slug' => 'standard-site']);
        $this->project($this->user(SiteTier::STANDARD), SiteTier::PREMIUM, ['slug' => 'downgraded']);
        $this->project($this->user(), SiteTier::BASIC, ['slug' => 'basic-site']);

        $response = $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>'.$listed->url.'</loc>', false)
            ->assertSee('<lastmod>', false);

        foreach (['pending', 'standard-site', 'downgraded', 'basic-site'] as $slug) {
            $response->assertDontSee("/site/{$slug}<", false);
        }
    }

    public function test_site_shows_no_more_work_photos_than_visible_tier_allows(): void
    {
        Storage::fake('public');
        $works = array_map(fn (int $i) => "photos/1/w{$i}.jpg", range(1, 7));
        $photos = ['master' => 'photos/1/m.jpg', 'works' => $works];

        $premium = $this->project($this->user(SiteTier::PREMIUM), SiteTier::PREMIUM, ['photos' => $photos]);
        $downgraded = $this->project($this->user(SiteTier::STANDARD), SiteTier::PREMIUM, ['photos' => $photos]);

        $this->assertCount(7, $premium->workPhotoUrls());
        $this->assertCount(3, $downgraded->workPhotoUrls());
        $this->assertNotNull($downgraded->masterPhotoUrl());
    }

    public function test_profile_flags_indexing_only_for_premium_visible_completed_sites(): void
    {
        $user = $this->user(SiteTier::PREMIUM);
        $this->mock(TelegramInitDataService::class, fn ($mock) => $mock->shouldReceive('validate')->andReturn(['id' => $user->telegram_id, 'first_name' => 'Иван']));
        $premium = $this->project($user, SiteTier::PREMIUM);
        $standard = $this->project($user, SiteTier::STANDARD);
        $pending = $this->project($user, SiteTier::PREMIUM, ['status' => ProjectStatus::PENDING]);

        $projects = collect($this->getJson('/api/profile', ['X-Telegram-Init-Data' => 'x'])->assertOk()->json('projects'))->keyBy('id');

        $this->assertTrue($projects[$premium->id]['is_indexed']);
        $this->assertFalse($projects[$standard->id]['is_indexed']);
        $this->assertFalse($projects[$pending->id]['is_indexed']);
    }

    public function test_disabled_indexing_closes_premium_sites_robots_and_sitemap_but_keeps_seo_title(): void
    {
        config(['app.sites_indexing' => false]);
        Cache::flush();
        $project = $this->project($this->user(SiteTier::PREMIUM), SiteTier::PREMIUM);

        $this->get("/site/{$project->slug}")
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false)
            ->assertSee('<title>Иван, ремонт | Официальный сайт</title>', false)
            ->assertHeader('X-Robots-Tag', 'noindex,nofollow');
        $this->get('/robots.txt')->assertSee('Disallow: /')->assertDontSee('Sitemap:');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee($project->url);
    }

    public function test_profile_marks_premium_indexing_as_paused_while_disabled(): void
    {
        config(['app.sites_indexing' => false]);
        $user = $this->user(SiteTier::PREMIUM);
        $this->mock(TelegramInitDataService::class, fn ($mock) => $mock->shouldReceive('validate')->andReturn(['id' => $user->telegram_id, 'first_name' => 'Иван']));
        $premium = $this->project($user, SiteTier::PREMIUM);
        $standard = $this->project($user, SiteTier::STANDARD);

        $projects = collect($this->getJson('/api/profile', ['X-Telegram-Init-Data' => 'x'])->assertOk()->json('projects'))->keyBy('id');

        $this->assertSame([false, true], [$projects[$premium->id]['is_indexed'], $projects[$premium->id]['indexing_paused']]);
        $this->assertSame([false, false], [$projects[$standard->id]['is_indexed'], $projects[$standard->id]['indexing_paused']]);
    }
}
