<?php

namespace App\Filament\Resources\ImageProviders;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\ImageProviders\Pages;
use App\Models\AuditLog;
use App\Models\ImageProvider;
use App\Services\Images\BudgetGuard;
use App\Services\Images\ImageProcessor;
use App\Services\Images\ImageRequest;
use App\Services\Images\ProviderFactory;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Storage;
use Throwable;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ImageProviderResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'providers.manage';

    protected static ?string $model = ImageProvider::class;

    protected static ?string $navigationLabel = 'Image AI providers';

    protected static string|UnitEnum|null $navigationGroup = 'Media & AI';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    public const DRIVERS = ProviderFactory::DRIVERS;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Provider')->columns(2)->schema([
                TextInput::make('name')->required(),
                Select::make('driver')->options(ProviderFactory::options())->required()->live(),
                TextInput::make('account_label')->label('Account'),
                TextInput::make('model')->label('Model ID')
                    ->placeholder(fn (Get $get) => isset(ProviderFactory::DRIVERS[$get('driver')]) ? (new (ProviderFactory::DRIVERS[$get('driver')][0])(new ImageProvider))->defaultModel() : null)
                    ->helperText('Empty = the adapter default shown. Check the provider’s current model list.'),
                TextInput::make('settings.account_id')->label('Cloudflare Account ID')->visible(fn (Get $get) => $get('driver') === 'cloudflare')
                    ->helperText('Cloudflare dashboard → Workers AI → "Use REST API". The token needs the Workers AI permission.'),
                TextInput::make('settings.steps')->label('Steps')->numeric()->minValue(1)->maxValue(50)->placeholder('4')
                    ->visible(fn (Get $get) => in_array($get('driver'), ['cloudflare', 'together', 'aihorde'], true)),
                TextInput::make('settings.max_side')->label('Largest side (px)')->numeric()->minValue(256)->maxValue(2048)->placeholder('1024')
                    ->visible(fn (Get $get) => $get('driver') === 'aihorde')
                    ->helperText('Without a key AI Horde draws at most 576 px; the app enlarges it to 1080.'),
                Select::make('settings.quality')->label('Quality')->options(['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'])
                    ->visible(fn (Get $get) => $get('driver') === 'openai'),
                TextInput::make('endpoint')->url()->label('Endpoint (optional)'),
                TextInput::make('api_key')->password()->revealable()->label('API key')
                    ->dehydrated(fn ($state) => filled($state))
                    ->helperText(fn (Get $get) => $get('driver') === 'aihorde'
                        ? 'Optional. Without a key AI Horde works anonymously (slow, small images). A free key from aihorde.net/register is faster. Stored encrypted.'
                        : 'Stored encrypted. Leave empty to keep the current key.'),
            ]),
            Section::make('Limits and cost')->columns(3)->schema([
                Toggle::make('is_free')->label('Free tier'),
                TextInput::make('cost_per_image')->numeric()->prefix('$')->helperText('Empty = unknown (needs approval)'),
                TextInput::make('priority')->numeric()->default(10)->helperText('Lower is tried first'),
                TextInput::make('max_concurrency')->numeric()->default(2),
                TextInput::make('daily_quota')->numeric()->label('Images per day'),
                TextInput::make('monthly_quota')->numeric()->label('Images per month'),
                TextInput::make('daily_budget')->numeric()->prefix('$'),
                TextInput::make('monthly_budget')->numeric()->prefix('$'),
                TextInput::make('timeout_seconds')->numeric()->default(120),
            ]),
            Toggle::make('enabled')->helperText('Paid providers stay off until you enable them here.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('priority')->columns([
            TextColumn::make('name'),
            TextColumn::make('driver')->formatStateUsing(fn ($state) => self::DRIVERS[$state][1] ?? $state),
            TextColumn::make('usage')->label('Today')->state(function (ImageProvider $record) {
                [$d] = app(BudgetGuard::class)->usage($record);

                return $d['n'].($record->daily_quota ? ' / '.$record->daily_quota : '').' images';
            }),
            TextColumn::make('model')->placeholder('—'),
            IconColumn::make('is_free')->boolean()->label('Free'),
            TextColumn::make('cost_per_image')->money('usd')->placeholder(fn (ImageProvider $record) => $record->is_free ? 'free' : 'unknown'),
            TextColumn::make('daily_quota')->placeholder('—'),
            IconColumn::make('enabled')->boolean(),
        ])->recordActions([
            Action::make('test')->label('Test')->icon(Heroicon::OutlinedBeaker)
                ->requiresConfirmation()
                ->modalDescription(fn (ImageProvider $record) => 'Sends ONE real image request'.($record->is_free ? '.' : ' ('.($record->cost_per_image !== null ? 'about $'.$record->cost_per_image : 'price unknown').').'))
                ->action(function (ImageProvider $record) {
                    try {
                        $adapter = app(ProviderFactory::class)->make($record);
                        $prompt = 'A brass compass on a dark charcoal desk under warm golden lamp light, cinematic, minimal. No text, no letters.';
                        $started = microtime(true);
                        $result = $adapter->generate(new ImageRequest($prompt, 'text, watermark', $record->model ?: $adapter->defaultModel(), 1024, 1024));
                        $path = 'provider-tests/provider-'.$record->id.'-'.now()->format('His').'.jpg';
                        Storage::disk('public')->put($path, app(ImageProcessor::class)->fit($result->bytes, 1080, 1080));
                        AuditLog::record('images.provider_tested', $record, ['ok' => true]);
                        Notification::make()->title($record->name.' works')->body('Image in '.round(microtime(true) - $started, 1).' s.')->success()
                            ->actions([Action::make('open')->label('Open image')->url(Storage::disk('public')->url($path), shouldOpenInNewTab: true)])
                            ->persistent()->send();
                    } catch (Throwable $e) {
                        AuditLog::record('images.provider_tested', $record, ['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 300)]);
                        Notification::make()->title('Test failed')->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            EditAction::make(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListImageProviders::route('/'),
            'create' => Pages\CreateImageProvider::route('/create'),
            'edit' => Pages\EditImageProvider::route('/{record}/edit'),
        ];
    }
}
