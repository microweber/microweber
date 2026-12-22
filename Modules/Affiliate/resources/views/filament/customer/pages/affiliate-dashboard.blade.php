@php
    $stats = $this->getStats();
    $link = $this->getAffiliateLink();
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Referral link --}}
        <x-filament::section>
            <x-slot name="heading">{{ __('Your affiliate link') }}</x-slot>
            <x-slot name="description">
                {{ __('Share this link. Anyone who signs up through it is credited to you.') }}
            </x-slot>

            <div
                x-data="{
                    link: @js($link),
                    copied: false,
                    copy() {
                        navigator.clipboard.writeText(this.link).then(() => {
                            this.copied = true;
                            setTimeout(() => (this.copied = false), 1500);
                        });
                    },
                }"
                class="flex flex-col gap-2 sm:flex-row sm:items-center"
            >
                <input
                    type="text"
                    readonly
                    :value="link"
                    @click="$event.target.select()"
                    class="fi-input block w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-900 dark:border-white/10 dark:bg-white/5 dark:text-white"
                />
                <x-filament::button type="button" x-on:click="copy()" icon="heroicon-o-clipboard">
                    <span x-show="!copied">{{ __('Copy') }}</span>
                    <span x-show="copied" x-cloak>{{ __('Copied!') }}</span>
                </x-filament::button>
            </div>
        </x-filament::section>

        {{-- Headline stats --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            @foreach ([
                ['label' => __('Referred today'), 'value' => $stats['today'], 'icon' => 'heroicon-o-calendar-days'],
                ['label' => __('Total referred'), 'value' => $stats['total'], 'icon' => 'heroicon-o-user-group'],
                ['label' => __('Converted to paid'), 'value' => $stats['paid'], 'icon' => 'heroicon-o-banknotes'],
            ] as $stat)
                <x-filament::section>
                    <div class="flex items-center gap-4">
                        <div class="rounded-lg bg-primary-50 p-3 text-primary-600 dark:bg-primary-500/10 dark:text-primary-400">
                            <x-filament::icon :icon="$stat['icon']" class="h-6 w-6" />
                        </div>
                        <div>
                            <div class="text-2xl font-bold text-gray-950 dark:text-white">{{ $stat['value'] }}</div>
                            <div class="text-sm text-gray-500 dark:text-gray-400">{{ $stat['label'] }}</div>
                        </div>
                    </div>
                </x-filament::section>
            @endforeach
        </div>

        {{-- Referred users table --}}
        {{ $this->table }}
    </div>
</x-filament-panels::page>
