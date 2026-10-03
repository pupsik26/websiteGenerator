<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\TelegramInitDataService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProjectCreationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Тест 1: Успешное создание проекта с валидными данными.
     */
    public function test_user_can_create_project_successfully(): void
    {
        Queue::fake();

        $this->mock(TelegramService::class, function ($mock) {
            $mock->shouldReceive('sendGeneratingMessage')->once();
        });

        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')
                ->once()
                ->andReturn([
                    'id' => 817523376,
                    'first_name' => 'Вадим',
                    'username' => 'v_k126',
                ]);
        });

        $payload = [
            'name_niche' => 'Иван, ремонт квартир',
            'services' => 'Косметический ремонт, Дизайн',
            'phone' => '+79991234567',
            'city' => 'Москва',
            'theme_preference' => 'midnight',
            'telegram_user_id' => 817523376,
            'tg_user_data' => [
                'first_name' => 'Вадим',
                'username' => 'v_k126',
            ],
            'init_data' => 'fake_but_validated_init_data_string',
        ];

        $response = $this->postJson('/api/projects', $payload);

        $response->assertStatus(200)
            ->assertJsonStructure(['success', 'project_id', 'slug']);

        $project = Project::first();

        $this->assertNotNull($project);
        $this->assertEquals('Иван, ремонт квартир', $project->raw_data['name_niche']);
        $this->assertEquals('Москва', $project->raw_data['city']);
        $this->assertEquals('+79991234567', $project->raw_data['phone']);

        $this->assertDatabaseHas('users', [
            'telegram_id' => 817523376,
        ]);
    }

    /**
     * Тест 2: Защита middleware блокирует запрос без initData.
     */
    public function test_project_creation_fails_without_init_data(): void
    {
        $payload = [
            'name_niche' => 'Тест',
            'services' => 'Тест',
            'phone' => '+79991234567',
            'city' => 'Москва',
            'telegram_user_id' => 123456,
        ];

        $response = $this->postJson('/api/projects', $payload);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Невалидная или отсутствующая подпись initData',
            ]);

        $this->assertDatabaseCount('projects', 0);
    }

    /**
     * Тест 3: Валидация отклоняет запрос с пустыми обязательными полями.
     */
    public function test_project_creation_fails_validation(): void
    {
        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')->andReturn(['id' => 123]);
        });

        $payload = [
            'name_niche' => '',
            'phone' => 'не_телефон',
            'telegram_user_id' => 123,
            'init_data' => 'some_data',
        ];

        $response = $this->postJson('/api/projects', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name_niche', 'phone', 'services', 'city']);
    }
}
