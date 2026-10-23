<?php

namespace Tests\Feature;

use App\Enums\AnalyticsEventType;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteTier;
use App\Jobs\SendTelegramMessageJob;
use App\Models\AnalyticsEvent;
use App\Models\Project;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Telegram\Bot\Api;
use Tests\TestCase;

class SiteLeadTest extends TestCase
{
    use RefreshDatabase;

    private function project(SiteTier $tier = SiteTier::STANDARD, ProjectStatus $status = ProjectStatus::COMPLETED): Project
    {
        $user = User::create(['name' => 'Иван', 'telegram_id' => 817523376, 'first_name' => 'Иван']);

        return Project::create([
            'user_id' => $user->id,
            'slug' => 'ivan-test',
            'tier' => $tier,
            'raw_data' => ['name' => 'Иван', 'niche' => 'ремонт', 'services' => [['title' => 'Плитка']], 'phone' => '+79991234567', 'city' => 'Москва'],
            'ai_content' => [
                'hero' => ['headline' => 'Ремонт', 'subheadline' => 'Под ключ', 'cta_button' => 'Позвонить'],
                'services' => [['title' => 'Плитка', 'description' => 'Описание', 'icon' => 'wrench']],
                'about' => ['title' => 'Обо мне', 'text' => 'Работаю давно'],
            ],
            'theme' => ProjectTheme::OCEAN,
            'layout' => ['hero', 'services', 'about', 'contacts'],
            'status' => $status,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function lead(array $overrides = [])
    {
        return $this->postJson('/api/sites/ivan-test/lead', array_merge([
            'name' => 'Анна',
            'phone' => '+7 999 123-45-67',
            'message' => 'Нужен ремонт ванной',
            'consent' => true,
        ], $overrides));
    }

    public function test_lead_is_sent_to_site_owner_in_telegram_and_recorded_without_personal_data(): void
    {
        config(['billing.test_tier' => 'standard']);
        $project = $this->project();
        $this->mock(TelegramService::class)
            ->shouldReceive('sendLeadMessage')
            ->once()
            ->with(817523376, ['site' => 'Иван, ремонт', 'name' => 'Анна', 'phone' => '+7 999 123-45-67', 'message' => 'Нужен ремонт ванной']);

        $this->lead()->assertOk()->assertJson(['success' => true]);

        $event = AnalyticsEvent::where('type', AnalyticsEventType::LEAD_RECEIVED->value)->sole();
        $this->assertSame($project->id, $event->project_id);
        $this->assertStringNotContainsString('Анна', json_encode($event->payload));
        $this->assertStringNotContainsString('999', json_encode($event->payload));
    }

    public function test_lead_message_text_has_site_name_phone_and_optional_message(): void
    {
        $api = Mockery::mock(Api::class);
        $api->shouldReceive('sendMessage')->once()->with(Mockery::on(fn (array $params) => $params['chat_id'] === 5
            && str_starts_with($params['text'], 'Новая заявка с сайта Иван, ремонт')
            && str_contains($params['text'], 'Имя: Анна')
            && str_contains($params['text'], 'Телефон: +7 999')
            && str_contains($params['text'], 'Сообщение: Привет')));
        $api->shouldReceive('sendMessage')->once()->with(Mockery::on(fn (array $params) => ! str_contains($params['text'], 'Сообщение:')));

        $service = new TelegramService($api);
        $service->sendLeadMessage(5, ['site' => 'Иван, ремонт', 'name' => 'Анна', 'phone' => '+7 999', 'message' => 'Привет']);
        $service->sendLeadMessage(5, ['site' => 'Иван, ремонт', 'name' => 'Анна', 'phone' => '+7 999', 'message' => null]);
    }

    public function test_message_is_optional_and_job_is_queued_with_retries(): void
    {
        config(['billing.test_tier' => 'premium']);
        Queue::fake();
        $this->project(SiteTier::PREMIUM);

        $this->lead(['message' => null])->assertOk();

        Queue::assertPushed(SendTelegramMessageJob::class, fn (SendTelegramMessageJob $job) => $job->type === SendTelegramMessageJob::LEAD
            && $job->chatId === 817523376 && $job->lead['message'] === null);
    }

    public function test_filled_honeypot_looks_like_success_but_sends_nothing(): void
    {
        config(['billing.test_tier' => 'standard']);
        Queue::fake();
        $this->project();

        $this->lead(['website' => 'http://spam.example'])->assertOk();

        Queue::assertNothingPushed();
        $this->assertSame(0, AnalyticsEvent::count());
    }

    public function test_lead_is_validated(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['billing.test_tier' => 'standard']);
        Queue::fake();
        $this->project();

        $this->lead(['name' => ''])->assertJsonValidationErrors('name');
        $this->lead(['phone' => 'abc'])->assertJsonValidationErrors('phone');
        $this->lead(['message' => str_repeat('я', 1001)])->assertJsonValidationErrors('message');
        $this->lead(['consent' => false])->assertJsonValidationErrors('consent');
        Queue::assertNothingPushed();
    }

    public function test_basic_visible_tier_has_no_lead_form_and_rejects_leads(): void
    {
        Queue::fake();
        $this->project(SiteTier::BASIC);

        $this->get('/site/ivan-test')->assertOk()->assertDontSee('data-lead-form', false);
        $this->lead()->assertNotFound();
        Queue::assertNothingPushed();
    }

    public function test_site_downgraded_to_basic_stops_accepting_leads(): void
    {
        Queue::fake();
        $this->project(SiteTier::STANDARD);

        $this->lead()->assertNotFound();
        Queue::assertNothingPushed();
    }

    public function test_unfinished_or_unknown_site_does_not_accept_leads(): void
    {
        config(['billing.test_tier' => 'standard']);
        $this->project(SiteTier::STANDARD, ProjectStatus::PENDING);

        $this->lead()->assertNotFound();
        $this->postJson('/api/sites/missing/lead', ['name' => 'А', 'phone' => '+79990000000', 'consent' => true])->assertNotFound();
    }

    public function test_standard_site_shows_lead_form_before_contacts(): void
    {
        config(['billing.test_tier' => 'standard']);
        $this->project(SiteTier::STANDARD);

        $html = $this->get('/site/ivan-test')->assertOk()->assertSee('Оставить заявку')->getContent();

        $this->assertLessThan(strpos($html, 'Свяжитесь со мной'), strpos($html, 'data-lead-form'));
    }

    public function test_premium_site_shows_lead_form(): void
    {
        config(['billing.test_tier' => 'premium']);
        $this->project(SiteTier::PREMIUM);

        $this->get('/site/ivan-test')->assertOk()->assertSee('data-lead-form', false);
    }

    public function test_leads_are_throttled_per_ip(): void
    {
        config(['billing.test_tier' => 'standard']);
        Queue::fake();
        $this->project();

        $this->lead()->assertOk();
        $this->lead()->assertOk();
        $this->lead()->assertStatus(429);
        Queue::assertPushed(SendTelegramMessageJob::class, 2);
    }

    public function test_lead_form_has_consent_linking_to_site_privacy_policy(): void
    {
        config(['billing.test_tier' => 'standard']);
        $this->project();

        $this->get('/site/ivan-test')
            ->assertSee('name="consent"', false)
            ->assertSee(route('site.privacy', 'ivan-test'), false);
        $this->get('/site/ivan-test/privacy')
            ->assertOk()
            ->assertSee('Политика обработки персональных данных')
            ->assertSee('не хранит имя, телефон и текст заявки')
            ->assertHeader('X-Robots-Tag', 'noindex');
        $this->get('/site/missing/privacy')->assertNotFound();
    }
}
