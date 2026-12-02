<?php

namespace App\Filament\Resources\ContentItems\Pages;

use App\Filament\Resources\ContentItems\ContentItemResource;
use App\Services\Content\ContentFormData;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditContentItem extends EditRecord
{
    protected static string $resource = ContentItemResource::class;

    protected function getHeaderActions(): array
    {
        return [ContentItemResource::previewAction()->iconButton(false)->label('Preview'), DeleteAction::make()];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ContentFormData::fill($this->record, $data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            [$itemData, $rest] = ContentFormData::split($data);
            $record->update($itemData);
            ContentFormData::saveRelated($record, $rest);

            return $record;
        });
    }
}
