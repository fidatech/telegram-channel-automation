<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Services\Media\ImageImporter;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Throwable;
use UnitEnum;

/** Upload images generated outside the app (files or ZIP, up to 100), preview the matching, then import. */
class ImportImages extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = 'Media & AI';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.import-images';

    public ?array $data = [];

    /** Visible preview rows (no server paths: Livewire state can be edited in the browser). */
    public array $rows = [];

    #[Locked]
    public string $token = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('media.manage');
    }

    public function mount(): void
    {
        $this->form->fill(['replace' => false, 'approve' => true]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            FileUpload::make('files')->label('Images or ZIP files')->multiple()->maxFiles(100)
                ->disk('local')->directory('upload-tmp')->visibility('private')->preserveFilenames()
                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp', 'application/zip', 'application/x-zip-compressed'])
                ->maxSize(200 * 1024)
                ->helperText('Name files by post id, e.g. DP-000123-BASE.png. A ZIP may contain up to 100 images.'),
            Grid::make(2)->schema([
                Toggle::make('approve')->label('Approve imported images'),
                Toggle::make('replace')->label('Replace images that are already approved')
                    ->helperText('Old images are kept in the history.'),
            ]),
        ]);
    }

    public function analyze(ImageImporter $importer): void
    {
        $state = $this->form->getState();
        $files = collect($state['files'] ?? [])->map(fn ($p) => [
            'path' => Storage::disk('local')->path($p),
            'name' => basename($p),
            'tmp' => $p,
        ])->values()->all();
        if (! $files) {
            Notification::make()->title('Choose at least one file')->warning()->send();

            return;
        }
        try {
            $importer->cleanup($this->fullRows());
            $full = $importer->analyze($files);
            $this->token = (string) Str::uuid();
            Cache::put($this->cacheKey(), collect($full)->pluck('path', 'key')->all(), now()->addHours(2));
            $this->rows = array_map(fn ($r) => array_diff_key($r, ['path' => 1]), $full);
        } catch (Throwable $e) {
            Notification::make()->title('Could not read the files')->body($e->getMessage())->danger()->send();
        } finally {
            foreach ($files as $f) {
                Storage::disk('local')->delete($f['tmp']);
            }
            $this->form->fill(['files' => [], 'approve' => $state['approve'], 'replace' => $state['replace']]);
            $this->data['approve'] = $state['approve'];
            $this->data['replace'] = $state['replace'];
        }
    }

    /** Manual assignment of an unmatched file to a post id. */
    public function assign(string $key, ImageImporter $importer): void
    {
        foreach ($this->rows as &$row) {
            if ($row['key'] !== $key) {
                continue;
            }
            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            if (preg_match('/^([A-Z]{1,6})-?(\d{1,6})$/', $code, $m)) {
                $code = $m[1].'-'.str_pad($m[2], 6, '0', STR_PAD_LEFT);
            }
            if (! ContentItem::where('code', $code)->exists()) {
                $row['status'] = 'unmatched';
                $row['message'] = "No post $code";
                $row['code'] = null;

                continue;
            }
            $taken = collect($this->rows)->contains(fn ($r) => $r['key'] !== $key && $r['code'] === $code && in_array($r['status'], ['matched', 'replaces_approved'], true));
            $row['code'] = $code;
            if ($taken) {
                $row['status'] = 'duplicate';
                $row['message'] = "Another file is already matched to $code";
            } else {
                $importer->flagExisting($row);
            }
        }
    }

    public function import(ImageImporter $importer): void
    {
        $r = $importer->commit($this->fullRows(), (bool) ($this->data['replace'] ?? false), (bool) ($this->data['approve'] ?? false));
        Cache::forget($this->cacheKey());
        AuditLog::record('images.imported', null, $r);
        $this->rows = [];
        Notification::make()
            ->title("{$r['imported']} images imported")
            ->body(trim("{$r['skipped']} skipped, {$r['failed']} failed. ".implode(' ', array_slice($r['errors'], 0, 5))))
            ->color($r['failed'] ? 'warning' : 'success')->persistent()->send();
    }

    public function clear(ImageImporter $importer): void
    {
        $importer->cleanup($this->fullRows());
        Cache::forget($this->cacheKey());
        $this->rows = [];
    }

    private function cacheKey(): string
    {
        return 'image-import:'.auth()->id().':'.$this->token;
    }

    /** Preview rows joined with the server-side paths; the importer re-checks each path is its own temp file. */
    private function fullRows(): array
    {
        $paths = $this->token ? Cache::get($this->cacheKey(), []) : [];
        $statuses = ['matched', 'replaces_approved', 'unmatched', 'duplicate', 'invalid'];

        return array_map(fn ($r) => [
            'key' => (string) ($r['key'] ?? ''),
            'name' => (string) ($r['name'] ?? ''),
            'code' => $r['code'] ?? null,
            'status' => in_array($r['status'] ?? '', $statuses, true) ? $r['status'] : 'invalid',
            'message' => $r['message'] ?? null,
            'path' => $paths[$r['key'] ?? ''] ?? '',
        ], $this->rows);
    }

    public function counts(): array
    {
        return collect($this->rows)->countBy('status')->all();
    }
}
