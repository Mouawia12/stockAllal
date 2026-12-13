@extends('layouts.app')

{{--
    Clients ou fournisseurs (PartnerController) : recherche (nom, code, telephone), periode, filtres actifs / bloques,
    puis chacun avec ses bons et son montant sur la periode et la date de son dernier bon. Les plus gros d'abord.
--}}
@php
    $P = __('partners');
    $title = $P['title'][$kind];
@endphp
@section('title', ($q !== '' ? "{$q} — " : '').$title.' — '.__('common.app_name'))

@push('head')
<style>
    .page-title { font-size: 20px; margin: 0 0 12px; }
    .search { display: flex; gap: 8px; margin-bottom: 12px; }
    .search input { flex: 1; font-size: 16px; padding: 10px 12px; }
    .bar { display: flex; gap: 8px 16px; flex-wrap: wrap; align-items: center; margin: 0 0 12px; }
    .chips { display: flex; gap: 6px; flex-wrap: wrap; }
    .chip { display: inline-flex; align-items: center; gap: 8px; padding: 4px 12px; border: 1px solid var(--border); border-radius: 99px; color: var(--text); font-size: 14px; background: var(--card); }
    .chip:hover { background: var(--row-hover); }
    .chip .n { font-variant-numeric: tabular-nums; font-size: 12.5px; color: var(--muted); background: var(--row-hover); border-radius: 99px; padding: 0 8px; margin-inline-end: -6px; }
    .chip.on { border-color: var(--accent); background: var(--accent-soft); color: var(--accent); font-weight: 600; }
    .chip.on .n { background: var(--card); color: var(--accent); }
    .note { margin: 0 0 12px; }
    .print-drop { margin-inline-start: auto; }
    .print-drop .drop-menu a { padding: 8px 10px; border-radius: 8px; color: var(--text); }
    .print-drop .drop-menu a:hover, .print-drop .drop-menu a:focus-visible { background: var(--row-hover); }
    /* le menu "+2" des numeros sort de la carte ; rien n'y deborde plus, les colonnes ont leur largeur */
    .people-card { overflow: visible; padding-block: 8px; }
    .people { table-layout: fixed; }
    /* ltr + end : les chiffres alignes sur leur derniere decimale, en arabe aussi */
    .people th.n, .people td.n { direction: ltr; text-align: end; white-space: nowrap; }
    .people td { height: 62px; }
    .people tbody tr:last-child > td { border-bottom: 0; }
    .people .c-branch { width: 150px; }
    .people .c-phone { width: 210px; }
    .people .c-bons { width: 84px; }
    .people .c-amount { width: 146px; }
    .people .c-last { width: 112px; }
    .people td.c-amount { font-weight: 600; }
    .people td.c-bons, .people td.c-last, .people td.c-branch { color: var(--muted); font-size: 14px; }
    /* le nom sur une ligne, son code et sa wilaya dessous ; fit-content : place au debut de la ligne, dans les deux sens */
    a.who { display: block; width: fit-content; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text); font-weight: 600; line-height: 1.45; }
    a.who:hover { color: var(--accent); text-decoration: underline; text-underline-offset: 3px; }
    .people .sub { display: flex; align-items: baseline; gap: 10px; min-width: 0; color: var(--muted); font-size: 13px; line-height: 1.4; }
    .people .sub .code { font-size: 14px; white-space: nowrap; }
    .people .sub .wilaya, .people .cut { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .people .cut { display: block; }
    .people tbody tr:focus-within > td { background: var(--row-hover); }
    @media (max-width: 960px) {
        .people .c-last { display: none; }
        .people .c-branch { width: 116px; }
        .people .c-phone { width: 184px; }
        .people .c-bons { width: 68px; }
        .people .c-amount { width: 128px; }
    }
    /* telephone : une fiche par ligne, le nom et le montant, puis le numero (qu'on appelle du doigt) et les bons */
    @media (max-width: 700px) {
        .people, .people tbody { display: block; }
        .people thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
        .people tbody tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 3px 14px; align-items: center; padding: 11px 10px; border-bottom: 1px solid var(--border); }
        .people tbody tr:last-child { border-bottom: 0; }
        .people tbody tr > td[class] { width: auto; min-width: 0; height: auto; padding: 0; border: 0; background: none; }
        .people.several tbody tr { background: hsl(var(--bh) var(--tint-s) var(--tint-l)); border-inline-start: 3px solid hsl(var(--bh) 55% var(--tint-dot-l)); }
        .people tbody td.n { direction: inherit; }
        .people td.c-who { grid-area: 1 / 1; }
        .people td.c-amount { grid-area: 1 / 2; align-self: start; }
        .people td.c-phone { grid-area: 2 / 1; }
        .people td.c-bons { grid-area: 2 / 2; font-size: 13px; }
        .people:not(:has(.c-amount)) td.c-bons { grid-area: 1 / 2; }
        .people td.c-bons:not(:empty)::before { content: attr(data-label) " "; }
        .people td.c-branch { grid-area: 3 / 1 / auto / -1; font-size: 13px; }
        .people td.c-phone:not(:has(.tels)) { display: none; }
        /* le menu "+2" : au debut de la ligne, pas au bouton (il sortait de l'ecran) */
        .tels { position: relative; }
        .tels-more { position: static; }
        .people .tels-more .drop-menu { inset-inline: 0 auto; max-width: calc(100vw - 72px); }
    }
    .pager { display: flex; justify-content: space-between; gap: 8px; margin-top: 12px; }
    .empty { padding: 26px; text-align: center; color: var(--muted); }
</style>
@endpush

@push('keys')
    @include('partials.key', ['keys' => ['F3'], 'run' => 'F3', 'label' => __('common.keys.search')])
    @include('partials.key', ['keys' => ['↑', '↓'], 'label' => __('common.keys.move')])
    @include('partials.key', ['keys' => [__('common.keys.enter')], 'label' => $P['keys']['open'][$kind]])
    @include('partials.key', ['keys' => ['Alt', '1…3'], 'label' => $P['period']])
    @include('partials.key', ['keys' => ['Alt', 'P'], 'run' => 'Alt+P', 'label' => __('print.print')])
@endpush

@section('content')
<h1 class="page-title">{{ $title }}</h1>

<form class="search" method="get" action="{{ route("{$route}.index") }}" data-live="results" data-title="{{ $title.' — '.__('common.app_name') }}">
    <div class="q-wrap">
        <input type="search" name="q" value="{{ $q }}" placeholder="{{ $P['placeholder'][$kind] }}" autocomplete="off" aria-controls="results" data-key="F3" @if ($q === '') autofocus @endif>
        <span class="live-spin" aria-hidden="true"></span>
    </div>
    @if ($period !== '365')<input type="hidden" name="period" value="{{ $period }}">@endif
    @if ($filter !== 'all')<input type="hidden" name="f" value="{{ $filter }}">@endif
    <button class="primary" type="submit">{{ $P['search'] }}</button>
</form>

@if ($outdated->isNotEmpty())
    <p class="note muted small">{{ __('partners.outdated', ['names' => $outdated->join(__('stock.js.list_separator'))]) }}</p>
@endif

{{-- filtres, liste et pages : remplaces pendant la frappe (partners/_list, ?partial=1) --}}
<div id="results" data-live-results>
    @include('partners._list')
</div>
@include('partials.live-search')
@include('partners._phones-style')
@endsection

@push('scripts')
<script>
(() => {
    // fleches d'un nom a l'autre (depuis la recherche aussi), Entree ouvre la fiche, Echap revient a la recherche.
    // L'ecouteur est sur #results : la liste y est remplacee pendant la frappe.
    const input = document.querySelector('form.search input[name=q]');
    const results = document.getElementById('results');
    const links = () => [...results.querySelectorAll('table.people a.who')];
    input.addEventListener('keydown', e => {
        if (e.key !== 'ArrowDown') return;
        const first = links()[0];
        if (first) { e.preventDefault(); first.focus(); }
    });
    results.addEventListener('keydown', e => {
        const link = e.target.closest('a.who');
        if (!link) return;
        if (e.key === 'Escape') { e.preventDefault(); input.focus(); return; }
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
        e.preventDefault();
        const list = links();
        const i = list.indexOf(link) + (e.key === 'ArrowDown' ? 1 : -1);
        if (i < 0) input.focus();
        else list[Math.min(i, list.length - 1)].focus();
    });
})();
</script>
@endpush
