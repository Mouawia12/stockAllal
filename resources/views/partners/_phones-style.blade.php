{{-- Style et geste des numeros (partners/_phones, et la fiche). A inclure une fois dans la page. --}}
@push('head')
<style>
    .tel { color: inherit; font-variant-numeric: tabular-nums; direction: ltr; unicode-bidi: isolate; white-space: nowrap; }
    .tel-line { display: flex; align-items: baseline; gap: 7px; min-width: 0; }
    .tel-label { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--muted); font-size: 12.5px; }
    .tels { display: flex; align-items: center; gap: 8px; }
    .tels-top { min-width: 0; line-height: 1.45; }
    .tels-more summary { display: inline-grid; place-items: center; min-width: 30px; height: 24px; padding: 0 8px; border: 1px solid var(--border); border-radius: 99px;
        background: var(--card); color: var(--accent); font-size: 12.5px; font-weight: 600; }
    .tels-more summary:hover, .tels-more[open] summary { border-color: var(--accent); background: var(--accent-soft); }
    .tels-more .drop-menu { width: max-content; min-width: 210px; max-width: min(330px, calc(100vw - 32px)); padding: 8px 14px; }
    .tels-more .tel-line { padding: 5px 0; }
    .tels-more .drop-menu .tel { font-weight: 600; }
    .tels-more .drop-menu .tel-label { white-space: normal; overflow-wrap: anywhere; }
    .tels-raw { margin: 6px 0 2px; padding-top: 8px; border-top: 1px solid var(--border); font-size: 12.5px; line-height: 1.5; color: var(--muted); }
    .tels-raw span { display: block; }
    .tels-raw bdi { overflow-wrap: anywhere; }
    /* a la souris, un numero est un texte qu'on selectionne ; au doigt, on l'appelle */
    @media (hover: hover) { a.tel { cursor: text; } a.tel:hover { color: inherit; } }
    @media (hover: none) { a.tel { color: var(--accent); } }
</style>
@endpush
@push('scripts')
<script>
document.addEventListener('click', e => {
    if (e.target.closest('a.tel') && matchMedia('(hover: hover)').matches) e.preventDefault();
});
</script>
@endpush
