<?php

namespace App\Services;

use App\DTO\TierSettings;
use App\Enums\SiteBlock;
use App\Enums\SiteTier;
use App\Models\User;

/**
 * Карточки тарифов для Mini App: возможности и лимиты собираются из config/billing.php,
 * поэтому цифры в карточках не расходятся с реальными ограничениями.
 */
readonly class TierShowcaseService
{
    public function __construct(private TierService $tiers, private BillingService $billing) {}

    /**
     * Карточки всех уровней с отметкой текущего уровня пользователя и состоянием кнопки оплаты.
     *
     * @return array{payments_enabled: bool, current: string, cards: list<array<string, mixed>>}
     */
    public function build(?User $user): array
    {
        $current = $this->tiers->userTier($user);
        $paidTier = $this->billing->paidTier($user);
        $paymentsEnabled = $this->billing->paymentsEnabled();
        $cards = [];
        $previous = null;

        foreach (SiteTier::cases() as $tier) {
            $settings = $this->tiers->settings($tier);

            $cards[] = [
                'tier' => $tier->value,
                'label' => $tier->label(),
                'price' => $settings->price,
                'price_label' => $settings->price > 0 ? "{$settings->price} Stars/мес" : 'бесплатно',
                'tagline' => $this->tagline($tier),
                'is_current' => $tier === $current,
                'features' => $this->features($settings, $previous),
                'limits' => $this->plural($settings->maxSites, 'сайт', 'сайта', 'сайтов')
                    .' · '.$this->plural($settings->maxRegenerations, 'перегенерация', 'перегенерации', 'перегенераций'),
                'purchase' => $this->purchase($tier, $paidTier, $paymentsEnabled),
            ];

            $previous = $settings;
        }

        return ['payments_enabled' => $paymentsEnabled, 'current' => $current->value, 'cards' => $cards];
    }

    /**
     * Состояние оплаты уровня: buy/upgrade — кнопка, soon — оплата ещё не включена, null — нечего покупать
     */
    private function purchase(SiteTier $tier, SiteTier $paidTier, bool $paymentsEnabled): ?string
    {
        if (! $this->billing->canPurchase($tier, $paidTier)) {
            return null;
        }

        if (! $paymentsEnabled) {
            return 'soon';
        }

        return $paidTier->isPaid() ? 'upgrade' : 'buy';
    }

    private function tagline(SiteTier $tier): string
    {
        return match ($tier) {
            SiteTier::BASIC => 'Визитка для пробы',
            SiteTier::STANDARD => 'Продавайте и принимайте заявки прямо в Telegram',
            SiteTier::PREMIUM => 'Чтобы вас находили и запоминали',
        };
    }

    /**
     * Список возможностей уровня. «Новое» — то, чего не было на предыдущем уровне.
     *
     * @return list<array{text: string, included: bool, is_new: bool}>
     */
    private function features(TierSettings $settings, ?TierSettings $previous): array
    {
        $paid = $settings->tier->isPaid();
        $hasBlocks = in_array(true, $settings->blocks, true);
        $hadBlocks = $previous !== null && in_array(true, $previous->blocks, true);
        $features = [];

        if ($previous !== null) {
            $features[] = $this->feature("Всё из тарифа «{$previous->tier->label()}»", true);
        } else {
            $features[] = $this->feature('Hero, услуги, о себе, контакты', true);
        }

        $features[] = $this->feature(
            $hasBlocks ? 'Блоки: цены, отзывы, как я работаю, вопросы, график и район' : 'Цены, отзывы, вопросы, галерея',
            $hasBlocks,
            $hasBlocks && ! $hadBlocks,
        );
        $features[] = $this->feature(
            $paid ? "До {$settings->maxServices} услуг с ценой «от»" : "До {$settings->maxServices} услуг",
            true,
            $previous !== null && $settings->maxServices > $previous->maxServices,
        );
        $features[] = $this->feature(
            $settings->allowsPhotos() ? "Фото мастера + до {$settings->maxWorkPhotos()} фото работ" : 'Фото мастера и работ',
            $settings->allowsPhotos(),
            $settings->maxPhotos > ($previous->maxPhotos ?? 0) && $previous !== null,
        );
        $features[] = $this->feature(
            $this->plural(count($settings->themes), 'тема', 'темы', 'тем').($settings->variants ? ', разные варианты вёрстки блоков' : ''),
            true,
            $previous !== null && $settings->variants && ! $previous->variants,
        );

        // Возможности Pro показываются и на младших тарифах (недоступными), чтобы было видно, чем Pro лучше
        if ($settings->aiTheme && ! $settings->designPresets) {
            $features[] = $this->feature('ИИ подбирает тему под нишу', true, true);
        } else {
            $features[] = $this->feature('Дизайн под вашу нишу: цвета, шрифты, стиль', $settings->designPresets, $settings->designPresets);
        }

        $features[] = $this->feature('Эксклюзивное оформление: декор, композиция под нишу, шапка с логотипом', $settings->proDesign, $settings->proDesign);
        $features[] = $this->feature(
            'Блоки «Почему выбирают меня», гарантии и предложение клиенту',
            $settings->allowsBlock(SiteBlock::ADVANTAGES),
            $settings->allowsBlock(SiteBlock::ADVANTAGES),
        );

        $features[] = $this->feature(
            'Форма заявок в Telegram',
            $settings->allowsBlock(SiteBlock::LEAD),
            $previous !== null && ! $previous->allowsBlock(SiteBlock::LEAD),
        );
        $features[] = $this->feature(
            'Премиум-вёрстка: счётчики, карусель и выразительные варианты блоков',
            $settings->premiumVariants,
            $previous !== null && $settings->premiumVariants && ! $previous->premiumVariants,
        );

        $features[] = $this->feature($paid ? 'Без плашки бота' : 'Плашка бота в подвале остаётся', $paid);
        $features[] = $this->feature(
            $settings->seo ? 'Сайт виден в поиске: SEO-мета, og-теги' : 'Индексация в поиске',
            $settings->seo,
            $settings->seo,
        );

        return $features;
    }

    /**
     * @return array{text: string, included: bool, is_new: bool}
     */
    private function feature(string $text, bool $included, bool $isNew = false): array
    {
        return ['text' => $text, 'included' => $included, 'is_new' => $included && $isNew];
    }

    /**
     * Число с русской формой слова: 1 сайт, 2 сайта, 5 сайтов
     */
    private function plural(int $count, string $one, string $few, string $many): string
    {
        $lastTwo = $count % 100;
        $last = $count % 10;

        $word = match (true) {
            $lastTwo >= 11 && $lastTwo <= 14 => $many,
            $last === 1 => $one,
            $last >= 2 && $last <= 4 => $few,
            default => $many,
        };

        return "{$count} {$word}";
    }
}
