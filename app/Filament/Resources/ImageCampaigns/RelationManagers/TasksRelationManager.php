<?php

namespace App\Filament\Resources\ImageCampaigns\RelationManagers;

use App\Models\ImageGenerationTask;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    public function table(Table $table): Table
    {
        return $table->poll('10s')->modifyQueryUsing(fn ($query) => $query->with(['contentItem', 'provider', 'media']))
            ->columns([
                TextColumn::make('contentItem.code')->label('Post')->fontFamily('mono'),
                ImageColumn::make('image')->state(fn (ImageGenerationTask $record) => $record->media?->url())->square()->imageSize(48),
                TextColumn::make('contentItem.topic')->label('Topic')->limit(60)->wrap(),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'generated' => 'success', 'failed' => 'danger', 'waiting_quota', 'paused' => 'warning', 'processing' => 'info', default => 'gray',
                }),
                TextColumn::make('provider.name')->label('Provider'),
                TextColumn::make('attempts'),
                TextColumn::make('last_error')->label('Note')->limit(80)->wrap()->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->options([
                'pending' => 'Queued', 'processing' => 'Running', 'generated' => 'Done', 'failed' => 'Failed',
                'waiting_quota' => 'Waiting for quota', 'skipped' => 'Skipped', 'paused' => 'Paused', 'cancelled' => 'Cancelled',
            ])]);
    }
}
