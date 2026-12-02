<?php

namespace App\Filament\Widgets;

use App\Models\Category;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class CategoryCoverage extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Library coverage by category';

    public function table(Table $table): Table
    {
        return $table
            ->query(Category::query()->whereNull('parent_id')->withCount('contentItems'))
            ->defaultSort('sort')
            ->paginated([10, 25, 60])
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('content_items_count')->label('Topics')->sortable(),
                TextColumn::make('target_count')->label('Target')->sortable(),
                TextColumn::make('coverage')->label('Coverage')
                    ->state(fn (Category $record) => $record->target_count ? round($record->content_items_count / $record->target_count * 100, 1).'%' : '—'),
            ]);
    }
}
