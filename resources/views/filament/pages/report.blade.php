<x-filament-panels::page>
    {{ $this->form }}

    @php($result = $this->result())
    @php($numeric = $this->numericColumns())

    {{-- The panel ships Filament's prebuilt CSS, so utility classes it never uses do not exist. --}}
    <style>
        .qw-stats { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fill, minmax(10.5rem, 1fr)); }
        .qw-stat, .qw-report { border-radius: .75rem; background: #fff; box-shadow: 0 0 0 1px rgba(var(--gray-950), .08); }
        .qw-stat { padding: .75rem 1rem; }
        .qw-stat dt { font-size: .875rem; color: rgb(var(--gray-500)); }
        .qw-stat dd { margin-top: .25rem; font-size: 1.25rem; font-weight: 600; line-height: 1.75rem; font-variant-numeric: tabular-nums; color: rgb(var(--gray-950)); }
        .qw-report { overflow: hidden; }
        .qw-scroll { overflow-x: auto; }
        .qw-report table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .qw-report th, .qw-report td { padding: .75rem .75rem; text-align: start; white-space: nowrap; }
        .qw-report th { font-weight: 600; color: rgb(var(--gray-950)); background: rgb(var(--gray-50)); }
        .qw-report td { color: rgb(var(--gray-700)); border-top: 1px solid rgba(var(--gray-950), .06); }
        .qw-report tbody tr:hover td { background: rgba(var(--gray-950), .025); }
        .qw-report .qw-num { text-align: end; font-variant-numeric: tabular-nums; color: rgb(var(--gray-950)); }
        .qw-report .qw-empty { padding: 4rem 1rem; text-align: center; color: rgb(var(--gray-500)); }
        .qw-count { padding: .625rem 1rem; font-size: .75rem; color: rgb(var(--gray-500)); border-top: 1px solid rgba(var(--gray-950), .06); }

        .dark .qw-stat, .dark .qw-report { background: rgb(var(--gray-900)); box-shadow: 0 0 0 1px rgba(255, 255, 255, .1); }
        .dark .qw-stat dt, .dark .qw-count, .dark .qw-report .qw-empty { color: rgb(var(--gray-400)); }
        .dark .qw-stat dd, .dark .qw-report th, .dark .qw-report .qw-num { color: #fff; }
        .dark .qw-report th { background: rgba(255, 255, 255, .05); }
        .dark .qw-report td:not(.qw-num):not(.qw-empty) { color: rgb(var(--gray-200)); }
        .dark .qw-report td, .dark .qw-count { border-top-color: rgba(255, 255, 255, .08); }
        .dark .qw-report tbody tr:hover td { background: rgba(255, 255, 255, .04); }
    </style>

    @if ($result['totals'])
        <dl class="qw-stats">
            @foreach ($result['totals'] as $label => $value)
                <div class="qw-stat">
                    <dt>{{ $label }}</dt>
                    <dd><bdi dir="ltr">{{ $value }}</bdi></dd>
                </div>
            @endforeach
        </dl>
    @endif

    <div class="qw-report">
        <div class="qw-scroll">
            <table>
                <thead>
                    <tr>
                        @foreach ($this->headings() as $i => $heading)
                            <th @class(['qw-num' => in_array($i, $numeric)])>{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($result['rows'] as $row)
                        <tr>
                            @foreach ($row as $i => $cell)
                                <td @class(['qw-num' => in_array($i, $numeric)])>
                                    @if (in_array($i, $numeric))
                                        <bdi dir="ltr">{{ $cell }}</bdi>
                                    @else
                                        {{ $cell }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($this->headings()) }}" class="qw-empty">{{ __('reports.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($result['rows'])
            <p class="qw-count">{{ trans_choice('reports.row_count', count($result['rows']), ['count' => number_format(count($result['rows']))]) }}</p>
        @endif
    </div>
</x-filament-panels::page>
