<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    private function project(array $overrides = []): Project
    {
        $user = User::create(['name' => 'Иван', 'telegram_id' => 817523376, 'first_name' => 'Иван']);

        return Project::create(array_merge([
            'user_id' => $user->id,
            'slug' => 'ivan-test',
            'raw_data' => [
                'name_niche' => 'Иван, ремонт',
                'services' => 'Плитка',
                'phone' => '+7 (999) 123-45-67',
                'messenger' => '@ivan_remont',
                'city' => 'Москва',
                'portfolio_link' => 'https://example.com',
            ],
            'ai_content' => [
                'hero' => ['headline' => 'Заголовок <b>', 'subheadline' => 'Подзаголовок', 'cta_button' => 'Позвонить'],
                'services' => [['title' => 'Плитка', 'description' => 'Ровно', 'icon' => '🧱']],
                'about' => ['title' => 'Обо мне', 'text' => 'Текст'],
            ],
            'theme' => ProjectTheme::OCEAN,
            'layout' => ['hero', 'about', 'services', 'contacts'],
            'status' => ProjectStatus::COMPLETED,
        ], $overrides));
    }

    public function test_completed_site_is_rendered_with_escaped_content(): void
    {
        $this->project();

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('Заголовок &lt;b&gt;', false)
            ->assertSee('href="tel:+79991234567"', false)
            ->assertSee('https://t.me/ivan_remont', false)
            ->assertSeeInOrder(['Обо мне', 'Чем я могу быть полезен']);
    }

    public function test_whatsapp_link_for_phone_messenger(): void
    {
        $project = $this->project();
        $project->update(['raw_data' => array_merge($project->raw_data, ['messenger' => '+7 999 111-22-33'])]);

        $this->get('/site/ivan-test')->assertSee('https://wa.me/79991112233', false);
    }

    public function test_russian_number_starting_with_8_becomes_international(): void
    {
        $project = $this->project();
        $project->update(['raw_data' => array_merge($project->raw_data, ['messenger' => '89991112233'])]);

        $this->get('/site/ivan-test')
            ->assertSee('https://wa.me/79991112233', false)
            ->assertDontSee('t.me/89991112233', false);
    }

    public function test_generating_site_shows_waiting_page(): void
    {
        $this->project(['status' => ProjectStatus::GENERATING, 'ai_content' => null]);

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('Сайт создаётся');
    }

    public function test_failed_site_returns_404_with_message(): void
    {
        $this->project(['status' => ProjectStatus::FAILED, 'ai_content' => null]);

        $this->get('/site/ivan-test')
            ->assertNotFound()
            ->assertSee('Не удалось создать сайт');
    }

    public function test_unknown_slug_returns_404(): void
    {
        $this->get('/site/nope')->assertNotFound();
    }
}
