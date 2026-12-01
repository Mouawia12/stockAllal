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
                // la quantite a demander, corrigee a la main avant d'imprimer (le script en bas de page), et avant elle
                // combien en tient un carton : la quantite passe alors a des cartons entiers. A l'ecran la case a remplir
                // (noprint) ; sur le papier et dans le PDF seulement le nombre de cartons qui en sort, "8" (paper-only), pour
                // qui prepare : jamais ce qu'on a tape (demande le 01/12/2026)
                'order' => '<td class="n carton"><b class="num noprint" contenteditable="true" spellcheck="false" inputmode="decimal" data-carton="'.e($r['key']).'"></b>'
                    .'<span class="times noprint"></span><span class="num paper-only"></span></td><td class="n order"><b class="num" contenteditable="true" spellcheck="false" inputmode="decimal" data-order="'.e($r['branch_id'].'|'.$r['key'])
                    .'" data-suggested="'.e($qty($v)).'">'.e($qty($v)).'</b></td>',
                default => '<td class="n">'.($col['strong'] ? '<b class="num">' : '<span class="num">').e($write($col, $v)).($col['strong'] ? '</b>' : '</span>').'</td>',
            };
        }

        return new Illuminate\Support\HtmlString($html);
    };
    $sorted = collect($columns)->firstWhere('key', $sort);
    // "منصوح بها" = une commande qu'on corrige avant de l'imprimer : une ligne s'y ajoute (un article cherche, ou un texte
    // libre) ou s'en retire, a l'ecran seulement (le script en bas de page)
    $order = $report === 'recommended';
    // les lignes sous le nom de leur branche (PRINT_BY_BRANCH, plusieurs branches) ; sinon un seul groupe sans titre.
    // La commande : chaque branche du rapport a son groupe, meme sans ligne (on peut y en ajouter), sauf celle qui fournit
    $byBranch = in_array($report, Reports::PRINT_BY_BRANCH, true) && $several;
    $groups = match (true) {
        $order && $byBranch => $scope->reject(fn ($b) => $b->id === $source?->id)->sortBy(fn ($b) => mb_strtolower($b->name))
            ->mapWithKeys(fn ($b) => [$b->id => $rows->where('branch_id', $b->id)]),
        $byBranch => $rows->groupBy('branch_id')->sortBy(fn ($group, $id) => mb_strtolower($names[$id] ?? '')),
        default => collect([($order ? $scope->first()?->id : null) ?? 0 => $rows]),
    };
    $addable = $order && $groups->keys()->every(fn ($id) => $id > 0);
    $span = 1 + collect($printed)->sum(fn (array $col) => match ($col['type']) { 'item', 'partner', 'order' => 2, default => 1 }) + ($order ? 1 : 0);
    $orderTexts = [
        'find' => $R['print']['find_item'],
        'none' => $R['print']['no_item'],
        'stock' => $R['print']['item_stock'],
        'remove' => $R['print']['remove_line'],
        'restore' => $R['print']['restore_line'],
    ];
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
        main.sheet td.carton { width: 22mm; white-space: nowrap; }
        main.sheet td.carton b[contenteditable] { display: inline-block; min-width: 11mm; padding: 0 1.5mm; border: 1px dashed #b3c2c8; border-radius: 3px; background: #fafcfd; color: #3d4d55; cursor: text; text-align: end; }
        main.sheet td.carton b[contenteditable]:empty::before { content: "—"; color: #a3b0b5; }
        main.sheet td.carton b[contenteditable]:focus { outline: 2px solid var(--tool); outline-offset: 1px; background: #fff; }
        main.sheet td.carton b[contenteditable]:focus:empty::before { content: ""; }
        main.sheet td.carton .times { display: inline-block; min-width: 8mm; margin-inline-start: 1.5mm; color: #5b6975; font-size: .9em; direction: ltr; unicode-bidi: isolate; text-align: start; }
        main.sheet th.carton { color: #5b6975; font-weight: 500; }
    }
    /* sur le papier : le nombre de cartons, "8" */
    table.grid td.carton .paper-only { direction: ltr; unicode-bidi: isolate; white-space: nowrap; font-weight: 600; }
    @media screen {
        /* une ligne retiree (quantite 0, ou ×) : barree a l'ecran, absente du papier ; ↺ la remet */
        main.sheet tr.off td:not(.act) { opacity: .4; }
        main.sheet tr.off td:not(.order):not(.act) { text-decoration: line-through; }
        /* retirer / remettre une ligne : au bout de la ligne, discret jusqu'au survol */
        main.sheet th.act, main.sheet td.act { width: 1%; padding-inline: .5mm; }
        main.sheet td.act button { display: grid; place-items: center; width: 6.5mm; height: 6.5mm; padding: 0; border: 1px solid transparent; border-radius: 4px; background: none; color: #8a979e; cursor: pointer; }
        main.sheet td.act button svg { width: 3.6mm; height: 3.6mm; fill: none; stroke: currentColor; stroke-width: 2.2; stroke-linecap: round; stroke-linejoin: round; }
        main.sheet tr:hover td.act button, main.sheet td.act button:focus-visible { color: #17222b; border-color: #c7ced3; }
        main.sheet td.act button:hover { background: #eef3f6; }
        main.sheet tr.off td.act button { color: var(--tool); border-color: #9fc0cb; }
        main.sheet td.act button:focus-visible { outline: 2px solid var(--tool); outline-offset: 1px; }
        /* ajouter une ligne : sous le groupe, sur toute la largeur */
        main.sheet tr.add td { padding: 1mm 0 2mm; border-bottom: 0; }
        main.sheet button.add-line { display: inline-flex; align-items: center; gap: 1.5mm; padding: .6mm 2.5mm; border: 1px dashed #9fc0cb; border-radius: 4px; background: none; color: var(--tool); font: inherit; font-weight: 600; cursor: pointer; }
        main.sheet button.add-line svg { width: 3.4mm; height: 3.4mm; fill: none; stroke: currentColor; stroke-width: 2.4; stroke-linecap: round; }
        main.sheet button.add-line:hover { border-style: solid; background: #f1f7f9; }
        main.sheet button.add-line:focus-visible { outline: 2px solid var(--tool); outline-offset: 1px; }
        /* une ligne ajoutee : la designation se cherche (code ou nom) et se tape */
        main.sheet td.pick { position: relative; }
        /* en cours de frappe : une case (le texte a la place de celui des autres lignes, le cadre sur la marge de la case) */
        main.sheet td.pick { cursor: text; }
        main.sheet td.pick bdi[contenteditable] { display: block; min-height: 1.4em; margin-inline: calc(-1.5mm - 1px); padding: 0 1.5mm; border: 1px dashed #7d9aa6; border-radius: 3px; background: #f1f7f9; }
        main.sheet td.pick bdi[contenteditable]:empty::before { content: attr(data-placeholder); color: #8a979e; }
        main.sheet td.pick bdi[contenteditable]:focus { outline: 2px solid var(--tool); outline-offset: 1px; background: #fff; }
        /* ecrite : un texte comme celui des autres lignes, aligne comme eux (un clic dans la case la reprend) */
        main.sheet tr.extra td.pick bdi[contenteditable]:not(:focus):not(:empty) { display: inline; margin: 0; padding: 0; border: 0; background: none; }
        .suggest { position: absolute; z-index: 3; top: calc(100% - .4mm); inset-inline: 0; min-width: 80mm; max-height: 72mm; overflow-y: auto; padding: 1mm; background: #fff; border: 1px solid #c7ced3; border-radius: 6px; box-shadow: 0 6px 22px rgba(23, 34, 43, .16); font-size: 1.02em; }
        .suggest button { display: grid; grid-template-columns: auto 1fr auto; align-items: baseline; gap: 3mm; width: 100%; padding: 1.2mm 2mm; border: 0; border-radius: 4px; background: none; color: #17222b; font: inherit; text-align: start; cursor: pointer; }
        .suggest button.on { background: #e1eef2; }
        .suggest button b { color: var(--tool); }
        .suggest p { margin: 0; padding: 1.2mm 2mm; color: #5b6975; }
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
    // la commande : a qui on l'envoie
    $report === 'recommended' && $source ? __('reports.print.source', ['name' => $source->name]) : null,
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

{{-- la commande : le message revient quand toutes ses lignes sont retirees --}}
@if ($rows->isEmpty() || $addable)
    <p class="empty" id="order-empty" @if ($rows->isNotEmpty()) hidden @endif>{{ $Pr['nothing'] }}</p>
@endif
@if ($rows->isNotEmpty() || $addable)
    <table class="grid" @if ($order) id="order" data-items="{{ route('dashboard.reports.items') }}" data-source="{{ $source?->id }}" @endif>
        <thead>
        <tr>
            <th class="n">#</th>
            @foreach ($printed as $col)
                @if ($col['type'] === 'item' || $col['type'] === 'partner')
                    <th>{{ $R['cols']['code'] }}</th>
                    <th style="width: 100%">{{ $R['cols'][$col['type'] === 'item' ? 'designation' : $col['label']] }}</th>
                @else
                    @if ($col['type'] === 'order')<th class="n carton"><span class="noprint">{{ $R['cols']['carton'] }}</span><span class="paper-only">{{ $R['cols']['cartons'] }}</span></th>@endif
                    <th @class(['n' => $numeric($col)])>{{ $R['cols'][$col['label']] }}</th>
                @endif
            @endforeach
            @if ($order)<th class="act noprint"></th>@endif
        </tr>
        </thead>
        <tbody>
        {{-- chaque ligne d'un seul tenant ($cells), collee au bord : pas de blancs repetes des milliers de fois --}}
        @foreach ($groups as $branchId => $group)
            @if ($byBranch)
                <tr class="group"><th colspan="{{ $span }}"><span class="group-in"><bdi>{{ $names[$branchId] ?? '' }}</bdi></span></th></tr>
            @endif
            @foreach ($group as $r)
<tr><td class="n soft">{{ $loop->iteration }}</td>{{ $cells($r) }}@if ($order)<td class="act noprint"></td>@endif</tr>
            @endforeach
            @if ($addable)
                <tr class="add noprint" data-branch="{{ $branchId }}"><td colspan="{{ $span }}"><button type="button" class="add-line"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>{{ $R['print']['add_line'] }}</button></td></tr>
            @endif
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

@if ($addable)
@php
    // une ligne ajoutee a la main : les memes cases qu'une ligne de la liste, vides (la designation se cherche)
    $blank = collect($printed)->map(fn (array $col) => match ($col['type']) {
        'item' => '<td class="k"><span class="code ltr"></span></td><td class="pick"><bdi contenteditable="true" spellcheck="false" data-placeholder="'.e($R['print']['find_item']).'"></bdi></td>',
        'order' => '<td class="n carton"><b class="num noprint" contenteditable="true" spellcheck="false" inputmode="decimal" data-carton=""></b><span class="times noprint"></span><span class="num paper-only"></span></td>'
            .'<td class="n order"><b class="num" contenteditable="true" spellcheck="false" inputmode="decimal" data-order="" data-suggested="1">1</b></td>',
        'partner' => '<td></td><td></td>',
        default => '<td></td>',
    })->join('');
@endphp
@push('scripts')
<template id="order-line"><tr class="extra"><td class="n soft"></td>{!! $blank !!}<td class="act noprint"></td></tr></template>
<script>
(() => {
    // "منصوح بها" : corriger la commande avant de l'imprimer.
    // La quantite : un clic ; Entree / fleches : la case du dessous / dessus ; Echap : la quantite proposee (ou plus de
    // carton). 0 ou × : la ligne reste a l'ecran (barree) mais ne s'imprime pas ; ↺ la remet.
    // "في الكرتون" : la quantite passe au nombre de cartons entiers au-dessus, "× 5" dit combien ; sur le papier et dans le
    // PDF, ce nombre seul, "5". Aucun carton connu : la colonne ne va pas sur le papier.
    // "إضافة سطر" : une ligne sous la branche qui commande ; sa designation cherche (code ou nom) parmi ce qu'a la branche
    // qui fournit (dashboard.reports.items), sinon reste le texte tape ; × l'enleve.
    // Gardes dans l'onglet (sessionStorage) : la quantite tapee, et les lignes ajoutees de cette commande ; le carton d'un
    // article, sur ce poste (localStorage) : c'est une donnee de l'article, la meme a chaque commande.
    const table = document.getElementById('order');
    if (!table) return;
    const T = @json($orderTexts);
    const empty = document.getElementById('order-empty');
    const blank = document.getElementById('order-line');
    const icons = {
        remove: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/></svg>',
        restore: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 12a7.5 7.5 0 1 0 2.4-5.5"/><path d="M4.5 4.5v4h4"/></svg>',
    };
    const read = (store, key) => { try { return window[store].getItem(key); } catch (e) { return null; } };
    const write = (store, key, value) => { try { value === null ? window[store].removeItem(key) : window[store].setItem(key, value); } catch (e) {} };
    // le premier nombre ecrit ("12,5", "12.5") : une lettre collee ou tapee par un clavier qui insere tout d'un coup ne compte pas
    const number = text => {
        const found = String(text ?? '').replace(/\s/g, '').match(/\d+(?:[.,]\d+)?/);
        const v = found ? parseFloat(found[0].replace(',', '.')) : 0;
        return Number.isFinite(v) && v > 0 ? v : 0;
    };
    // ecrite comme a l'ecran : "1 200", "12,50"
    const show = v => {
        const [whole, part] = (Math.abs(v - Math.round(v)) < 0.005 ? String(Math.round(v)) : v.toFixed(2)).split('.');
        return whole.replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + (part ? ',' + part : '');
    };
    const plain = cell => cell.addEventListener('paste', e => {
        e.preventDefault();
        document.execCommand('insertText', false, cell.dataset.carton !== undefined || cell.dataset.order !== undefined
            ? (e.clipboardData.getData('text') || '').replace(/[^0-9.,]/g, '')
            : (e.clipboardData.getData('text') || '').replace(/\s+/g, ' '));
    });

    // les lignes ajoutees de cette commande (la branche qui fournit) : {id, branch, key, code, name, base, per}
    const extraKey = 'order-extra:' + (table.dataset.source || '');
    let extras = [];
    try { extras = JSON.parse(read('sessionStorage', extraKey) || '[]'); } catch (e) {}
    if (!Array.isArray(extras)) extras = [];
    // une ligne ouverte puis laissee vide ne revient pas
    extras = extras.filter(x => x && (x.name || x.code));
    const saveExtras = () => write('sessionStorage', extraKey, extras.length ? JSON.stringify(extras) : null);

    const lines = [];
    const shown = () => lines.filter(l => !l.row.classList.contains('noprint'));
    // la colonne des cartons sur le papier : seulement si au moins une ligne imprimee en a
    const paperColumn = () => {
        const used = shown().some(l => l.paper.textContent !== '');
        table.querySelectorAll('th.carton, td.carton').forEach(cell => cell.classList.toggle('noprint', !used));
    };
    // la numerotation suit les lignes imprimees, groupe par groupe ; un groupe sans ligne ne s'imprime pas
    const renumber = () => {
        let n = 0;
        let group = null;
        let count = 0;
        const close = () => { if (group) group.classList.toggle('noprint', count === 0); };
        for (const row of table.tBodies[0].rows) {
            if (row.classList.contains('group')) { close(); group = row; n = 0; count = 0; continue; }
            if (row.classList.contains('add')) continue;
            // une ligne retiree n'a plus de numero : l'ecran dit ce que le papier dira
            if (row.classList.contains('noprint')) { row.cells[0].textContent = ''; continue; }
            n++;
            count++;
            row.cells[0].textContent = n;
        }
        close();
    };
    // plus aucune ligne a imprimer : "rien a imprimer" sur le papier, sans tableau vide
    const refresh = () => {
        renumber();
        paperColumn();
        const any = shown().length > 0;
        table.classList.toggle('noprint', !any);
        if (empty) empty.hidden = any;
    };
    // la quantite affichee (et imprimee) : la base (tapee, sinon proposee), en cartons entiers quand on sait le carton
    const render = line => {
        const per = number(line.box.textContent);
        const v = per > 0 && line.base > 0 ? Math.round(Math.ceil(line.base / per - 1e-9) * per * 100) / 100 : line.base;
        line.qty.textContent = v ? show(v) : '0';
        line.qty.classList.toggle('changed', !line.extra && v !== line.suggested);
        line.row.classList.toggle('off', v === 0);
        line.row.classList.toggle('noprint', v === 0 || (line.extra !== null && !line.extra.name && !line.extra.code));
        line.times.textContent = per > 0 && v > 0 ? '× ' + show(v / per) : '';
        line.paper.textContent = per > 0 && v > 0 ? show(v / per) : '';
        // une ligne de la liste retiree se remet (↺) ; une ligne ajoutee s'en va (×)
        const back = v === 0 && !line.extra;
        line.button.innerHTML = back ? icons.restore : icons.remove;
        line.button.title = back ? T.restore : T.remove;
        line.button.setAttribute('aria-label', line.button.title);
    };
    const setBase = (line, value) => {
        line.base = value;
        if (line.extra) {
            line.extra.base = value;
            saveExtras();
        } else {
            write('sessionStorage', 'order:' + line.qty.dataset.order, value === line.suggested ? null : String(value));
        }
        render(line);
    };
    // le carton d'un article : sur ce poste, pour chacune de ses lignes ; d'un texte libre : sur sa ligne
    const cartonOf = line => line.box.dataset.carton
        ? number(read('localStorage', 'carton:' + line.box.dataset.carton))
        : number(line.extra?.per);
    const setCarton = (line, value) => {
        const key = line.box.dataset.carton;
        if (key) {
            write('localStorage', 'carton:' + key, value ? String(value) : null);
        } else if (line.extra) {
            line.extra.per = value;
            saveExtras();
        }
        lines.filter(l => l === line || (key && l.box.dataset.carton === key)).forEach(l => { l.box.textContent = value ? show(value) : ''; render(l); });
    };
    // × : une ligne ajoutee s'en va ; une ligne de la liste passe a 0 (barree), ↺ la remet
    const drop = line => {
        if (line.extra) {
            line.gone = true;
            const add = line.row.parentNode.querySelector('tr.add[data-branch="' + line.extra.branch + '"]');
            const focused = line.row.contains(document.activeElement);
            extras = extras.filter(x => x !== line.extra);
            saveExtras();
            lines.splice(lines.indexOf(line), 1);
            line.row.remove();
            if (focused) add?.querySelector('button').focus();
        } else {
            setBase(line, line.base === 0 ? line.suggested : 0);
        }
        refresh();
    };
    const move = (cell, step) => {
        const list = [...table.querySelectorAll(cell.dataset.carton !== undefined ? 'td.carton b[contenteditable]' : 'td.order b[contenteditable]')];
        const next = list[list.indexOf(cell) + step];
        if (!next) return cell.blur();
        next.focus();
        getSelection().selectAllChildren(next);
    };
    const editable = (cell, done, escape) => {
        cell.addEventListener('focus', () => { cell.dataset.before = cell.textContent; getSelection().selectAllChildren(cell); });
        cell.addEventListener('blur', () => { if (cell.textContent !== cell.dataset.before) done(number(cell.textContent)); refresh(); });
        cell.addEventListener('keydown', e => {
            if (e.key === 'Enter' || e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                move(cell, e.key === 'ArrowUp' ? -1 : 1);
            } else if (e.key === 'Escape') {
                // Echap ici remet la case ; il ne ferme pas la page
                e.preventDefault();
                e.stopPropagation();
                escape();
                cell.dataset.before = cell.textContent;
                cell.blur();
            } else if (e.key.length === 1 && !/[0-9.,]/.test(e.key) && !e.ctrlKey && !e.metaKey && !e.altKey) {
                e.preventDefault();
            }
        });
        plain(cell);
    };
    const attach = (row, extra) => {
        const qty = row.querySelector('td.order b[data-order]');
        const line = {row, qty, extra, box: row.querySelector('td.carton b[data-carton]'), times: row.querySelector('td.carton .times'),
            paper: row.querySelector('td.carton .paper-only'), suggested: number(qty.dataset.suggested), button: document.createElement('button')};
        line.button.type = 'button';
        line.button.addEventListener('click', () => drop(line));
        row.querySelector('td.act').append(line.button);
        const saved = extra ? null : read('sessionStorage', 'order:' + qty.dataset.order);
        line.base = extra ? number(extra.base) : (saved === null ? line.suggested : number(saved));
        const per = cartonOf(line);
        line.box.textContent = per ? show(per) : '';
        editable(qty, value => setBase(line, value), () => setBase(line, line.suggested));
        editable(line.box, value => setCarton(line, value), () => setCarton(line, 0));
        lines.push(line);
        render(line);
        return line;
    };

    // une ligne ajoutee : sa designation cherche un article (code ou nom) dans ce qu'a la branche qui fournit ; ↑ ↓ et
    // Entree le choisissent (son code, sa designation, son carton) ; sans choix, le texte tape reste tel quel
    const describe = line => {
        const x = line.extra;
        line.qty.dataset.order = x.branch + '|' + (x.key || 'x' + x.id);
        line.box.dataset.carton = x.key;
        line.row.querySelector('td.k .code').textContent = x.code;
        line.row.classList.toggle('picked', x.code !== '');
    };
    const choose = (line, pick, item) => {
        // deja sur la commande : sa quantite (remise si elle etait retiree), plutot que l'article deux fois
        const twin = lines.find(l => l !== line && l.qty.dataset.order === line.extra.branch + '|' + item.key);
        if (twin) {
            drop(line);
            if (twin.base === 0) setBase(twin, twin.suggested || 1);
            refresh();
            twin.qty.focus();
            return;
        }
        Object.assign(line.extra, {key: item.key, code: item.code, name: item.designation || item.code});
        saveExtras();
        describe(line);
        pick.textContent = line.extra.name;
        const per = cartonOf(line);
        line.box.textContent = per ? show(per) : '';
        render(line);
        refresh();
        line.qty.focus();
    };
    const search = (line, pick) => {
        const list = document.createElement('div');
        list.className = 'suggest noprint';
        list.setAttribute('role', 'listbox');
        list.hidden = true;
        pick.after(list);
        let found = [];
        let on = -1;
        let timer = 0;
        let ask = null;
        let asked = 0;
        let before = null;
        // une recherche pas encore revenue ; Entree tapee pendant ce temps : le premier article trouve, sinon le texte
        let pending = false;
        let waiting = false;
        const close = () => { clearTimeout(timer); ask?.abort(); pending = false; waiting = false; list.hidden = true; found = []; on = -1; };
        const mark = i => {
            on = i;
            [...list.children].forEach((b, n) => b.classList.toggle('on', n === i));
            list.children[i]?.scrollIntoView({block: 'nearest'});
        };
        const fill = items => {
            pending = false;
            if (waiting) {
                close();
                if (items[0]) choose(line, pick, items[0]);
                else { commit(); line.qty.focus(); }
                return;
            }
            found = items;
            list.replaceChildren();
            if (!items.length) {
                const none = document.createElement('p');
                none.textContent = T.none;
                list.append(none);
            }
            items.forEach((item, i) => {
                const option = document.createElement('button');
                option.type = 'button';
                option.tabIndex = -1;
                option.setAttribute('role', 'option');
                const code = document.createElement('span');
                code.className = 'code ltr';
                code.textContent = item.code;
                const name = document.createElement('bdi');
                name.textContent = item.designation || '';
                const qty = document.createElement('b');
                qty.className = 'num';
                qty.textContent = show(item.stock);
                qty.title = T.stock;
                option.append(code, name, qty);
                // le clic ne prend pas le focus : la case de recherche le garde
                option.addEventListener('mousedown', e => e.preventDefault());
                option.addEventListener('mousemove', () => { if (on !== i) mark(i); });
                option.addEventListener('click', () => { close(); choose(line, pick, item); });
                list.append(option);
            });
            mark(items.length ? 0 : -1);
            list.hidden = false;
        };
        const run = () => {
            timer = 0;
            const q = pick.textContent.trim();
            ask?.abort();
            if (q === '') { close(); return; }
            pending = true;
            ask = new AbortController();
            const n = ++asked;
            const url = new URL(table.dataset.items, location.href);
            url.search = new URLSearchParams({q, branch: line.extra.branch, source: table.dataset.source || ''});
            fetch(url, {headers: {Accept: 'application/json'}, signal: ask.signal})
                .then(r => (r.ok ? r.json() : Promise.reject(r)))
                .then(data => { if (n === asked && document.activeElement === pick) fill(Array.isArray(data.items) ? data.items : []); })
                .catch(() => { if (n === asked && waiting) { close(); commit(); line.qty.focus(); } });
        };
        // le texte tape devient la designation (une ligne sans article choisi)
        const commit = () => {
            const text = pick.textContent.replace(/\s+/g, ' ').trim();
            if (pick.textContent !== text) pick.textContent = text;
            if (text !== line.extra.name) {
                line.extra.name = text;
                saveExtras();
            }
            render(line);
            refresh();
        };
        pick.addEventListener('focus', () => { before = {key: line.extra.key, code: line.extra.code, name: line.extra.name}; });
        // un clic dans la case, hors du texte, la reprend aussi
        pick.parentNode.addEventListener('mousedown', e => { if (e.target === pick.parentNode) { e.preventDefault(); pick.focus(); } });
        pick.addEventListener('input', () => {
            // un texte retouche n'est plus l'article choisi : on cherche de nouveau
            if (line.extra.code !== '' || line.extra.key !== '') {
                Object.assign(line.extra, {key: '', code: ''});
                describe(line);
                const per = cartonOf(line);
                line.box.textContent = per ? show(per) : '';
            }
            clearTimeout(timer);
            pending = pick.textContent.trim() !== '';
            timer = setTimeout(run, 220);
        });
        pick.addEventListener('keydown', e => {
            if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && found.length) {
                e.preventDefault();
                mark((on + (e.key === 'ArrowDown' ? 1 : -1) + found.length) % found.length);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (pending) {
                    waiting = true;
                    if (timer) { clearTimeout(timer); run(); }
                    return;
                }
                const item = !list.hidden ? found[on] : null;
                close();
                if (item) {
                    choose(line, pick, item);
                } else {
                    commit();
                    line.qty.focus();
                }
            } else if (e.key === 'Escape') {
                // Echap : ferme la liste, sinon remet la ligne comme avant ; une ligne restee vide s'en va. Jamais la page.
                e.preventDefault();
                e.stopPropagation();
                if (!list.hidden) { close(); return; }
                if (!before || (!before.name && !before.code)) { drop(line); return; }
                Object.assign(line.extra, before);
                saveExtras();
                describe(line);
                pick.textContent = line.extra.name;
                pick.blur();
            }
        });
        pick.addEventListener('blur', () => { close(); if (!line.gone) commit(); });
        plain(pick);
    };
    const addRow = (add, extra, focus) => {
        const row = blank.content.firstElementChild.cloneNode(true);
        add.before(row);
        const pick = row.querySelector('td.pick bdi');
        pick.textContent = extra.name;
        const line = {extra, row, qty: row.querySelector('td.order b[data-order]'), box: row.querySelector('td.carton b[data-carton]')};
        describe(line);
        const made = attach(row, extra);
        search(made, pick);
        if (focus) pick.focus();
        return made;
    };

    table.querySelectorAll('td.order b[data-order]').forEach(qty => attach(qty.closest('tr'), null));
    table.querySelectorAll('tr.add').forEach(add => {
        extras.filter(x => String(x.branch) === add.dataset.branch).forEach(x => addRow(add, x, false));
        add.querySelector('button').addEventListener('click', () => {
            const extra = {id: Date.now().toString(36) + Math.random().toString(36).slice(2, 6), branch: Number(add.dataset.branch), key: '', code: '', name: '', base: 1, per: 0};
            extras.push(extra);
            addRow(add, extra, true);
            refresh();
        });
    });
    saveExtras();
    refresh();
})();
</script>
@endpush
@endif
