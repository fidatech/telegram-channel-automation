<?php
// Read-only production diagnostic: prints statuses and counts only. Never prints tokens or secrets.
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
$red = fn ($s) => preg_replace(['#bot\d+:[A-Za-z0-9_-]+#', '#\d{6,}:[A-Za-z0-9_-]{20,}#'], ['bot<redacted>', '<redacted>'], (string) $s);
$h = fn ($t) => print("\n===== $t =====\n");
$h('time'); echo 'server now (UTC): '.now()->utc()->toDateTimeString()."\n";
$h('scheduler'); echo 'heartbeat: '.(Cache::get('scheduler:heartbeat') ?? 'NONE')."\n";
echo 'queue connection: '.config('queue.default').' · worker via scheduler: '.var_export(config('automation.queue_worker_via_scheduler'), true)."\n";
$h('settings');
foreach (['kill_switch','publishing_paused','schedule_unreviewed','publish_grace_minutes','publishing_horizon_days','timezone'] as $k) {
    echo str_pad($k, 26).json_encode(App\Models\Setting::get($k))."\n";
}
$h('bots');
foreach (DB::table('telegram_bots')->get(['id','name','username','is_active','verified_at']) as $b) echo json_encode($b)."\n";
$h('channels');
foreach (DB::table('channels')->get() as $c) {
    echo json_encode(['id'=>$c->id,'name'=>$c->name,'handle'=>$c->handle,'has_chat_id'=>(bool)$c->external_id,'bot'=>$c->telegram_bot_id,
        'active'=>(bool)$c->is_active,'paused'=>(bool)$c->is_paused,'verified_at'=>$c->verified_at,'missing_image_policy'=>$c->missing_image_policy,
        'tz'=>$c->timezone,'active_slots'=>DB::table('publishing_slots')->where('channel_id',$c->id)->where('is_active',1)->count()], JSON_UNESCAPED_UNICODE)."\n";
}
$h('publications by status');
foreach (DB::table('publications')->selectRaw('status, count(*) n, min(scheduled_at) first, max(scheduled_at) last')->groupBy('status')->get() as $r) echo json_encode($r)."\n";
$h('hold/missed reasons (top)');
foreach (DB::table('publications')->whereIn('status',['held','missed','failed'])->selectRaw('status, hold_reason, count(*) n')->groupBy('status','hold_reason')->orderByDesc('n')->limit(15)->get() as $r) echo json_encode($r, JSON_UNESCAPED_UNICODE)."\n";
$h('last errors on publications');
foreach (DB::table('publications')->whereNotNull('last_error')->orderByDesc('updated_at')->limit(5)->get(['id','status','last_error','updated_at']) as $r) echo $r->id.' '.$r->status.' '.$r->updated_at.' '.$red(mb_substr($r->last_error,0,300))."\n";
$h('publication attempts');
foreach (DB::table('publication_attempts')->selectRaw('outcome, count(*) n')->groupBy('outcome')->get() as $r) echo json_encode($r)."\n";
$h('content approval');
echo 'items approved: '.DB::table('content_items')->where('status','approved')->count().' / '.DB::table('content_items')->count()."\n";
foreach (DB::table('content_translations')->where('status','approved')->join('languages','languages.id','=','content_translations.language_id')->selectRaw('languages.name, count(*) n')->groupBy('languages.name')->get() as $r) echo 'translations approved: '.json_encode($r, JSON_UNESCAPED_UNICODE)."\n";
$appr = DB::table('content_translations')->where('status','approved')->pluck('id');
echo 'approved translations that have any publication: '.DB::table('publications')->whereIn('content_translation_id',$appr)->distinct()->count('content_translation_id')."\n";
foreach (DB::table('publications')->whereIn('content_translation_id',$appr)->selectRaw('status, count(*) n, min(scheduled_at) first')->groupBy('status')->get() as $r) echo '  approved text publications: '.json_encode($r)."\n";
$h('images');
foreach (DB::table('media_assets')->selectRaw('variant, status, count(*) n')->groupBy('variant','status')->get() as $r) echo json_encode($r)."\n";
foreach (DB::table('image_providers')->get() as $r) echo 'provider '.json_encode(collect((array) $r)->only(['id','name','driver','type','is_enabled','enabled','status','is_default'])->all())."\n";
$h('migrations pending'); Illuminate\Support\Facades\Artisan::call('migrate:status', ['--pending' => true]); echo Illuminate\Support\Facades\Artisan::output();
foreach (['image_generation_tasks','image_generation_campaigns','media_assets'] as $t) echo $t.': '.(Schema::hasTable($t) ? 'exists' : 'MISSING')."\n";
$h('next 8 publications');
foreach (DB::table('publications as p')->join('content_translations as t','t.id','=','p.content_translation_id')->join('content_items as i','i.id','=','p.content_item_id')
    ->where('p.scheduled_at','>=',now()->subHour())->orderBy('p.scheduled_at')->limit(8)->get(['p.id','p.channel_id','p.scheduled_at','p.status','t.status as text','i.code','p.hold_reason']) as $r) echo json_encode($r, JSON_UNESCAPED_UNICODE)."\n";
$h('queue');
if (Schema::hasTable('jobs')) foreach (DB::table('jobs')->selectRaw('queue, count(*) n, min(created_at) oldest')->groupBy('queue')->get() as $r) echo json_encode($r)."\n";
if (Schema::hasTable('failed_jobs')) { echo 'failed jobs: '.DB::table('failed_jobs')->count()."\n";
  foreach (DB::table('failed_jobs')->orderByDesc('id')->limit(3)->get(['queue','failed_at','exception']) as $r) echo $r->failed_at.' '.$r->queue.' '.$red(strtok($r->exception, "\n"))."\n"; }
$h('audit (publishing, last 10)');
foreach (DB::table('audit_logs')->where('action','like','publication%')->orderByDesc('id')->limit(10)->get(['action','created_at']) as $r) echo json_encode($r)."\n";
