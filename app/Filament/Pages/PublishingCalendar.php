<?php

namespace App\Filament\Pages;

use App\Enums\PublicationStatus;
use App\Filament\Resources\Publications\PublicationResource;
use App\Models\Channel;
use App\Models\Publication;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

class PublishingCalendar extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = 'Publishing';

    protected static ?string $navigationLabel = 'Calendar';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.publishing-calendar';

    #[Url]
    public string $month = '';

    #[Url]
    public ?int $channel = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('content.view');
    }

    public function mount(): void
    {
        $this->month = preg_match('/^\d{4}-\d{2}$/', $this->month) ? $this->month : now($this->tz())->format('Y-m');
    }

    public function tz(): string
    {
        return Channel::find($this->channel)?->timezone ?? Channel::value('timezone') ?? 'Asia/Kabul';
    }

    public function shift(int $months): void
    {
        $this->month = CarbonImmutable::parse($this->month.'-01')->addMonths($months)->format('Y-m');
    }

    public function getTitle(): string
    {
        return 'Calendar — '.CarbonImmutable::parse($this->month.'-01')->format('F Y');
    }

    public function weeks(): array
    {
        $tz = $this->tz();
        $first = CarbonImmutable::parse($this->month.'-01', $tz);
        $start = $first->startOfWeek(CarbonImmutable::SATURDAY);
        $end = $first->endOfMonth()->endOfWeek(CarbonImmutable::FRIDAY);

        $pubs = Publication::query()
            ->with(['channel.language', 'contentItem:id,code,topic', 'contentItem.baseImage', 'translation:id,status,title'])
            ->where('status', '!=', PublicationStatus::Cancelled->value)
            ->when($this->channel, fn ($q) => $q->where('channel_id', $this->channel))
            ->whereBetween('scheduled_at', [$start->utc(), $end->endOfDay()->utc()])
            ->orderBy('scheduled_at')->get()
            ->groupBy(fn (Publication $p) => $p->scheduled_at->setTimezone($p->channel->timezone)->toDateString());

        $weeks = [];
        $i = 0;
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            $items = $pubs->get($date, collect());
            $topics = $items->groupBy('content_item_id')->map(function ($group) {
                $p = $group->first();

                return [
                    'time' => $p->scheduled_at->setTimezone($p->channel->timezone)->format('H:i'),
                    'code' => $p->contentItem->code,
                    'topic' => $p->contentItem->topic,
                    'langs' => $group->map(fn ($x) => $x->channel->language->suffix)->unique()->implode('·'),
                    'image' => (bool) $p->contentItem->baseImage,
                    'approved' => $group->every(fn ($x) => $x->translation?->status?->value === 'approved'),
                    'published' => $group->every(fn ($x) => $x->status === PublicationStatus::Published),
                ];
            })->sortBy('time')->values()->all();
            $weeks[intdiv($i++, 7)][] = [
                'date' => $date,
                'day' => $day->day,
                'inMonth' => $day->month === $first->month,
                'today' => $date === now($tz)->toDateString(),
                'topics' => $topics,
                'url' => PublicationResource::getUrl('index', ['filters' => ['dates' => ['from' => $date, 'until' => $date], 'status' => ['values' => []]]]),
            ];
        }

        return array_values($weeks);
    }

    public function channels(): array
    {
        return Channel::pluck('name', 'id')->all();
    }
}
