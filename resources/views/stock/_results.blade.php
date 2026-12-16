{{-- Bloc des resultats : rendu dans la page, et seul (?partial=1) pour la recherche pendant la frappe. --}}
@use('App\Support\Highlight')
{{-- filtres facon Odoo, avec le nombre d'articles de chacun pour la recherche en cours ; des liens : ils marchent sans JavaScript --}}
@if ($counts !== null)
    <div class="filters" role="group" aria-label="{{ __('stock.filters.label') }}">
        @foreach (App\Http\Controllers\StockController::FILTERS as $f)
            <a href="{{ route($merge ? 'merge.index' : 'stock.index', array_filter(['q' => $q, 'f' => $f === 'all' ? null : $f])) }}"
               data-filter="{{ $f }}" data-key="Alt+{{ $loop->iteration }}" @class(['chip', "chip-{$f}", 'on' => $filter === $f]) @if ($filter === $f) aria-current="true" @endif>
                {{ __("stock.filters.{$f}") }}<span class="n">{{ number_format($counts[$f], 0, ',', ' ') }}</span>
            </a>
        @endforeach
        @unless ($merge)
            @include('partials.print-button', ['href' => route('stock.print', array_filter(['q' => $q, 'f' => $filter === 'all' ? null : $filter]))])
        @endunless
    </div>
@endif
@if ($q === '' && $filter === 'all')
    <div class="empty">
        @if ($merge)
            {!! __('stock.merge.empty') !!}
        @else
            {{ __('stock.empty') }}
        @endif
    </div>
@elseif ($results->isEmpty())
    <div class="empty">{{ $q === '' ? __('stock.filters.none') : __('stock.no_match', ['q' => $q]) }}</div>
@else
    @if ($merge)
        <div class="merge-bar">
            <button class="primary" type="submit" form="merge-form" id="merge-btn" disabled>{{ __('stock.merge.submit') }}</button>
            <span class="muted small" id="merge-count">{{ __('stock.merge.pick_hint') }}</span>
        </div>
    @endif
    <table class="m-list">
        <thead>
        <tr>
            @if ($merge)<th></th>@endif
            <th>{{ __('stock.col_code') }}</th>
            <th>{{ __('stock.col_designation') }}</th>
            <th>{{ __('stock.col_total') }}</th>
            @if ($mainBranch)
                {{-- prix de la branche principale, comme dans la liste des articles de Gescomm (noms de colonnes Gescomm en francais) ;
                     chaque colonne seulement avec sa permission (prices.sale, prices.buy) --}}
                @if ($showSale)
                    <th title="Pu Detail — {{ __('stock.main_branch_price', ['name' => $mainBranch->name]) }}">{{ __('stock.col_retail') }}</th>
                    <th class="hide-sm" title="Prix Vente Gros — {{ __('stock.main_branch_price', ['name' => $mainBranch->name]) }}">{{ __('stock.col_wholesale') }}</th>
                @endif
                @if ($showBuy)
                    <th class="hide-sm" title="Pu Achat — {{ __('stock.admin_only') }}">{{ __('stock.col_buy') }}</th>
                @endif
            @endif
            <th class="hide-sm">{{ __('stock.col_branches') }}</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        @foreach ($results as $r)
            <tr>
                @if ($merge)
                    <td class="pick m-a"><input type="checkbox" name="codes[]" value="{{ $r->code }}" form="merge-form" aria-label="{{ __('stock.merge.pick', ['code' => $r->code]) }}"></td>
                @endif
                <td class="m-a">
                    <span class="codes">
                        {{-- le code ouvre la page de l'article ; "معاينة" garde l'apercu rapide --}}
                        <a @class(['code', 'ltr', 'm-link' => ! $merge]) href="{{ route('stock.item', ['code' => $r->code]) }}">{{ Highlight::html($r->code, $terms) }}</a>
                        @if ($merge && $r->merged)
                            <button type="submit" class="link" form="unmerge-form" name="code" value="{{ $r->code }}" title="{{ __('stock.merge.remove', ['code' => $r->code]) }}">✕</button>
                        @endif
                        @foreach ($r->merged as $other)
                            <span class="pill ltr" title="{{ __('stock.merged_with_code', ['code' => $r->code]) }}">+ {{ Highlight::html($other, $terms) }}@if ($merge)<button type="submit" class="link" form="unmerge-form" name="code" value="{{ $other }}" title="{{ __('stock.merge.remove', ['code' => $other]) }}">✕</button>@endif</span>
                        @endforeach
                    </span>
                </td>
                <td class="m-t"><bdi>{{ Highlight::html($r->designation, $terms) }}</bdi></td>
                @php($state = App\Support\StockState::of($r->total))
                {{-- une branche en negatif n'enleve rien au total (StockState::total) : l'infobulle dit combien --}}
                @php($tip = $state ? __("stock.state.{$state}") : ($r->left_out < 0 ? __('stock.left_out', ['qty' => "\u{2066}".number_format($r->left_out, 2, ',', ' ')."\u{2069}"]) : null))
                <td class="m-v"><span class="qty total {{ $state }}" @if ($tip) title="{{ $tip }}" @endif>{{ number_format($r->total, 2, ',', ' ') }}</span></td>
                @if ($mainBranch)
                    @if ($showSale)
                        <td class="m-m" data-label="{{ __('stock.col_retail') }}">
                            <span class="num">{{ $r->price === null ? '—' : number_format($r->price, 2, ',', ' ') }}</span>
                            @if ($r->price_differs)
                                <span class="pill warn" title="{{ __('stock.price_differs_tip') }}">{{ __('stock.price_differs') }}</span>
                            @endif
                        </td>
                        <td class="hide-sm m-m" data-label="{{ __('stock.col_wholesale') }}"><span class="num">{{ $r->wholesale === null ? '—' : number_format($r->wholesale, 2, ',', ' ') }}</span></td>
                    @endif
                    @if ($showBuy)
                        <td class="hide-sm m-m" data-label="{{ __('stock.col_buy') }}"><span class="num muted">{{ $r->buy === null ? '—' : number_format($r->buy, 2, ',', ' ') }}</span></td>
                    @endif
                @endif
                <td class="hide-sm m-m" data-label="{{ __('stock.col_branches') }}"><span class="num">{{ $r->branches }} / {{ $branchesTotal }}</span></td>
                <td class="m-x"><button type="button" data-code="{{ $r->code }}" data-designation="{{ $r->designation }}">{{ __('stock.preview') }}</button></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    {{-- memes couleurs que la liste des articles de Gescomm (App\Support\StockState) --}}
    <p class="legend muted small">
        <span><span class="qty zero">0,00</span> {{ __('stock.state.zero') }}</span>
        <span><span class="qty negative">-3,00</span> {{ __('stock.state.negative') }}</span>
    </p>
    @if ($matched > $results->count())
        <p class="muted small">{{ __('stock.shown_of', ['shown' => $results->count(), 'total' => number_format($matched, 0, ',', ' ')]) }}</p>
    @endif
    @if ($noMain && auth()->user()->can('branches.manage'))
        <p class="muted small">{!! __('stock.no_main', ['link' => '<a href="'.route('branches.index').'">'.e(__('common.nav.branches')).'</a>']) !!}</p>
    @endif
@endif
