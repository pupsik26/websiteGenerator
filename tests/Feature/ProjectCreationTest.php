<?php

namespace Tests\Feature;

use App\Jobs\GenerateSiteJob;
use App\Models\Project;
use App\Models\User;
use App\Services\TelegramInitDataService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProjectCreationTest extends TestCase
{
    use RefreshDatabase;

    private const REAL_TELEGRAM_ID = 817523376;

    private const VICTIM_TELEGRAM_ID = 999999999;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->mock(TelegramService::class)->shouldIgnoreMissing();
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Иван',
            'niche' => 'ремонт квартир',
            'services' => [['title' => 'Косметический ремонт']],
            'phone' => '+79991234567',
            'city' => 'Москва',
            'theme_preference' => 'midnight',
        ], $overrides);
    }

    private function mockInitDataUser(?array $user): void
    {
        $this->mock(TelegramInitDataService::class, function ($mock) use ($user) {
            $mock->shouldReceive('validate')->andReturn($user);
        });
    }

    public function test_user_can_create_project_successfully(): void
    {
        $this->mockInitDataUser([
            'id' => self::REAL_TELEGRAM_ID,
            'first_name' => 'Вадим',
            'last_name' => 'Иванов',
            'username' => 'v_k126',
        ]);

        $response = $this->postJson('/api/projects', $this->validPayload(), [
            'X-Telegram-Init-Data' => 'signed_init_data',
        ]);

        $response->assertOk()->assertJsonStructure(['success', 'project_id', 'slug']);

        $project = Project::first();
        $this->assertNotNull($project);
        $this->assertSame('Иван', $project->raw_data['name']);
        $this->assertSame('ремонт квартир', $project->raw_data['niche']);
        $this->assertArrayNotHasKey('name_niche', $project->raw_data);
        $this->assertSame(self::REAL_TELEGRAM_ID, $project->user->telegram_id);

        $this->assertDatabaseHas('users', [
            'telegram_id' => self::REAL_TELEGRAM_ID,
            'first_name' => 'Вадим',
            'last_name' => 'Иванов',
            'name' => 'Вадим Иванов',
        ]);

        // Ссылка строится от домена, на который пришёл запрос, а не от APP_URL воркера
        Queue::assertPushed(GenerateSiteJob::class, fn (GenerateSiteJob $job) => $job->siteUrl === route('site.show', $project->slug)
        );
    }

    public function test_init_data_can_be_sent_in_body(): void
    {
        $this->mockInitDataUser(['id' => self::REAL_TELEGRAM_ID, 'first_name' => 'Вадим']);

        $this->postJson('/api/projects', $this->validPayload(['init_data' => 'signed_init_data']))
            ->assertOk();
    }

    /**
     * Регрессия: клиент не может подменить пользователя через тело JSON-запроса.
     */
    public function test_telegram_user_id_from_body_is_ignored(): void
    {
        $this->mockInitDataUser(['id' => self::REAL_TELEGRAM_ID, 'first_name' => 'Вадим']);

        $this->postJson('/api/projects', $this->validPayload([
            'telegram_user_id' => self::VICTIM_TELEGRAM_ID,
            'tg_user_data' => ['first_name' => 'Взломщик'],
        ]), ['X-Telegram-Init-Data' => 'signed_init_data'])->assertOk();

        $this->assertDatabaseMissing('users', ['telegram_id' => self::VICTIM_TELEGRAM_ID]);
        $this->assertSame(self::REAL_TELEGRAM_ID, Project::first()->user->telegram_id);
    }

    /**
     * Регрессия: раньше с Content-Type, отличным от JSON, middleware затирал
     * проверенный ID данными клиента.
     */
    public function test_telegram_user_id_cannot_be_spoofed_with_non_json_content_type(): void
    {
        $this->mockInitDataUser(['id' => self::REAL_TELEGRAM_ID, 'first_name' => 'Вадим']);

        $this->call('POST', '/api/projects', [], [], [], [
            'CONTENT_TYPE' => 'text/plain',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_TELEGRAM_INIT_DATA' => 'signed_init_data',
        ], json_encode($this->validPayload([
            'telegram_user_id' => self::VICTIM_TELEGRAM_ID,
            'tg_user_data' => ['first_name' => 'Взломщик'],
        ])));

        $this->assertDatabaseMissing('users', ['telegram_id' => self::VICTIM_TELEGRAM_ID]);
        $this->assertSame(0, User::where('first_name', 'Взломщик')->count());
    }

    public function test_project_creation_is_rate_limited_per_telegram_user(): void
    {
        // Лимит сайтов уровня не должен мешать проверке rate limit
        config(['billing.test_tier' => 'premium']);
        $this->mockInitDataUser(['id' => self::REAL_TELEGRAM_ID, 'first_name' => 'Вадим']);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/projects', $this->validPayload(), ['X-Telegram-Init-Data' => 'x'])->assertOk();
        }

        $this->postJson('/api/projects', $this->validPayload(), ['X-Telegram-Init-Data' => 'x'])
            ->assertStatus(429);

        $this->assertDatabaseCount('projects', 3);
    }

    public function test_project_creation_fails_without_init_data(): void
    {
        $this->postJson('/api/projects', $this->validPayload(['telegram_user_id' => 123456]))
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Невалидная или отсутствующая подпись initData',
            ]);

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_project_creation_fails_with_invalid_init_data(): void
    {
        $this->mockInitDataUser(null);

        $this->postJson('/api/projects', $this->validPayload(), ['X-Telegram-Init-Data' => 'forged'])
            ->assertStatus(401);

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_rejects_bad_messenger_and_non_http_portfolio_link(): void
    {
        $this->mockInitDataUser(['id' => self::REAL_TELEGRAM_ID]);

        $this->postJson('/api/projects', $this->validPayload([
            'messenger' => 'javascript:alert(1)',
            'portfolio_link' => 'ftp://example.com/works',
        ]), ['X-Telegram-Init-Data' => 'x'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['messenger', 'portfolio_link']);
    }

    public function test_project_creation_fails_validation(): void
    {
        $this->mockInitDataUser(['id' => self::REAL_TELEGRAM_ID]);

        $this->postJson('/api/projects', [
            'name' => '',
            'niche' => '',
            'phone' => 'не_телефон',
        ], ['X-Telegram-Init-Data' => 'signed_init_data'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'niche', 'phone', 'services', 'city']);
    }
}
