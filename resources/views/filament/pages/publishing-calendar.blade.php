<x-filament-panels::page>
    <div class="flex flex-wrap items-center gap-3">
        <x-filament::button color="gray" icon="heroicon-o-chevron-left" wire:click="shift(-1)">Previous</x-filament::button>
        <x-filament::button color="gray" wire:click="$set('month', '{{ now($this->tz())->format('Y-m') }}')">Today</x-filament::button>
        <x-filament::button color="gray" icon="heroicon-o-chevron-right" icon-position="after" wire:click="shift(1)">Next</x-filament::button>
        <x-filament::input.wrapper class="w-60">
            <x-filament::input.select wire:model.live="channel">
                <option value="">All channels</option>
                @foreach ($this->channels() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        <div class="flex gap-3 text-xs text-gray-500 ms-auto">
            <span class="ms-cal-dot" style="background:#10b981"></span> approved
            <span class="ms-cal-dot" style="background:#f59e0b"></span> waiting for review
            <span class="ms-cal-dot" style="background:#6b7280"></span> published
            <span>🖼 has image</span>
        </div>
    </div>

    <div class="ms-cal">
        @foreach (['Sat', 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri'] as $d)
            <div class="ms-cal-head">{{ $d }}</div>
        @endforeach
        @foreach ($this->weeks() as $week)
            @foreach ($week as $day)
                <a href="{{ $day['url'] }}" class="ms-cal-day {{ $day['inMonth'] ? '' : 'ms-cal-out' }} {{ $day['today'] ? 'ms-cal-today' : '' }}">
                    <div class="flex justify-between items-center">
                        <span class="font-semibold">{{ $day['day'] }}</span>
                        @if (count($day['topics']))
                            <span class="text-xs text-gray-500">{{ count($day['topics']) }} topics</span>
                        @endif
                    </div>
                    @foreach ($day['topics'] as $t)
                        <div class="ms-cal-item" title="{{ $t['code'] }} · {{ $t['topic'] }}">
                            <span class="ms-cal-dot" style="background: {{ $t['published'] ? '#6b7280' : ($t['approved'] ? '#10b981' : '#f59e0b') }}"></span>
                            <span class="font-mono">{{ $t['time'] }}</span>
                            <span class="truncate">{{ $t['topic'] }}</span>
                            @if ($t['image'])<span>🖼</span>@endif
                        </div>
                    @endforeach
                </a>
            @endforeach
        @endforeach
    </div>
</x-filament-panels::page>
