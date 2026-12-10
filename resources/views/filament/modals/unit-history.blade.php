<div class="space-y-4 text-sm">
    @if ($blocker)
        <div class="flex items-start gap-2 rounded-lg bg-warning-50 p-3 text-warning-700 dark:bg-warning-400/10 dark:text-warning-400">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5 shrink-0" />
            <p><span class="font-semibold">{{ __('unit_history.not_rentable') }}</span> {{ $blocker }}</p>
        </div>
    @endif

    <ol class="divide-y divide-gray-200 dark:divide-white/10">
        @forelse ($events as $event)
            <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 py-3">
                <div class="min-w-0">
                    @if ($event['url'])
                        <a href="{{ $event['url'] }}" class="font-semibold text-primary-600 hover:underline dark:text-primary-400">{{ $event['title'] }}</a>
                    @else
                        <p class="font-semibold text-gray-950 dark:text-white">{{ $event['title'] }}</p>
                    @endif
                    @if ($event['detail'])
                        <p class="text-gray-500 dark:text-gray-400">{{ $event['detail'] }}</p>
                    @endif
                </div>
                <div class="flex items-center gap-3 text-gray-500 dark:text-gray-400">
                    @if ($event['status'])
                        <x-filament::badge color="gray">{{ $event['status'] }}</x-filament::badge>
                    @endif
                    <time class="tabular-nums">{{ $event['at']?->format('d/m/Y') }}</time>
                </div>
            </li>
        @empty
            <li class="py-6 text-center text-gray-500 dark:text-gray-400">{{ __('unit_history.empty') }}</li>
        @endforelse
    </ol>
</div>
