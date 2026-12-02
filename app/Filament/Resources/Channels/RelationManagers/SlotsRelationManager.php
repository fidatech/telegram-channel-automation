<?php

namespace App\Filament\Resources\Channels\RelationManagers;

use App\Enums\ContentFormat;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SlotsRelationManager extends RelationManager
{
    protected static string $relationship = 'slots';

    protected static ?string $title = 'Daily publishing times';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TimePicker::make('local_time')->label('Time (channel time zone)')->seconds(false)->required(),
            TextInput::make('label'),
            Select::make('formats')->multiple()->options(ContentFormat::options())->label('Preferred formats'),
            CheckboxList::make('weekdays')->options(['0' => 'Sun', '1' => 'Mon', '2' => 'Tue', '3' => 'Wed', '4' => 'Thu', '5' => 'Fri', '6' => 'Sat'])
                ->columns(7)->helperText('None selected = every day'),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('local_time')->columns([
            TextColumn::make('local_time')->time('H:i')->label('Time'),
            TextColumn::make('label'),
            TextColumn::make('formats')->badge()->formatStateUsing(fn ($state) => str($state)->replace('_', ' ')),
            IconColumn::make('is_active')->boolean(),
        ])->headerActions([CreateAction::make()])->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
