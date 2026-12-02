<?php

namespace App\Filament\Resources\ContentItems\Pages;

use App\Filament\Resources\ContentItems\ContentItemResource;
use App\Models\Brand;
use App\Models\ContentItem;
use App\Services\Content\ContentFormData;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateContentItem extends CreateRecord
{
    protected static string $resource = ContentItemResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $brand = Brand::orderBy('id')->firstOrFail();
            $last = ContentItem::withTrashed()->where('brand_id', $brand->id)->lockForUpdate()->max('code');
            $next = $last ? ((int) substr($last, strlen($brand->code_prefix) + 1)) + 1 : 1;
            [$itemData, $rest] = ContentFormData::split($data);
            $item = ContentItem::create($itemData + ['brand_id' => $brand->id, 'code' => $brand->canonicalCode($next)]);
            ContentFormData::saveRelated($item, $rest);

            return $item;
        });
    }
}
