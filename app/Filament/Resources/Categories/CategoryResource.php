<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\Categories\Pages;
use App\Models\Brand;
use App\Models\Category;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class CategoryResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'content.view';

    protected static ?string $editPermission = 'content.approve';

    protected static ?string $model = Category::class;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->columnSpanFull()->schema([
                Select::make('brand_id')->relationship('brand', 'name')->required()->default(fn () => Brand::value('id')),
                Select::make('parent_id')->label('Parent (empty = main category)')->searchable()
                    ->options(fn () => Category::whereNull('parent_id')->orderBy('sort')->pluck('name', 'id')),
                TextInput::make('name')->required()->maxLength(120)
                    ->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $get) => $get('slug') ? null : $set('slug', Str::slug($state))),
                TextInput::make('slug')->required()->alphaDash()->maxLength(120),
                TextInput::make('name_ps')->label('Name in Pashto')->extraInputAttributes(['dir' => 'rtl']),
                TextInput::make('name_fa')->label('Name in Dari')->extraInputAttributes(['dir' => 'rtl']),
                TextInput::make('target_count')->label('Topic target')->numeric()->minValue(0)->default(0),
                TextInput::make('sort')->numeric()->default(0),
            ]),
            Textarea::make('description')->rows(2)->columnSpanFull(),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['contentItems', 'children']))
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->searchable()->description(fn (Category $record) => $record->parent?->name),
                TextColumn::make('children_count')->label('Subcategories'),
                TextColumn::make('content_items_count')->label('Topics')->sortable(),
                TextColumn::make('target_count')->label('Target')->sortable(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('main')->label('Level')->trueLabel('Main categories')->falseLabel('Subcategories')
                    ->queries(true: fn ($query) => $query->whereNull('parent_id'), false: fn ($query) => $query->whereNotNull('parent_id'))
                    ->default(true),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategories::route('/'),
            'create' => Pages\CreateCategory::route('/create'),
            'edit' => Pages\EditCategory::route('/{record}/edit'),
        ];
    }
}
