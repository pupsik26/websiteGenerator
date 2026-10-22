<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Project extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'slug',
        'raw_data',
        'ai_content',
        'theme',
        'layout',
        'status',
        'generation_error',
        'is_premium',
    ];

    protected function casts(): array
    {
        return [
            'raw_data' => 'array',
            'ai_content' => 'array',
            'layout' => 'array',
            'is_premium' => 'boolean',
            'status' => ProjectStatus::class,
            'theme' => ProjectTheme::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function businessCard(): HasOne
    {
        return $this->hasOne(BusinessCard::class);
    }

    /**
     * ✅ Современный синтаксис аксессора (Laravel 9+)
     * Позволяет обращаться к $project->url как к обычному свойству
     */
    protected function url(): Attribute
    {
        return Attribute::make(
            get: fn () => url("/site/{$this->slug}"),
        );
    }

    public const array SECTIONS = ['hero', 'services', 'about', 'contacts'];

    /**
     * Блоки сайта в порядке из layout. Варианты вида "hero-b" сводятся к "hero",
     * неизвестные блоки отбрасываются, контакты выводятся всегда.
     *
     * @return list<string>
     */
    public function sections(): array
    {
        $sections = collect($this->layout ?: self::SECTIONS)
            ->map(fn ($block) => explode('-', (string) $block)[0])
            ->filter(fn (string $block) => in_array($block, self::SECTIONS, true))
            ->unique()
            ->values();

        if (! $sections->contains('contacts')) {
            $sections->push('contacts');
        }

        return $sections->all();
    }

    /**
     * Ссылка tel: без пробелов, скобок и дефисов
     */
    protected function phoneUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => 'tel:'.preg_replace('/[^\d+]/', '', (string) ($this->raw_data['phone'] ?? '')),
        );
    }

    /**
     * Ссылка на мессенджер: Telegram-ник → t.me, номер телефона → WhatsApp (wa.me).
     * null — если ссылку построить нельзя (тогда выводим просто текст).
     */
    protected function messengerUrl(): Attribute
    {
        return Attribute::make(get: function (): ?string {
            $messenger = trim((string) ($this->raw_data['messenger'] ?? ''));

            if (preg_match('/^@?([A-Za-z][A-Za-z0-9_]{4,31})$/', $messenger, $m)) {
                return 'https://t.me/'.$m[1];
            }

            $digits = preg_replace('/\D+/', '', $messenger);

            // Российский номер с 8 в начале → международный формат с 7
            if (strlen($digits) === 11 && str_starts_with($digits, '8')) {
                $digits = '7'.substr($digits, 1);
            }

            if (strlen($digits) >= 10 && strlen($digits) <= 15) {
                return 'https://wa.me/'.$digits;
            }

            return null;
        });
    }

    /**
     * ✅ Строгая типизация Builder для автодополнения в IDE
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', ProjectStatus::PENDING);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', ProjectStatus::COMPLETED);
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', ProjectStatus::FAILED);
    }

    /**
     * Хелпер-методы для чистой логики в Blade и контроллерах
     */
    public function isCompleted(): bool
    {
        return $this->status === ProjectStatus::COMPLETED;
    }

    public function isGenerating(): bool
    {
        return $this->status === ProjectStatus::GENERATING;
    }

    public function isFailed(): bool
    {
        return $this->status === ProjectStatus::FAILED;
    }
}
