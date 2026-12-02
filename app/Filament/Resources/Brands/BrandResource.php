<?php

namespace App\Filament\Resources\Brands;

use App\Filament\Concerns\GuardedByPermission;
use App\Filament\Resources\Brands\Pages;
use App\Models\Brand;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BrandResource extends Resource
{
    use GuardedByPermission;

    protected static string $viewPermission = 'settings.manage';

    protected static ?string $model = Brand::class;

    protected static string|UnitEnum|null $navigationGroup = 'Brand';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identity')->columns(2)->schema([
                TextInput::make('name')->required(),
                TextInput::make('slug')->required()->alphaDash()->unique(ignoreRecord: true),
                TextInput::make('niche')->required()->default('psychology'),
                TextInput::make('code_prefix')->label('ID prefix')->required()->maxLength(6)->alpha()->unique(ignoreRecord: true)
                    ->helperText('DP → DP-000001. Do not change after content exists.'),
                Textarea::make('description')->rows(2)->columnSpanFull(),
                FileUpload::make('logo_path')->label('Logo')->image()->disk('public')->directory('brands')->maxSize(2048),
                Toggle::make('is_active')->default(true),
            ]),
            Section::make('Colours')->columns(4)->schema([
                ColorPicker::make('colors.primary')->label('Gold'),
                ColorPicker::make('colors.dark')->label('Dark'),
                ColorPicker::make('colors.ivory')->label('Ivory'),
                ColorPicker::make('colors.accent')->label('Accent'),
            ]),
            Section::make('Editorial and image rules')->schema([
                Textarea::make('settings.editorial_rules')->label('Editorial rules for writers and AI')->rows(4),
                Textarea::make('settings.image_instructions')->label('Brand image instructions (added to every image prompt)')->rows(3),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('niche'),
            TextColumn::make('code_prefix')->label('Prefix')->fontFamily('mono'),
            TextColumn::make('content_items_count')->counts('contentItems')->label('Topics'),
            TextColumn::make('channels_count')->counts('channels')->label('Channels'),
            IconColumn::make('is_active')->boolean(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBrands::route('/'),
            'create' => Pages\CreateBrand::route('/create'),
            'edit' => Pages\EditBrand::route('/{record}/edit'),
        ];
    }
}
