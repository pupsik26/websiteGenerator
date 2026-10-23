<?php

namespace Tests\Feature;

use App\Enums\SiteIcon;
use App\Models\Project;
use Database\Seeders\DesignPresetDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesignPresetDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_one_ready_pro_site_per_preset_and_is_idempotent(): void
    {
        $this->seed(DesignPresetDemoSeeder::class);
        $this->seed(DesignPresetDemoSeeder::class);

        $presetKeys = array_keys(config('design_presets.presets'));
        $projects = Project::where('slug', 'like', DesignPresetDemoSeeder::SLUG_PREFIX.'%')
            ->where('slug', 'not like', DesignPresetDemoSeeder::BUSINESS_SLUG_PREFIX.'%')
            ->get();

        $this->assertCount(count($presetKeys), $projects);
        $this->assertEqualsCanonicalizing($presetKeys, $projects->pluck('design_preset')->all());
        $this->assertTrue($projects->every(fn (Project $project): bool => $project->isCompleted()));
        $this->assertSame(count(DesignPresetDemoSeeder::BUSINESS_TWINS), Project::where('slug', 'like', DesignPresetDemoSeeder::BUSINESS_SLUG_PREFIX.'%')->count());
    }

    public function test_demo_sites_render_with_their_preset_and_paid_blocks(): void
    {
        $this->seed(DesignPresetDemoSeeder::class);

        $this->get('/site/demo-tech-repair')
            ->assertOk()
            ->assertSee('<body data-style="sharp" data-decor="blueprint">', false)
            ->assertSee('Заменим экран телефона за 40 минут')
            ->assertSee('Частые вопросы')
            ->assertDontSee('за 1 минуту');
    }

    public function test_demo_services_use_only_service_icons(): void
    {
        $this->seed(DesignPresetDemoSeeder::class);

        $icons = Project::where('slug', 'like', DesignPresetDemoSeeder::SLUG_PREFIX.'%')->get()
            ->flatMap(fn (Project $project): array => array_column($project->ai_content['services'], 'icon'))
            ->unique()
            ->all();

        $this->assertSame([], array_values(array_diff($icons, SiteIcon::serviceKeys())));
    }

    public function test_business_twin_has_same_texts_without_pro_design(): void
    {
        $this->seed(DesignPresetDemoSeeder::class);

        $this->get('/site/demo-renovation')
            ->assertOk()
            ->assertSee('class="pro-header"', false)
            ->assertSee('Почему выбирают нашу бригаду');

        $this->get('/site/demo-biz-renovation')
            ->assertOk()
            ->assertSee('Ремонт квартиры под ключ по смете, которая не растёт')
            ->assertDontSee('class="pro-header"', false)
            ->assertDontSee('data-decor', false)
            ->assertDontSee('Почему выбирают нашу бригаду');
    }
}
