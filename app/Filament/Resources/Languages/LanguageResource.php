<?php

namespace App\Filament\Resources\Languages;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\Languages\Pages;
use App\Models\Language;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class LanguageResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'settings.manage';

    protected static ?string $model = Language::class;

    protected static string|UnitEnum|null $navigationGroup = 'Brand';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(3)->columnSpanFull()->schema([
                TextInput::make('name')->required(),
                TextInput::make('native_name')->required(),
                TextInput::make('code')->label('Code (BCP-47)')->required()->unique(ignoreRecord: true)->placeholder('ps, fa-AF, en'),
                TextInput::make('suffix')->label('ID suffix')->required()->maxLength(4)->unique(ignoreRecord: true)->placeholder('PS'),
                Select::make('direction')->options(['rtl' => 'Right to left', 'ltr' => 'Left to right'])->required(),
                TextInput::make('sort')->numeric()->default(0),
            ]),
            Textarea::make('writing_instructions')->label('Tone, vocabulary and style rules')->rows(5)->columnSpanFull(),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->columns([
            TextColumn::make('name'),
            TextColumn::make('native_name'),
            TextColumn::make('code')->fontFamily('mono'),
            TextColumn::make('suffix')->fontFamily('mono'),
            TextColumn::make('direction')->badge(),
            IconColumn::make('is_active')->boolean(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLanguages::route('/'),
            'create' => Pages\CreateLanguage::route('/create'),
            'edit' => Pages\EditLanguage::route('/{record}/edit'),
        ];
    }
}
