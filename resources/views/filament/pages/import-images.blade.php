<x-filament-panels::page>
    @if (! $rows)
        <x-filament::section>
            <form wire:submit="analyze" class="space-y-4">
                {{ $this->form }}
                <x-filament::button type="submit" icon="heroicon-o-magnifying-glass">Check files</x-filament::button>
            </form>
        </x-filament::section>
    @else
        @php
            $c = $this->counts();
            $labels = ['matched' => ['Matched', 'success'], 'replaces_approved' => ['Would replace an approved image', 'warning'], 'unmatched' => ['Unmatched', 'danger'], 'duplicate' => ['Duplicate', 'gray'], 'invalid' => ['Invalid', 'danger']];
        @endphp
        <x-filament::section>
            <x-slot name="heading">Preview</x-slot>
            <x-slot name="description">
                Nothing is saved yet. Assign unmatched files by typing a post id, then import.
                Approve: {{ ($data['approve'] ?? false) ? 'yes' : 'no' }} · Replace approved images: {{ ($data['replace'] ?? false) ? 'yes' : 'no' }}
            </x-slot>
            <div class="flex flex-wrap gap-2 mb-4">
                @foreach ($labels as $status => [$label, $color])
                    <x-filament::badge :color="$color">{{ $label }}: {{ $c[$status] ?? 0 }}</x-filament::badge>
                @endforeach
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-start text-gray-500"><th class="p-2 text-start">File</th><th class="p-2 text-start">Post</th><th class="p-2 text-start">Status</th><th class="p-2 text-start">Note</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $i => $row)
                        <tr class="border-t border-gray-200 dark:border-white/10" wire:key="row-{{ $row['key'] }}">
                            <td class="p-2 font-mono">{{ $row['name'] }}</td>
                            <td class="p-2">
                                @if (in_array($row['status'], ['unmatched', 'duplicate']))
                                    <div class="flex gap-2 items-center">
                                        <x-filament::input.wrapper class="w-36">
                                            <x-filament::input type="text" placeholder="DP-000123" wire:model="rows.{{ $i }}.code" />
                                        </x-filament::input.wrapper>
                                        <x-filament::button size="xs" color="gray" wire:click="assign('{{ $row['key'] }}')">Assign</x-filament::button>
                                    </div>
                                @else
                                    <span class="font-mono">{{ $row['code'] ?? '—' }}</span>
                                @endif
                            </td>
                            <td class="p-2"><x-filament::badge :color="$labels[$row['status']][1] ?? 'gray'">{{ $labels[$row['status']][0] ?? $row['status'] }}</x-filament::badge></td>
                            <td class="p-2 text-gray-500">{{ $row['message'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex gap-3 mt-4">
                <x-filament::button wire:click="import" icon="heroicon-o-arrow-down-tray" wire:confirm="Import the matched images?">
                    Import {{ ($c['matched'] ?? 0) + (($data['replace'] ?? false) ? ($c['replaces_approved'] ?? 0) : 0) }} images
                </x-filament::button>
                <x-filament::button color="gray" wire:click="clear">Start over</x-filament::button>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
