<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Channel;
use App\Models\Language;
use App\Models\PublishingSlot;
use Illuminate\Database\Seeder;

/** The first brand (psychology), its languages, 60 categories from content-library/plan and two Telegram channels. */
class BrandSeeder extends Seeder
{
    public function run(): void
    {
        $langs = [
            ['code' => 'ps', 'suffix' => 'PS', 'name' => 'Pashto', 'native_name' => 'پښتو', 'direction' => 'rtl', 'sort' => 1,
                'writing_instructions' => 'Natural, standard written Pashto understood across Afghanistan and Pakistan. Use Pashto letters correctly (ټ ډ ړ ښ ږ ځ څ ګ ڼ ې ۍ). Prefer common Pashto words. Short sentences.'],
            ['code' => 'fa-AF', 'suffix' => 'DA', 'name' => 'Dari', 'native_name' => 'دری', 'direction' => 'rtl', 'sort' => 2,
                'writing_instructions' => 'Afghan Dari, not Iranian Farsi (پوهنتون، مکتب، شریک ساختن، تیلفون). Polite «شما». Use ی/ک and ZWNJ.'],
            ['code' => 'en', 'suffix' => 'EN', 'name' => 'English', 'native_name' => 'English', 'direction' => 'ltr', 'sort' => 3,
                'writing_instructions' => 'Internal language for topics, research and image prompts.'],
        ];
        foreach ($langs as $l) {
            Language::firstOrCreate(['code' => $l['code']], $l);
        }

        $brand = Brand::firstOrCreate(['slug' => 'psychology'], [
            'name' => 'Secrets of the Mind',
            'niche' => 'psychology',
            'code_prefix' => 'DP',
            'description' => 'Psychology, human behaviour and personal development in Pashto and Dari.',
            'colors' => ['primary' => '#C9A25A', 'dark' => '#141416', 'ivory' => '#F3EDE2', 'accent' => '#7A2635'],
            'settings' => [
                'image_instructions' => 'Premium psychological editorial style: dark charcoal, black, muted gold, warm ivory, optional burgundy. Cinematic, minimal, no text.',
            ],
        ]);
        $ps = Language::where('code', 'ps')->first();
        $da = Language::where('code', 'fa-AF')->first();
        // Seeded once; later edits in the admin panel are never overwritten (this seeder runs on every deploy).
        if (! $brand->wasRecentlyCreated) {
            $this->seedCategories($brand);

            return;
        }
        $brand->languages()->syncWithoutDetaching([
            $ps->id => ['display_name' => 'د ذهن رازونه', 'signature' => 'د ذهن رازونه', 'default_hashtags' => json_encode(['د_ذهن_رازونه'])],
            $da->id => ['display_name' => 'رازهای ذهن', 'signature' => 'رازهای ذهن', 'default_hashtags' => json_encode(['رازهای_ذهن'])],
        ]);

        $this->seedCategories($brand);

        foreach ([[$ps, 'د ذهن رازونه'], [$da, 'رازهای ذهن']] as [$lang, $name]) {
            $channel = Channel::firstOrCreate(
                ['brand_id' => $brand->id, 'language_id' => $lang->id, 'platform' => 'telegram'],
                ['name' => $name, 'signature' => $name, 'timezone' => 'Asia/Kabul', 'is_active' => false]
            );
            if (! $channel->slots()->exists()) {
                foreach (config('automation.default_slots') as $i => [$time, $label, $formats]) {
                    PublishingSlot::create(['channel_id' => $channel->id, 'local_time' => $time, 'label' => $label, 'formats' => $formats, 'sort' => $i]);
                }
            }
        }
    }

    /** Adds categories from content-library/plan that don't exist yet. */
    private function seedCategories(Brand $brand): void
    {
        $plan = json_decode(file_get_contents(config('automation.content_library_path').'/plan/categories.json'), true);
        foreach ($plan['categories'] as $c) {
            Category::firstOrCreate(['brand_id' => $brand->id, 'slug' => $c['slug']], [
                'name' => $c['name'], 'description' => $c['description'], 'target_count' => $c['target'], 'sort' => $c['sort'],
            ]);
        }
    }
}
