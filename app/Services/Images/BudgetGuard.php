<?php

namespace App\Services\Images;

use App\Models\ImageGenerationAttempt;
use App\Models\ImageGenerationCampaign;
use App\Models\ImageProvider;
use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * Decides whether one more image request may be sent. Returns null when allowed, otherwise a reason code:
 * kill_switch, disabled, paid_not_allowed, unknown_cost, quota, budget.
 * Counts are per calendar day/month in the brand time zone (Asia/Kabul by default).
 */
class BudgetGuard
{
    public const MESSAGES = [
        'kill_switch' => 'The emergency stop is on (Settings).',
        'disabled' => 'This provider is disabled.',
        'paid_not_allowed' => 'Automatic paid generation is off (Settings).',
        'unknown_cost' => 'The price of this paid provider is unknown; enter it or allow unknown cost for this campaign.',
        'quota' => 'The provider’s daily or monthly image quota is used up.',
        'budget' => 'A daily, monthly or campaign budget would be exceeded.',
    ];

    public function check(ImageProvider $p, ?ImageGenerationCampaign $c = null, bool $automatic = false, int $images = 1): ?string
    {
        if (Setting::get('kill_switch', false)) {
            return 'kill_switch';
        }
        if (! $p->enabled) {
            return 'disabled';
        }
        $paid = ! $p->is_free;
        if ($paid && $automatic && ! Setting::get('automatic_paid_generation', false)) {
            return 'paid_not_allowed';
        }
        if ($paid && $p->cost_per_image === null && ! ($c?->allow_unknown_cost)) {
            return 'unknown_cost';
        }
        [$today, $month] = $this->usage($p);
        if (($p->daily_quota && $today['n'] + $images > $p->daily_quota) || ($p->monthly_quota && $month['n'] + $images > $p->monthly_quota)) {
            return 'quota';
        }
        $next = (float) $p->cost_per_image * $images;
        if ($next > 0) {
            if (($p->daily_budget !== null && $today['cost'] + $next > (float) $p->daily_budget)
                || ($p->monthly_budget !== null && $month['cost'] + $next > (float) $p->monthly_budget)) {
                return 'budget';
            }
            [$allToday, $allMonth] = $this->usage(null);
            $globalDay = Setting::get('image_daily_budget');
            $globalMonth = Setting::get('image_monthly_budget');
            if (($globalDay !== null && $globalDay !== '' && $allToday['cost'] + $next > (float) $globalDay)
                || ($globalMonth !== null && $globalMonth !== '' && $allMonth['cost'] + $next > (float) $globalMonth)) {
                return 'budget';
            }
            if ($c?->budget !== null && (float) $c->actual_cost + $next > (float) $c->budget) {
                return 'budget';
            }
        }

        return null;
    }

    /** @return array{0: array{n:int, cost:float}, 1: array{n:int, cost:float}} successful images and spend today / this month */
    public function usage(?ImageProvider $p): array
    {
        $tz = Setting::get('timezone', 'Asia/Kabul');
        $now = CarbonImmutable::now($tz);
        $q = fn ($from) => ImageGenerationAttempt::query()->where('outcome', 'success')
            ->when($p, fn ($x) => $x->where('image_provider_id', $p->id))
            ->where('created_at', '>=', $from->utc())
            ->selectRaw('count(*) as n, coalesce(sum(cost), 0) as cost')->first();
        $d = $q($now->startOfDay());
        $m = $q($now->startOfMonth());

        return [['n' => (int) $d->n, 'cost' => (float) $d->cost], ['n' => (int) $m->n, 'cost' => (float) $m->cost]];
    }

    public function remaining(ImageProvider $p): ?int
    {
        [$d, $m] = $this->usage($p);
        $left = array_filter([
            $p->daily_quota ? $p->daily_quota - $d['n'] : null,
            $p->monthly_quota ? $p->monthly_quota - $m['n'] : null,
        ], fn ($v) => $v !== null);

        return $left ? max(0, min($left)) : null;
    }
}
