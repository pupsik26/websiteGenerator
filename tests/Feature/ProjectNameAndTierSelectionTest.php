<?php

namespace Tests\Feature;

use App\Ai\Prompts\LandingPromptBuilder;
use App\DTO\ProjectData;
use App\DTO\TierSettings;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteTier;
use App\Models\Project;
use App\Models\User;
use App\Services\TelegramInitDataService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProjectNameAndTierSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->mock(TelegramService::class)->shouldIgnoreMissing();
        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')->andReturn(['id' => 817523376, 'first_name' => 'Вадим']);
        });
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Иван',
            'niche' => 'ремонт квартир',
            'services' => 'Плитка, Обои, Дизайн',
            'phone' => '+79991234567',
            'city' => 'Москва',
        ], $overrides);
    }

    private function submit(array $data)
    {
        return $this->postJson('/api/projects', $data, ['X-Telegram-Init-Data' => 'x']);
    }

    public function test_name_and_niche_are_required_separately(): void
    {
        $this->submit($this->payload(['niche' => '']))->assertStatus(422)->assertJsonValidationErrors('niche')->assertJsonMissingValidationErrors('name');
        $this->submit($this->payload(['name' => '']))->assertStatus(422)->assertJsonValidationErrors('name')->assertJsonMissingValidationErrors('niche');

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_legacy_name_niche_is_split_for_old_projects(): void
    {
        $this->assertSame(['Иван', 'ремонт стиральных машин'], ProjectData::resolveNameAndNiche(['name_niche' => 'Иван, ремонт стиральных машин']));
        $this->assertSame(['Иван', ''], ProjectData::resolveNameAndNiche(['name_niche' => 'Иван']));
        $this->assertSame(['Анна', 'маникюр'], ProjectData::resolveNameAndNiche(['name' => 'Анна', 'niche' => 'маникюр', 'name_niche' => 'старое']));

        $data = ProjectData::fromArray(['name_niche' => 'Иван, ремонт', 'services' => 'Плитка', 'phone' => '+79991234567', 'city' => 'Москва']);
        $this->assertSame('Иван', $data->name);
        $this->assertSame('ремонт', $data->niche);
        $this->assertSame('Иван', $data->toArray()['name']);
        $this->assertArrayNotHasKey('name_niche', $data->toArray());
    }

    public function test_legacy_project_still_renders_with_combined_name(): void
    {
        $user = User::create(['name' => 'Иван', 'telegram_id' => 5, 'first_name' => 'Иван']);
        Project::create([
            'user_id' => $user->id,
            'slug' => 'legacy-site',
            'raw_data' => ['name_niche' => 'Иван, ремонт', 'services' => 'Плитка', 'phone' => '+79991234567', 'city' => 'Москва'],
            'ai_content' => [
                'hero' => ['headline' => 'Заголовок', 'subheadline' => 'Подзаголовок', 'cta_button' => 'Позвонить'],
                'services' => [['title' => 'Плитка', 'description' => 'Ровно', 'icon' => 'wrench']],
                'about' => ['title' => 'Обо мне', 'text' => 'Текст'],
            ],
            'theme' => ProjectTheme::OCEAN,
            'layout' => ['hero', 'services', 'about', 'contacts'],
            'status' => ProjectStatus::COMPLETED,
        ]);

        $this->get('/site/legacy-site')->assertOk()->assertSee('Иван, ремонт | Официальный сайт', false);
    }

    public function test_new_project_stores_name_and_niche_separately(): void
    {
        $this->submit($this->payload())->assertOk();
        $project = Project::firstOrFail();

        $this->assertSame('Иван', $project->ownerName());
        $this->assertSame('ремонт квартир', $project->niche());
        $this->assertSame('Иван, ремонт квартир', $project->displayName());
        $this->assertStringStartsWith('ivan-remont-kvartir-', $project->slug);
    }

    public function test_prompt_contains_name_and_niche_for_new_and_legacy_data(): void
    {
        $settings = new TierSettings(SiteTier::BASIC);
        $builder = new LandingPromptBuilder;
        $base = ['services' => 'Плитка', 'phone' => '+79991234567', 'city' => 'Москва'];

        $new = str_replace('
', '
', $builder->buildForLanding(ProjectData::fromArray($base + ['name' => 'Иван', 'niche' => 'ремонт']), $settings));
        $this->assertStringContainsString("- Имя: Иван\n- Сфера деятельности: ремонт", $new);

        $legacy = $builder->buildForLanding(ProjectData::fromArray($base + ['name_niche' => 'Иван']), $settings);
        $this->assertStringContainsString('- Имя и сфера: Иван', $legacy);
    }

    public function test_prices_are_matched_to_services_and_extra_ones_dropped(): void
    {
        config(['billing.test_tier' => 'standard']);

        $this->submit($this->payload([
            'prices' => [
                ['service' => 'обои  ', 'price_from' => 400],
                ['service' => 'Несуществующая', 'price_from' => 999],
                ['service' => 'Плитка', 'price_from' => 1500],
                ['service' => 'ПЛИТКА', 'price_from' => 1],
            ],
        ]))->assertOk();

        $this->assertSame(
            [['service' => 'Плитка', 'price_from' => 1500], ['service' => 'Обои', 'price_from' => 400]],
            Project::firstOrFail()->raw_data['prices'],
        );
    }

    public function test_services_limit_depends_on_selected_tier(): void
    {
        $six = 'Раз, Два, Три, Четыре, Пять, Шесть';

        $this->submit($this->payload(['services' => $six]))->assertStatus(422)->assertJsonValidationErrors('services');

        config(['billing.test_tier' => 'standard']);
        $this->submit($this->payload(['services' => $six]))->assertStatus(422)->assertJsonValidationErrors('services');

    }

    public function test_premium_allows_six_services_but_not_when_lower_tier_is_selected(): void
    {
        $six = 'Раз, Два, Три, Четыре, Пять, Шесть';

        config(['billing.test_tier' => 'premium']);
        $this->submit($this->payload(['services' => $six.', Семь']))->assertStatus(422)->assertJsonValidationErrors('services');
        $this->submit($this->payload(['services' => $six, 'tier' => 'standard']))->assertStatus(422)->assertJsonValidationErrors('services');
        $this->submit($this->payload(['services' => $six]))->assertOk();
    }

    public function test_user_can_pick_lower_tier_on_creation(): void
    {
        config(['billing.test_tier' => 'premium']);

        $this->submit($this->payload(['tier' => 'standard', 'theme_preference' => 'sunset']))->assertOk();

        $project = Project::firstOrFail();
        $this->assertSame(SiteTier::STANDARD, $project->tier);
        $this->assertSame(ProjectTheme::SUNSET, $project->theme);
    }

    public function test_selected_tier_defines_available_themes_and_fields(): void
    {
        config(['billing.test_tier' => 'premium']);

        $this->submit($this->payload(['tier' => 'standard', 'theme_preference' => 'ai']))->assertStatus(422)->assertJsonValidationErrors('theme_preference');
        $this->submit($this->payload(['tier' => 'basic', 'theme_preference' => 'sunset']))->assertStatus(422)->assertJsonValidationErrors('theme_preference');
        $this->submit($this->payload(['tier' => 'basic', 'experience_years' => 5]))->assertOk();

        $project = Project::firstOrFail();
        $this->assertSame(SiteTier::BASIC, $project->tier);
        $this->assertNull($project->raw_data['experience_years']);
    }

    public function test_default_tier_is_users_maximum(): void
    {
        config(['billing.test_tier' => 'standard']);

        $this->submit($this->payload())->assertOk();

        $this->assertSame(SiteTier::STANDARD, Project::firstOrFail()->tier);
    }

    public function test_tier_above_users_is_rejected(): void
    {
        $this->submit($this->payload(['tier' => 'premium']))->assertStatus(422)->assertJsonValidationErrors('tier');
        $this->submit($this->payload(['tier' => 'bogus']))->assertStatus(422)->assertJsonValidationErrors('tier');

        config(['billing.test_tier' => 'standard']);
        $this->submit($this->payload(['tier' => 'premium']))->assertStatus(422)->assertJsonValidationErrors('tier');

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_form_settings_follow_requested_tier(): void
    {
        config(['billing.test_tier' => 'premium']);
        $headers = ['X-Telegram-Init-Data' => 'x'];

        $this->getJson('/api/form-settings', $headers)
            ->assertOk()
            ->assertJsonPath('tier', 'premium')
            ->assertJsonPath('max_services', 6)
            ->assertJsonPath('ai_theme', true)
            ->assertJsonCount(3, 'available_tiers')
            ->assertJsonPath('available_tiers.0.tier', 'basic');

        $this->getJson('/api/form-settings?tier=basic', $headers)
            ->assertOk()
            ->assertJsonPath('tier', 'basic')
            ->assertJsonPath('max_services', 4)
            ->assertJsonPath('prices', false)
            ->assertJsonCount(3, 'themes')
            ->assertJsonCount(3, 'available_tiers');
    }

    public function test_form_settings_never_exceed_users_tier(): void
    {
        $this->getJson('/api/form-settings?tier=premium', ['X-Telegram-Init-Data' => 'x'])
            ->assertOk()
            ->assertJsonPath('tier', 'basic')
            ->assertJsonCount(1, 'available_tiers');
    }
}
