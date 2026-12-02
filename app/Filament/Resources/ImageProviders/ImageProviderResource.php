<?php

namespace App\Filament\Resources\ImageProviders;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\ImageProviders\Pages;
use App\Models\ImageProvider;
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

    public const DRIVERS = [
        'gemini' => 'Google Gemini / Imagen',
        'openai' => 'OpenAI Images',
        'cloudflare' => 'Cloudflare Workers AI',
        'together' => 'Together AI',
        'fal' => 'fal.ai',
        'replicate' => 'Replicate',
        'huggingface' => 'Hugging Face Inference',
        'stability' => 'Stability AI',
        'comfyui' => 'Local ComfyUI',
        'openai_compatible' => 'Other OpenAI-compatible API',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Provider')->columns(2)->schema([
                TextInput::make('name')->required(),
                Select::make('driver')->options(self::DRIVERS)->required()
                    ->helperText('Generation through these adapters arrives in Phase 4. Export/import of prompts works without any provider.'),
                TextInput::make('account_label')->label('Account'),
                TextInput::make('model')->label('Model ID')->helperText('Editable; check the provider’s current model list.'),
                TextInput::make('endpoint')->url()->label('Endpoint (optional)'),
                TextInput::make('api_key')->password()->revealable()->label('API key')
                    ->dehydrated(fn ($state) => filled($state))->helperText('Stored encrypted. Leave empty to keep the current key.'),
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
            TextColumn::make('driver')->formatStateUsing(fn ($state) => self::DRIVERS[$state] ?? $state),
            TextColumn::make('model')->placeholder('—'),
            IconColumn::make('is_free')->boolean()->label('Free'),
            TextColumn::make('cost_per_image')->money('usd')->placeholder('unknown'),
            TextColumn::make('daily_quota')->placeholder('—'),
            IconColumn::make('enabled')->boolean(),
        ])->recordActions([EditAction::make()]);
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
