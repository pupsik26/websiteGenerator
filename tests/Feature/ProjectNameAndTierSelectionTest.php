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
use PHPUnit\Framework\Attributes\DataProvider;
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
            'services' => [['title' => 'Плитка']],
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
        $builder = app(LandingPromptBuilder::class);
        $base = ['services' => 'Плитка', 'phone' => '+79991234567', 'city' => 'Москва'];

        $new = $builder->buildForLanding(ProjectData::fromArray($base + ['name' => 'Иван', 'niche' => 'ремонт']), $settings);
        $this->assertStringContainsString("- Имя: Иван\n- Сфера деятельности: ремонт", $new);

        $legacy = $builder->buildForLanding(ProjectData::fromArray($base + ['name_niche' => 'Иван']), $settings);
        $this->assertStringContainsString('- Имя и сфера: Иван', $legacy);
    }

    /**
     * @return list<array{title: string}>
     */
    private function serviceRows(int $count): array
    {
        return array_map(fn (int $number) => ['title' => "Услуга {$number}"], range(1, $count));
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function servicesLimits(): array
    {
        $tiers = (require __DIR__.'/../../config/billing.php')['tiers'];

        return array_map(
            fn (string $tier) => [$tier, (int) $tiers[$tier]['max_services']],
            ['basic' => 'basic', 'standard' => 'standard', 'premium' => 'premium'],
        );
    }

    #[DataProvider('servicesLimits')]
    public function test_services_limit_per_tier_matches_configured_limits(string $tier, int $limit): void
    {
        config(['billing.test_tier' => $tier]);

        $this->submit($this->payload(['tier' => $tier, 'services' => $this->serviceRows($limit + 1)]))
            ->assertStatus(422)->assertJsonValidationErrors('services');
        $this->assertDatabaseCount('projects', 0);

        $this->submit($this->payload(['tier' => $tier, 'services' => $this->serviceRows($limit)]))->assertOk();
        $this->assertCount($limit, Project::firstOrFail()->raw_data['services']);
    }

    public function test_selecting_lower_tier_applies_its_services_limit(): void
    {
        config(['billing.test_tier' => 'premium']);

        $this->submit($this->payload(['tier' => 'standard', 'services' => $this->serviceRows(config('billing.tiers.standard.max_services') + 1)]))
            ->assertStatus(422)->assertJsonValidationErrors('services');
    }

    public function test_services_require_at_least_one_titled_row(): void
    {
        $this->submit($this->payload(['services' => []]))->assertStatus(422)->assertJsonValidationErrors('services');

        foreach ([[['title' => '']], [['price_from' => 100]]] as $services) {
            $this->submit($this->payload(['services' => $services]))->assertStatus(422)->assertJsonValidationErrors('services.0.title');
        }

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_legacy_comma_string_is_rejected_by_new_contract(): void
    {
        $this->submit($this->payload(['services' => 'Плитка, Обои']))->assertStatus(422)->assertJsonValidationErrors('services');
    }

    public function test_prices_are_ignored_on_basic_and_saved_on_paid_tiers(): void
    {
        $services = [['title' => 'Плитка', 'price_from' => 1500]];

        $this->submit($this->payload(['services' => $services]))->assertOk();
        $this->assertSame([['title' => 'Плитка', 'price_from' => null]], Project::firstOrFail()->raw_data['services']);

        foreach (['standard', 'premium'] as $tier) {
            Project::query()->delete();
            config(['billing.test_tier' => $tier]);
            $this->submit($this->payload(['tier' => $tier, 'services' => [['title' => 'Плитка', 'price_from' => 1500], ['title' => 'Обои']]]))->assertOk();
            $this->assertSame(
                [['title' => 'Плитка', 'price_from' => 1500], ['title' => 'Обои', 'price_from' => null]],
                Project::firstOrFail()->raw_data['services'],
            );
        }
    }

    public function test_legacy_project_services_string_and_prices_are_read(): void
    {
        $data = ProjectData::fromArray([
            'name' => 'Иван', 'phone' => '+7', 'city' => 'Москва',
            'services' => 'Плитка, Обои; Дизайн',
            'prices' => [['service' => 'обои  ', 'price_from' => 400], ['service' => 'Нет такой', 'price_from' => 9], ['service' => 'ПЛИТКА', 'price_from' => 1500]],
        ]);

        $this->assertSame(
            [['title' => 'Плитка', 'price_from' => 1500], ['title' => 'Обои', 'price_from' => 400], ['title' => 'Дизайн', 'price_from' => null]],
            $data->services,
        );
        $this->assertArrayNotHasKey('prices', $data->toArray());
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
            ->assertJsonPath('max_services', config('billing.tiers.premium.max_services'))
            ->assertJsonPath('ai_theme', true)
            ->assertJsonCount(3, 'available_tiers')
            ->assertJsonPath('available_tiers.0.tier', 'basic');

        $this->getJson('/api/form-settings?tier=basic', $headers)
            ->assertOk()
            ->assertJsonPath('tier', 'basic')
            ->assertJsonPath('max_services', config('billing.tiers.basic.max_services'))
            ->assertJsonPath('services_tiers.2.max_services', config('billing.tiers.premium.max_services'))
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
