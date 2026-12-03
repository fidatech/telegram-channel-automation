<?php

namespace Tests\Feature;

use App\Models\ContentItem;
use App\Models\MediaAsset;
use App\Services\Media\ImageImporter;
use App\Services\Media\MediaStore;
use App\Services\Media\PromptExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ImageWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->artisan('content:import', ['path' => base_path('content-library/validated/batch-0001.jsonl')]);
    }

    private function png(string $dir, string $name, int $shade = 40): string
    {
        @mkdir($dir, 0777, true);
        $im = imagecreatetruecolor(512, 512);
        imagefill($im, 0, 0, imagecolorallocate($im, $shade, 30, 30));
        $path = "$dir/$name";
        imagepng($im, $path);

        return $path;
    }

    private function zip(array $entries): string
    {
        $path = sys_get_temp_dir().'/t'.uniqid().'.zip';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        foreach ($entries as $name => $file) {
            is_file($file) ? $z->addFile($file, $name) : $z->addFromString($name, $file);
        }
        $z->close();

        return $path;
    }

    public function test_files_are_matched_by_post_id_and_imported(): void
    {
        $dir = sys_get_temp_dir().'/imgs'.uniqid();
        $zip = $this->zip([
            'DP-000001-BASE.png' => $this->png($dir, 'a.png', 10),
            'images/dp_000003.png' => $this->png($dir, 'b.png', 90),
            'nothing.png' => $this->png($dir, 'c.png', 150),
            'manifest.json' => '{}',
        ]);
        $importer = app(ImageImporter::class);
        $rows = $importer->analyze([['path' => $zip, 'name' => 'batch.zip']]);
        $byStatus = collect($rows)->groupBy('status')->map->count();
        $this->assertSame(2, $byStatus['matched']);
        $this->assertSame(1, $byStatus['unmatched']);

        $r = $importer->commit($rows, false, true);
        $this->assertSame(2, $r['imported']);
        $asset = ContentItem::where('code', 'DP-000001')->first()->baseImage;
        $this->assertSame('approved', $asset->status);
        Storage::disk('public')->assertExists($asset->path);
    }

    public function test_approved_images_are_not_replaced_unless_allowed_even_if_the_browser_lies(): void
    {
        $dir = sys_get_temp_dir().'/imgs'.uniqid();
        $item = ContentItem::where('code', 'DP-000001')->first();
        app(MediaStore::class)->storeFile($item, $this->png($dir, 'first.png', 10), 'BASE', 'upload', true);

        $importer = app(ImageImporter::class);
        $rows = $importer->analyze([['path' => $this->png($dir, 'DP-000001-BASE.png', 200), 'name' => 'DP-000001-BASE.png']]);
        $this->assertSame('replaces_approved', $rows[0]['status']);
        $rows[0]['status'] = 'matched'; // tampered client state
        $r = $importer->commit($rows, false, true);
        $this->assertSame(0, $r['imported']);
        $this->assertSame(1, MediaAsset::where('content_item_id', $item->id)->count());
    }

    public function test_unsafe_zip_entries_and_foreign_paths_are_refused(): void
    {
        $dir = sys_get_temp_dir().'/imgs'.uniqid();
        $zip = $this->zip(['../../evil-DP-000001.png' => $this->png($dir, 'x.png')]);
        $rows = app(ImageImporter::class)->analyze([['path' => $zip, 'name' => 'evil.zip']]);
        $this->assertSame('invalid', $rows[0]['status']);

        $victim = tempnam(sys_get_temp_dir(), 'victim');
        file_put_contents($victim, 'keep me');
        $r = app(ImageImporter::class)->commit([['key' => '0', 'name' => 'x', 'code' => 'DP-000001', 'status' => 'matched', 'message' => null, 'path' => $victim]], true, true);
        $this->assertSame(0, $r['imported']);
        $this->assertFileExists($victim, 'files outside the importer folder are never touched');
        $this->assertFalse(ImageImporter::ownsPath($victim));
    }

    public function test_media_store_rejects_non_images(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'fake').'.png';
        file_put_contents($file, '<?php echo "hi";');
        $this->expectException(RuntimeException::class);
        app(MediaStore::class)->storeFile(ContentItem::first(), $file);
    }

    public function test_prompt_export_formats(): void
    {
        $items = ContentItem::with(['imagePrompt', 'translations.language', 'brand'])->orderBy('code')->limit(3)->get();
        foreach (array_keys(PromptExporter::FORMATS) as $format) {
            $file = app(PromptExporter::class)->export($items, $format);
            $this->assertFileExists($file['path']);
            $this->assertStringEndsWith(".$format", $file['name']);
        }
        $json = json_decode(file_get_contents(app(PromptExporter::class)->export($items, 'json')['path']), true);
        $this->assertSame('DP-000001-BASE.png', $json[0]['expected_filename']);
        $this->assertNotEmpty($json[0]['image_prompt']);

        $this->expectException(RuntimeException::class);
        $one = $items->first();
        app(PromptExporter::class)->export(collect(range(1, 101))->map(fn () => $one), 'json');
    }
}
