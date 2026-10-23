<?php

namespace Tests\Feature;

use App\Ai\Prompts\LandingPromptBuilder;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteBlock;
use App\Enums\SiteTier;
use App\Models\Project;
use App\Models\User;
use App\Services\TelegramInitDataService;
use App\Services\TelegramService;
use App\Services\TierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PremiumBlocksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * Сайт, сгенерированный на сложном уровне, с премиум-вариантами в layout
     *
     * @param  array<string, mixed>  $rawData
     */
    private function project(array $rawData = [], array $overrides = []): Project
    {
        $user = User::create(['name' => 'Иван', 'telegram_id' => 817523376, 'first_name' => 'Иван']);

        return Project::create(array_merge([
            'user_id' => $user->id,
            'slug' => 'ivan-test',
            'tier' => SiteTier::PREMIUM,
            'raw_data' => array_merge([
                'name' => 'Иван',
                'niche' => 'ремонт',
                'services' => [['title' => 'Плитка', 'price_from' => null]],
                'phone' => '+7 (999) 123-45-67',
                'city' => 'Москва',
                'experience_years' => 12,
                'projects_done' => 250,
                'happy_clients' => 1,
            ], $rawData),
            'ai_content' => [
                'hero' => ['headline' => 'Ремонт без хлопот', 'subheadline' => 'Под ключ', 'cta_button' => 'Позвонить'],
                'services' => [['title' => 'Плитка', 'description' => 'Описание', 'icon' => 'wrench']],
                'about' => ['title' => 'Обо мне', 'text' => 'Работаю давно'],
            ],
            'photos' => ['master' => 'sites/master.jpg', 'works' => ['sites/w1.jpg', 'sites/w2.jpg', 'sites/w3.jpg']],
            'theme' => ProjectTheme::OCEAN,
            'layout' => ['hero-d', 'services-a', 'about-a', 'stats-a', 'gallery-c', 'contacts-a'],
            'status' => ProjectStatus::COMPLETED,
        ], $overrides));
    }

    /**
     * @return list<string>
     */
    private function sectionKeys(Project $project): array
    {
        return array_map(fn (array $section) => $section['name'].'-'.$section['variant'], $project->fresh()->sections());
    }

    public function test_premium_site_shows_stats_hero_d_and_carousel(): void
    {
        config(['billing.test_tier' => 'premium']);
        $project = $this->project();

        $this->assertSame(
            ['hero-d', 'services-a', 'about-a', 'stats-a', 'gallery-c', 'lead-a', 'contacts-a'],
            $this->sectionKeys($project),
        );

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('data-count-to="12"', false)
            ->assertSee('лет опыта')
            ->assertSee('data-count-to="250"', false)
            ->assertSee('выполненных проектов')
            ->assertSee('довольный клиент')
            ->assertSee('data-carousel', false)
            ->assertSee('hero-cover-photo', false);
    }

    public function test_hero_d_without_photo_still_renders(): void
    {
        config(['billing.test_tier' => 'premium']);
        $this->project(overrides: ['photos' => null]);

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('hero-cover-solo', false)
            ->assertSee('Ремонт без хлопот');
    }

    public function test_stats_are_hidden_with_less_than_two_values(): void
    {
        config(['billing.test_tier' => 'premium']);
        $project = $this->project(['projects_done' => null, 'happy_clients' => null]);

        $this->assertNotContains('stats-a', $this->sectionKeys($project));
        $this->get('/site/ivan-test')->assertOk()->assertDontSee('data-count-to', false);

        $project->update(['raw_data' => array_merge($project->raw_data, ['happy_clients' => 40])]);

        $this->assertContains('stats-a', $this->sectionKeys($project));
    }

    public function test_stats_use_plural_forms_and_ignore_invalid_numbers(): void
    {
        config(['billing.test_tier' => 'premium']);
        $project = $this->project(['experience_years' => 21, 'projects_done' => 'abc', 'happy_clients' => 0]);

        $this->assertCount(1, $project->fresh()->statsItems());
        $this->assertNotContains('stats-a', $this->sectionKeys($project));

        $project->update(['raw_data' => array_merge($project->raw_data, ['projects_done' => 3, 'happy_clients' => 11])]);

        $this->assertSame(
            ['21 год опыта', '3 выполненных проекта', '11 довольных клиентов'],
            array_map(fn (array $item) => $item['value'].' '.$item['label'], $project->fresh()->statsItems()),
        );
    }

    public function test_standard_visible_tier_has_no_stats_and_falls_back_to_basic_variants(): void
    {
        config(['billing.test_tier' => 'standard']);
        $project = $this->project();

        $this->assertSame(['hero-a', 'services-a', 'about-a', 'gallery-a', 'lead-a', 'contacts-a'], $this->sectionKeys($project));
        $this->assertSame([], $project->fresh()->statsItems());
        $this->get('/site/ivan-test')->assertOk()->assertDontSee('data-count-to', false)->assertDontSee('data-carousel', false);
    }

    public function test_premium_variants_disappear_after_downgrade_of_visible_tier(): void
    {
        $project = $this->project(overrides: ['layout' => ['hero-d', 'services-a', 'about-a', 'gallery-c', 'contacts-a']]);

        foreach (['premium' => 'hero-d', 'standard' => 'hero-a', null => 'hero-a'] as $userTier => $expectedHero) {
            config(['billing.test_tier' => $userTier]);
            $project->unsetRelation('user');
            $fresh = Project::findOrFail($project->id);

            $this->assertSame($expectedHero, $this->sectionKeys($fresh)[0]);
        }

        config(['billing.test_tier' => 'standard']);
        $this->assertContains('gallery-a', $this->sectionKeys(Project::findOrFail($project->id)));
    }

    public function test_premium_gallery_is_always_carousel_even_if_ai_chose_another_variant(): void
    {
        $project = $this->project(overrides: ['layout' => ['hero-a', 'services-a', 'about-a', 'gallery-a', 'contacts-a']]);

        config(['billing.test_tier' => 'premium']);
        $this->assertContains('gallery-c', $this->sectionKeys(Project::findOrFail($project->id)));

        config(['billing.test_tier' => 'standard']);
        $this->assertContains('gallery-a', $this->sectionKeys(Project::findOrFail($project->id)));
    }

    public function test_premium_variants_are_not_available_on_standard_settings(): void
    {
        $tiers = app(TierService::class);
        $hero = SiteBlock::HERO;
        $gallery = SiteBlock::GALLERY;

        $this->assertTrue($tiers->settings(SiteTier::PREMIUM)->allowsVariant($hero, 'd'));
        $this->assertTrue($tiers->settings(SiteTier::PREMIUM)->allowsVariant($gallery, 'c'));
        $this->assertFalse($tiers->settings(SiteTier::STANDARD)->allowsVariant($hero, 'd'));
        $this->assertTrue($tiers->settings(SiteTier::STANDARD)->allowsVariant($hero, 'c'));
        $this->assertFalse($tiers->settings(SiteTier::STANDARD)->allowsVariant($gallery, 'c'));
        $this->assertFalse($tiers->settings(SiteTier::BASIC)->allowsVariant($hero, 'b'));
    }

    public function test_ai_prompt_offers_premium_variants_only_on_premium(): void
    {
        $builder = app(LandingPromptBuilder::class);
        $tiers = app(TierService::class);

        $premium = $builder->allowedLayoutKeys($tiers->settings(SiteTier::PREMIUM));
        $standard = $builder->allowedLayoutKeys($tiers->settings(SiteTier::STANDARD));

        $this->assertContains('hero-d', $premium);
        $this->assertContains('gallery-c', $premium);
        $this->assertContains('stats-a', $premium);
        $this->assertNotContains('lead-a', $premium);
        $this->assertNotContains('hero-d', $standard);
        $this->assertNotContains('gallery-c', $standard);
        $this->assertNotContains('stats-a', $standard);
        $this->assertContains('hero-c', $standard);
    }

    public function test_stats_fields_are_saved_for_premium_and_ignored_for_standard(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        Queue::fake();
        $this->mock(TelegramService::class)->shouldIgnoreMissing();
        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')->andReturn(['id' => 817523376, 'first_name' => 'Вадим']);
        });
        $payload = [
            'name' => 'Иван',
            'niche' => 'ремонт',
            'services' => [['title' => 'Плитка']],
            'phone' => '+79991234567',
            'city' => 'Москва',
            'projects_done' => 250,
            'happy_clients' => 180,
        ];
        $post = fn (array $data) => $this->postJson('/api/projects', $data, ['X-Telegram-Init-Data' => 'x']);

        config(['billing.test_tier' => 'standard']);
        $post($payload)->assertOk();
        $this->assertNull(Project::firstOrFail()->raw_data['projects_done']);
        $this->assertNull(Project::firstOrFail()->raw_data['happy_clients']);

        Project::query()->delete();
        config(['billing.test_tier' => 'premium']);
        $post($payload)->assertOk();
        $this->assertSame(250, Project::firstOrFail()->raw_data['projects_done']);
        $this->assertSame(180, Project::firstOrFail()->raw_data['happy_clients']);

        $post(array_merge($payload, ['projects_done' => 0]))->assertJsonValidationErrors('projects_done');
        $post(array_merge($payload, ['happy_clients' => 1000001]))->assertJsonValidationErrors('happy_clients');
        $post(array_merge($payload, ['happy_clients' => 'много']))->assertJsonValidationErrors('happy_clients');
    }

    public function test_form_settings_expose_stats_fields_only_for_premium(): void
    {
        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')->andReturn(['id' => 817523376, 'first_name' => 'Вадим']);
        });

        config(['billing.test_tier' => 'standard']);
        $this->getJson('/api/form-settings', ['X-Telegram-Init-Data' => 'x'])->assertJsonPath('stats', false);

        config(['billing.test_tier' => 'premium']);
        $this->getJson('/api/form-settings', ['X-Telegram-Init-Data' => 'x'])->assertJsonPath('stats', true);
    }
}
