@extends('layouts.print')

{{--
    Un rapport de "لوحة القيادة" sur papier (ReportController::print) : toute la liste, dans le tri, le filtre et la
    recherche de l'ecran, ses chiffres en haut et ses totaux en bas. Les montants au centime, comme Gescomm. Encre noire :
    une quantite ne porte pas de couleur, une part s'ecrit en %, la classe ABC en lettre. A4 en portrait, avec les
    colonnes les plus utiles ($printed, Reports::printColumns) : l'ecran et le fichier pour Excel les ont toutes.
    PRINT_BY_BRANCH : pas de colonne branche, les lignes sont groupees sous son nom (chaque groupe numerote depuis 1).
    "منصوح بها" = la commande envoyee a l'autre branche : l'article et sa quantite a demander, qu'on corrige ici avant
    d'imprimer ou de telecharger le PDF (un clic sur la quantite ; 0 retire la ligne du papier, la numerotation suit ;
    gardee dans l'onglet le temps de la session, meme apres un changement de langue).
--}}
@use('App\Support\Reports')
@use('Illuminate\Support\Carbon')
@php
    $R = __('reports');
    $Pr = __('print');
    $locale = app()->getLocale();
    $title = $R['titles'][$report];
    $pageTitle = $title;
    $back = route('dashboard.reports', ['report' => $report] + $periodState + $listState);
    $pageSize = 'A4';
    $n0 = fn ($v) => $v === null ? '' : number_format(round($v), 0, ',', ' ');
    $n2 = fn ($v) => $v === null ? '' : number_format($v, 2, ',', ' ');
    $qty = fn ($v) => $v === null ? '' : number_format($v, abs($v - round($v)) < 0.005 ? 0 : 2, ',', ' ');
    $pct = fn ($v) => $v === null ? '' : number_format($v, 1, ',', ' ').' %';
    $date = fn ($v) => $v === null ? '' : Carbon::parse($v)->format('d/m/Y');
    $when = fn (string $key) => strlen($key) === 7
        ? Carbon::parse($key.'-01')->locale($locale)->translatedFormat('F Y')
        : Carbon::parse($key)->locale($locale)->translatedFormat('l d/m/Y');
    $numeric = fn (array $col) => ! in_array($col['type'], ['item', 'partner', 'text', 'branch', 'period', 'class', 'elsewhere'], true);
    // ou trouver l'article ailleurs : une branche par ligne, son nom, des pointilles, et sa quantite en gras au bout
    // (encre noire : la quantite se voit par sa graisse et sa place, pas par une couleur)
    $where = fn (array $r) => collect($r['else'] ?? [])->map(fn (array $e) => '<span><bdi>'.e($others->get($e['branch_id'])?->name ?? '').'</bdi><i></i><b class="num">'.e($qty($e['stock'])).'</b></span>')->join('');
    // une valeur ecrite comme sa colonne (les lignes, puis le total)
    $write = fn (array $col, $v) => match ($col['type']) {
        'int', 'score' => $n0($v),
        'qty', 'stock' => $qty($v),
        'pct', 'share' => $pct($v),
        'date' => $date($v),
        'idle' => $v === Reports::NEVER ? $R['never'] : $n0($v),
        default => $n2($v),
    };
    $show = fn (string $type, $v) => match ($type) {
        'int' => $n0($v),
        'qty' => $qty($v),
        'pct' => $v === null ? '' : number_format($v, 1, ',', ' '),
        'period' => $when($v),
        default => $n2($v),
    };
    // les cellules d'une ligne, sans les blancs du gabarit : une liste de milliers de lignes pese trois fois moins
    // (lignes instables : chaque octet compte). Tout texte passe par e().
    $cells = function (array $r) use ($printed, $names, $write, $when, $where, $R, $qty) {
        $html = '';
        foreach ($printed as $col) {
            $v = $r[$col['key']] ?? null;
            $html .= match ($col['type']) {
                'elsewhere' => '<td class="else">'.$where($r).'</td>',
                'item' => '<td class="k"><span class="code ltr">'.e($r['code']).'</span></td><td><bdi>'.e($r['designation']).'</bdi></td>',
                'partner' => '<td class="k"><span class="code ltr">'.e($r['code']).'</span></td><td><bdi>'.e($r['name']).'</bdi></td>',
                'branch' => '<td><bdi>'.e($names[$r['branch_id']] ?? '').'</bdi></td>',
                'period' => '<td class="k">'.e($when($v)).'</td>',
                'text' => '<td><bdi>'.e($v ?? $R['unknown']).'</bdi></td>',
                'class' => '<td>'.e($v ? strtoupper($v) : '').'</td>',
                'weeks' => '<td class="n"><span class="num">'.e($v.' / '.($r['of'] ?? '')).'</span></td>',
                // la quantite a demander, corrigee a la main avant d'imprimer (le script en bas de page)
                'order' => '<td class="n order"><b class="num" contenteditable="true" spellcheck="false" inputmode="decimal" data-order="'.e($r['branch_id'].'|'.$r['key'])
                    .'" data-suggested="'.e($qty($v)).'">'.e($qty($v)).'</b></td>',
                default => '<td class="n">'.($col['strong'] ? '<b class="num">' : '<span class="num">').e($write($col, $v)).($col['strong'] ? '</b>' : '</span>').'</td>',
            };
        }

        return new Illuminate\Support\HtmlString($html);
    };
    $sorted = collect($columns)->firstWhere('key', $sort);
    // les lignes sous le nom de leur branche (PRINT_BY_BRANCH, plusieurs branches) ; sinon un seul groupe sans titre
    $byBranch = in_array($report, Reports::PRINT_BY_BRANCH, true) && $several;
    $groups = $byBranch
        ? $rows->groupBy('branch_id')->sortBy(fn ($group, $id) => mb_strtolower($names[$id] ?? ''))
        : collect([0 => $rows]);
    $span = 1 + collect($printed)->sum(fn (array $col) => in_array($col['type'], ['item', 'partner'], true) ? 2 : 1);
    $filterName =$filter === ($filters[0] ?? 'all') ? null : ($R['filters_of'][$report][$filter] ?? $R['filters'][$filter]);
@endphp

@push('head')
<style>
    /* un code, un jour : jamais coupe en deux lignes */
    table.grid td.k { white-space: nowrap; }
    /* un titre de colonne passe a la ligne plutot que d'elargir la colonne : la page est en portrait */
    table.grid th { white-space: normal; }
    /* "منصوح بها" : la quantite a demander se corrige a l'ecran (cadre pointille), s'imprime en clair */
    table.grid td.order { width: 24mm; }
    table.grid td.order b { font-size: 1.15em; }
    @media screen {
        main.sheet td.order b[contenteditable] { display: inline-block; min-width: 16mm; padding: 0 1.5mm; border: 1px dashed #7d9aa6; border-radius: 3px; background: #f1f7f9; cursor: text; text-align: end; }
        main.sheet td.order b[contenteditable]:focus { outline: 2px solid var(--tool); outline-offset: 1px; background: #fff; }
        main.sheet td.order b.changed { border-style: solid; border-color: var(--tool); }
        main.sheet tr.noprint td { opacity: .4; }
        main.sheet tr.noprint td:not(.order) { text-decoration: line-through; }
    }
    /* "في فروع أخرى" : nom ........ quantite, une branche par ligne */
    table.grid td.else { min-width: 46mm; }
    table.grid td.else > span { display: flex; align-items: baseline; gap: 1.5mm; white-space: nowrap; }
    table.grid td.else bdi { color: var(--soft); }
    table.grid td.else i { flex: 1; min-width: 4mm; border-bottom: .6pt dotted #777; }
    table.grid td.else b { font-size: 1.18em; }
</style>
@endpush

@if ($report === 'recommended')
    @section('tools-note', $R['print']['order_note'])
@endif

@section('tools')
    @if ($periodic)
        {{-- la periode : du ... au ... ; "period" et "day" de l'ecran laissent la place aux dates choisies ici --}}
        <form method="get" action="{{ url()->current() }}">
            @foreach (request()->except(['from', 'to', 'auto', 'period', 'day']) as $name => $value)
                @if (is_string($value))<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
            @endforeach
            <label>{{ $Pr['from'] }} <input type="date" name="from" value="{{ $window['from'] }}"></label>
            <label>{{ $Pr['to'] }} <input type="date" name="to" value="{{ $window['to'] }}"></label>
            <button type="submit">{{ $Pr['apply'] }}</button>
        </form>
    @endif
@endsection

@section('content')
@include('print._head', ['letter' => $letter, 'title' => $title, 'sub' => [
    $periodic ? $windowLabel : __('reports.print.as_of', ['date' => Carbon::parse($today)->format('d/m/Y')]),
    $report === 'dormant' ? __('reports.print.dormant', ['days' => $days]) : null,
    $report === 'recommended' ? __('reports.print.recommended', ['days' => $days]) : null,
    // la commande ("منصوح بها") : ni le nombre de lignes (une quantite a 0 en retire), ni le tri de l'ecran
    $report === 'recommended' ? null : trans_choice('reports.rows', $matched, ['count' => number_format($matched, 0, ',', ' ')]),
    $scope->count() > 1 ? __('print.scope', ['names' => $scope->pluck('name')->join(__('stock.js.list_separator'))]) : ($letter?->print_header ? $letter->name : null),
    $q !== '' ? __('print.search_for', ['q' => $q]) : null,
    $filterName ? __('reports.print.filter', ['name' => $filterName]) : null,
    $sorted && $report !== 'recommended' ? __('reports.print.sorted', ['name' => $R['cols'][$sorted['label']]]) : null,
]])

@if ($outdated->isNotEmpty())<p class="note soft small">{{ __('print.outdated', ['names' => $outdated->join(__('stock.js.list_separator'))]) }}</p>@endif
@if ($rows->count() < $matched)<p class="note"><b>{{ __('print.capped', ['shown' => number_format($rows->count(), 0, ',', ' '), 'total' => number_format($matched, 0, ',', ' ')]) }}</b></p>@endif

@if ($tiles !== [] && $report !== 'recommended')
    <p class="note legal">
        @foreach ($tiles as $tile)
            <span>{{ $R['tiles'][$tile['key']] }} : <b class="num">{{ $show($tile['type'], $tile['value']) }}</b></span>
        @endforeach
    </p>
@endif

@if ($rows->isEmpty())
    <p class="empty">{{ $Pr['nothing'] }}</p>
@else
    <table class="grid">
        <thead>
        <tr>
            <th class="n">#</th>
            @foreach ($printed as $col)
                @if ($col['type'] === 'item' || $col['type'] === 'partner')
                    <th>{{ $R['cols']['code'] }}</th>
                    <th style="width: 100%">{{ $R['cols'][$col['type'] === 'item' ? 'designation' : $col['label']] }}</th>
                @else
                    <th @class(['n' => $numeric($col)])>{{ $R['cols'][$col['label']] }}</th>
                @endif
            @endforeach
        </tr>
        </thead>
        <tbody>
        {{-- chaque ligne d'un seul tenant ($cells), collee au bord : pas de blancs repetes des milliers de fois --}}
        @foreach ($groups as $branchId => $group)
            @if ($byBranch)
                <tr class="group"><th colspan="{{ $span }}"><span class="group-in"><bdi>{{ $names[$branchId] ?? '' }}</bdi></span></th></tr>
            @endif
            @foreach ($group as $r)
<tr><td class="n soft">{{ $loop->iteration }}</td>{{ $cells($r) }}</tr>
            @endforeach
        @endforeach
        @if ($totals !== [] && $rows->count() === $matched)
            <tr class="sum">
                <td></td>
                @foreach ($printed as $col)
                    @if ($col['type'] === 'item' || $col['type'] === 'partner')
                        <td colspan="2">{{ __('print.count_total', ['count' => number_format($matched, 0, ',', ' ')]) }}</td>
                    @elseif ($loop->first)
                        <td>{{ __('print.count_total', ['count' => number_format($matched, 0, ',', ' ')]) }}</td>
                    @else
                        <td class="n"><span class="num">{{ array_key_exists($col['key'], $totals) ? $write($col, $totals[$col['key']]) : '' }}</span></td>
                    @endif
                @endforeach
            </tr>
        @endif
        </tbody>
    </table>
@endif

@include('print._foot', ['letter' => $letter, 'by' => true])
@endsection

@if ($report === 'recommended')
@push('scripts')
<script>
(() => {
    // "منصوح بها" : corriger une quantite avant d'imprimer. Entree / fleches : la quantite suivante ; Echap : celle
    // proposee. 0 ou vide : la ligne reste a l'ecran (barree) mais ne s'imprime pas. Gardees dans l'onglet (sessionStorage).
    const cells = [...document.querySelectorAll('td.order b[data-order]')];
    const store = key => { try { return sessionStorage.getItem('order:' + key); } catch (e) { return null; } };
    const keep = (key, value) => { try { value === null ? sessionStorage.removeItem('order:' + key) : sessionStorage.setItem('order:' + key, value); } catch (e) {} };
    // le premier nombre ecrit ("12,5", "12.5") : une lettre collee ou tapee par un clavier qui insere tout d'un coup ne compte pas
    const number = text => {
        const found = String(text).replace(/\s/g, '').match(/\d+(?:[.,]\d+)?/);
        const v = found ? parseFloat(found[0].replace(',', '.')) : 0;
        return Number.isFinite(v) && v > 0 ? v : 0;
    };
    // ecrite comme a l'ecran : "1 200", "12,50"
    const show = v => {
        const [whole, part] = (Math.abs(v - Math.round(v)) < 0.005 ? String(Math.round(v)) : v.toFixed(2)).split('.');
        return whole.replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + (part ? ',' + part : '');
    };
    // la numerotation suit les lignes imprimees, groupe par groupe ; un groupe sans ligne ne s'imprime pas
    const renumber = () => {
        let n = 0;
        let group = null;
        let shown = 0;
        const close = () => { if (group) group.classList.toggle('noprint', shown === 0); };
        for (const row of document.querySelectorAll('table.grid tbody tr')) {
            if (row.classList.contains('group')) { close(); group = row; n = 0; shown = 0; continue; }
            if (row.classList.contains('noprint')) continue;
            n++;
            shown++;
            row.cells[0].textContent = n;
        }
        close();
    };
    const apply = (cell, value) => {
        const v = number(value);
        const changed = v !== number(cell.dataset.suggested);
        cell.textContent = v ? show(v) : '0';
        cell.classList.toggle('changed', changed);
        cell.closest('tr').classList.toggle('noprint', v === 0);
        keep(cell.dataset.order, changed ? String(v) : null);
    };
    const move = (cell, step) => {
        const next = cells[cells.indexOf(cell) + step];
        if (!next) return cell.blur();
        next.focus();
        getSelection().selectAllChildren(next);
    };
    cells.forEach(cell => {
        const saved = store(cell.dataset.order);
        if (saved !== null) apply(cell, saved);
        cell.addEventListener('focus', () => getSelection().selectAllChildren(cell));
        cell.addEventListener('blur', () => { apply(cell, cell.textContent); renumber(); });
        cell.addEventListener('keydown', e => {
            if (e.key === 'Enter' || e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                move(cell, e.key === 'ArrowUp' ? -1 : 1);
            } else if (e.key === 'Escape') {
                // Echap ici remet la quantite proposee ; il ne ferme pas la page
                e.preventDefault();
                e.stopPropagation();
                cell.textContent = cell.dataset.suggested;
                cell.blur();
            } else if (e.key.length === 1 && !/[0-9.,]/.test(e.key) && !e.ctrlKey && !e.metaKey && !e.altKey) {
                e.preventDefault();
            }
        });
        cell.addEventListener('paste', e => {
            e.preventDefault();
            document.execCommand('insertText', false, (e.clipboardData.getData('text') || '').replace(/[^0-9.,]/g, ''));
        });
    });
    renumber();
})();
</script>
@endpush
@endif
