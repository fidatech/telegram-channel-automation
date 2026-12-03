<?php

namespace App\Filament\Support;

use App\Models\ImageGenerationCampaign;
use App\Models\ImageProvider;
use App\Models\Setting;
use App\Services\Images\ImageGenerationService;
use App\Services\Images\ProviderFactory;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Throwable;

/** The provider/options form and the live estimate shared by the single, bulk and preset "Generate" actions. */
class ImageGenerationForm
{
    /** @param  Closure(Get): Collection  $items  resolves the topics for the current form state */
    public static function schema(Closure $items, bool $single = false): array
    {
        return [
            Grid::make(2)->schema([
                Select::make('provider')->label('AI provider')->required()->live()
                    ->options(fn () => ImageProvider::where('enabled', true)->orderBy('priority')->get()
                        ->mapWithKeys(fn ($p) => [$p->id => $p->name.' — '.($p->is_free ? 'free' : ($p->cost_per_image !== null ? '$'.rtrim(rtrim(number_format((float) $p->cost_per_image, 4), '0'), '.').'/image' : 'price unknown'))]))
                    ->default(fn () => Setting::get('default_image_provider_id') ?? ImageProvider::where('enabled', true)->orderBy('priority')->value('id'))
                    ->helperText(fn () => ImageProvider::where('enabled', true)->exists() ? null : 'No enabled provider yet: add one in Media & AI → Image AI providers.'),
                TextInput::make('model')->label('Model (optional)')->placeholder(fn (Get $get) => self::defaultModel($get('provider'))),
                Select::make('size')->options([
                    '1080x1080' => '1080 × 1080 (square)', '1080x1350' => '1080 × 1350 (portrait)',
                    '1200x628' => '1200 × 628 (landscape)', '1080x1920' => '1080 × 1920 (story / reel)',
                ])->default(Setting::get('default_image_size', '1080x1080'))->required(),
                Select::make('variations')->options([1 => '1', 2 => '2', 3 => '3', 4 => '4'])->default(1)->live()
                    ->label('Variations per topic'),
            ]),
            Textarea::make('prompt_suffix')->label('Add to every prompt (optional)')->rows(2)
                ->placeholder('e.g. warmer light, more negative space at the top'),
            Grid::make(2)->schema([
                Toggle::make('replace')->label($single ? 'Make a new image even if one exists' : 'Also regenerate topics that already have an image')
                    ->default($single)->live(),
                Toggle::make('auto_approve')->label('Approve the result automatically')->default((bool) Setting::get('image_auto_approve', false)),
                Toggle::make('allow_fallback')->label('Use the next provider if this one fails or hits its quota')->default(true),
                Toggle::make('allow_unknown_cost')->label('Allow a paid provider with unknown price')->default(false)
                    ->visible(fn (Get $get) => ($p = ImageProvider::find($get('provider'))) && ! $p->is_free && $p->cost_per_image === null),
            ]),
            Html::make(fn (Get $get) => new HtmlString(self::summary($items($get), $get))),
        ];
    }

    public static function summary(Collection $items, Get $get): string
    {
        $provider = ImageProvider::find($get('provider'));
        if (! $provider) {
            return '';
        }
        $e = app(ImageGenerationService::class)->estimate($items, $provider, (bool) $get('replace'), (int) ($get('variations') ?: 1));
        $cost = $e['cost'] === null ? '<b style="color:#f59e0b">unknown</b>' : ($e['cost'] == 0 ? 'free' : '$'.number_format($e['cost'], 4));
        $quota = $e['remaining_quota'] === null ? 'not set' : $e['remaining_quota'].' images';
        $rows = [
            ['Topics selected (Pashto + Dari share one image)', $e['topics']],
            ['Without an image', $e['missing']],
            ['Already have an image'.($e['skipped'] ? ' — skipped' : ' — will get a new one'), $e['existing']],
            ['Image requests', $e['requests']],
            ['Estimated cost', $cost],
            ['Remaining quota today', $quota],
        ];
        $html = '<table style="width:100%;font-size:.85rem">'.collect($rows)->map(fn ($r) => "<tr><td style='padding:2px 0;color:#9a9aa0'>{$r[0]}</td><td style='text-align:end'>{$r[1]}</td></tr>")->implode('').'</table>';
        if ($e['too_many']) {
            $html .= '<p style="color:#ef4444">At most 100 topics per campaign.</p>';
        }

        return $html;
    }

    public static function start(Collection $items, array $data, string $trigger = 'manual'): ?ImageGenerationCampaign
    {
        try {
            $provider = ImageProvider::findOrFail($data['provider']);
            $campaign = app(ImageGenerationService::class)->createCampaign($items, $provider, [
                'model' => $data['model'] ?? null,
                'size' => $data['size'] ?? null,
                'variations' => $data['variations'] ?? 1,
                'prompt_suffix' => $data['prompt_suffix'] ?? null,
                'replace' => $data['replace'] ?? false,
                'auto_approve' => $data['auto_approve'] ?? false,
                'allow_fallback' => $data['allow_fallback'] ?? true,
                'allow_unknown_cost' => $data['allow_unknown_cost'] ?? false,
            ], $trigger);
            $counts = $campaign->counts();
            Notification::make()->title('Image generation started')
                ->body(($counts['pending'] ?? 0).' queued, '.($counts['skipped'] ?? 0).' skipped. Progress: Media & AI → Image campaigns.')
                ->success()->send();

            return $campaign;
        } catch (Throwable $e) {
            Notification::make()->title('Not started')->body($e->getMessage())->danger()->persistent()->send();

            return null;
        }
    }

    private static function defaultModel($providerId): ?string
    {
        $p = ImageProvider::find($providerId);
        if (! $p) {
            return null;
        }
        try {
            return $p->model ?: app(ProviderFactory::class)->make($p)->defaultModel();
        } catch (Throwable) {
            return null;
        }
    }
}
