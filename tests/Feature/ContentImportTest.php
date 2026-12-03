<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Models\Brand;
use App\Models\ContentItem;
use App\Models\ContentTranslation;
use App\Services\Content\ContentValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentImportTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function fixture(array $lines): string
    {
        $path = tempnam(sys_get_temp_dir(), 'batch').'.jsonl';
        file_put_contents($path, implode("\n", array_map(fn ($l) => json_encode($l, JSON_UNESCAPED_UNICODE), $lines))."\n");

        return $path;
    }

    private function firstValidatedItem(): array
    {
        $line = fgets(fopen(base_path('content-library/validated/batch-0001.jsonl'), 'r'));

        return json_decode($line, true);
    }

    public function test_the_real_first_batch_imports_and_is_idempotent(): void
    {
        $batch1 = base_path('content-library/validated/batch-0001.jsonl');
        $this->artisan('content:import', ['path' => $batch1])->assertSuccessful();
        $this->assertSame(50, ContentItem::count());
        $this->assertSame(100, ContentTranslation::count());
        $this->assertNotNull(ContentItem::where('code', 'DP-000001')->first()->imagePrompt);
        $this->assertSame('DP-000001-PS', ContentItem::where('code', 'DP-000001')->first()->translation('PS')->code);

        $this->artisan('content:import', ['path' => $batch1])->expectsOutputToContain('already imported')->assertSuccessful();
        $this->assertSame(50, ContentItem::count());
    }

    public function test_the_whole_library_validates_and_imports(): void
    {
        $this->artisan('content:import')->assertSuccessful();
        $files = glob(base_path('content-library/validated/*.jsonl'));
        $lines = array_sum(array_map(fn ($f) => count(file($f, FILE_SKIP_EMPTY_LINES)), $files));
        $this->assertSame($lines, ContentItem::count());
        $this->assertSame($lines * 2, ContentTranslation::count());
    }

    public function test_approved_text_is_never_overwritten_without_force(): void
    {
        $item = $this->firstValidatedItem();
        $this->artisan('content:import', ['path' => $this->fixture([$item])])->assertSuccessful();
        $t = ContentTranslation::where('code', 'DP-000001-PS')->first();
        $t->update(['title' => 'Edited by editor', 'status' => ContentStatus::Approved]);
        ContentItem::where('code', 'DP-000001')->update(['status' => ContentStatus::Approved->value]);

        $item['pashto']['title'] = 'Changed by a new batch';
        $this->artisan('content:import', ['path' => $this->fixture([$item])])->assertSuccessful();
        $this->assertSame('Edited by editor', $t->fresh()->title);

        $this->artisan('content:import', ['path' => $this->fixture([$item]), '--force' => true])->assertSuccessful();
        $this->assertSame('Changed by a new batch', $t->fresh()->title);
        $this->assertGreaterThan(0, $t->fresh()->versions()->count(), 'a version of the old text is kept');
    }

    public function test_validator_rejects_pashto_letters_in_dari_and_html(): void
    {
        $item = $this->firstValidatedItem();
        $brand = Brand::first();
        $v = app(ContentValidator::class);
        $this->assertSame([], $v->validate($item, $brand));

        $bad = $item;
        $bad['dari']['body'] .= ' ښه';
        $this->assertContains('dari contains Pashto-only letters', $v->validate($bad, $brand));

        $bad = $item;
        $bad['pashto']['body'] = '<b>hi</b> '.$bad['pashto']['body'];
        $this->assertContains('pashto contains HTML', $v->validate($bad, $brand));

        $bad = $item;
        $bad['category'] = 'astrology';
        $this->assertContains('unknown category astrology', $v->validate($bad, $brand));
    }

    public function test_failed_lines_are_reported_not_imported(): void
    {
        $item = $this->firstValidatedItem();
        $broken = $item;
        $broken['content_id'] = 'DP-000002';
        unset($broken['pashto']);
        $this->artisan('content:import', ['path' => $this->fixture([$item, $broken])])->assertFailed();
        $this->assertSame(1, ContentItem::count());
    }
}
