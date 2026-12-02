<?php

namespace App\Filament\Resources\ContentImports;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\ContentImports\Pages;
use App\Models\ContentImport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Html;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use UnitEnum;

class ContentImportResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'content.import';

    protected static ?string $editPermission = 'never';

    protected static ?string $model = ContentImport::class;

    protected static ?string $navigationLabel = 'Imports';

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('file')->formatStateUsing(fn ($state) => basename($state)),
            TextColumn::make('status')->badge()->color(fn ($state) => match ($state) { 'completed' => 'success', 'running' => 'info', default => 'warning' }),
            TextColumn::make('items_total')->label('Items'),
            TextColumn::make('items_created')->label('Created'),
            TextColumn::make('items_updated')->label('Updated'),
            TextColumn::make('items_skipped')->label('Unchanged'),
            TextColumn::make('items_failed')->label('Failed')->color(fn ($state) => $state ? 'danger' : null),
            TextColumn::make('updated_at')->since(),
        ])->recordActions([
            Action::make('report')->icon(Heroicon::OutlinedDocumentText)->visible(fn ($record) => filled($record->report))
                ->modalSubmitAction(false)
                ->schema(fn ($record) => [Html::make(new HtmlString('<pre style="white-space:pre-wrap;direction:ltr">'.e(json_encode($record->report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)).'</pre>'))]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListContentImports::route('/')];
    }
}
