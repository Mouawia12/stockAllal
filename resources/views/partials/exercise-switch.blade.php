{{--
    Menu "السنة المالية" de la barre du haut (App\Http\Middleware\ViewExercise) : l'exercice en cours, ou un exercice
    clos d'une branche dont le compte voit les ventes ; seulement s'il y en a. Un POST, comme le selecteur de branche.
    Ouverture / fermeture : details.drop dans layouts/app. Sur l'exercice en cours, le bouton n'est que son icone (la barre
    tient sur une ligne, demande le 01/12/2026) ; un exercice clos ouvert, lui, se lit en toutes lettres.
    Plusieurs branches : une ligne par branche, ses annees closes dans un panneau a cote, ouvert au survol, par Entree ou
    par la fleche vers lui (demande le 02/12/2026 : une seule longue liste melangeait les branches). Le panneau s'ouvre du
    cote de la fin de ligne, de l'autre s'il n'y a pas la place ; sur telephone, sous la branche. Une seule branche : ses
    annees directement.
--}}
@php
    $exUser = auth()->user();
    $exChoices = $exUser && $exUser->can('sales.view') ? App\Models\Exercise::closedOf($exUser->salesBranchIds()) : collect();
    $exViewing = $viewingExercise ?? null;
    // par branche, dans l'ordre de leur nom ; dans chacune, la plus recente d'abord (closedOf)
    $exBranches = $exChoices->groupBy('branch_id')->sortBy(fn ($years) => mb_strtolower($years->first()->branch->name));
    $exSeveral = $exBranches->count() > 1;
    $exCheck = '<svg class="ex-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
@endphp
@if ($exChoices->isNotEmpty())
    <details @class(['drop', 'exercise', 'picked' => $exViewing])>
        <summary title="{{ __('exercises.title') }}: {{ $exViewing ? $exViewing->name : __('exercises.current') }}" aria-label="{{ __('exercises.title') }}: {{ $exViewing ? $exViewing->name : __('exercises.current') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
            @if ($exViewing)
                @if ($exSeveral)<span class="bdot" style="--bh: {{ $exViewing->branch->hue() }}"></span>@endif
                <span class="ex-label">{{ $exViewing->name }}</span>
            @endif
            <svg class="chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
        </summary>
        <form class="drop-menu ex-menu" method="post" action="{{ route('exercise') }}">
            @csrf
            <button type="submit" name="exercise_id" value="" @class(['ex-now', 'on' => ! $exViewing])>
                <span class="ex-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M8.5 15l2.2 2.2 4.8-4.8"/></svg></span>
                <span class="ex-txt"><b>{{ __('exercises.current') }}</b><span>{{ __('exercises.current_help') }}</span></span>
                @if (! $exViewing){!! $exCheck !!}@endif
            </button>
            <p class="ex-head">{{ __('exercises.closed') }}</p>
            @if ($exSeveral)
                @foreach ($exBranches as $years)
                    @php
                        $exBranch = $years->first()->branch;
                        $exCount = trans_choice('exercises.years', $years->count(), ['count' => $years->count()]);
                    @endphp
                    <div @class(['ex-branch', 'has-on' => $exViewing && $years->contains('id', $exViewing->id)])>
                        <button type="button" class="ex-open" aria-haspopup="true" aria-expanded="false" title="{{ $exCount }}">
                            <span class="bdot" style="--bh: {{ $exBranch->hue() }}"></span>
                            <span class="ex-name">{{ $exBranch->name }}</span>
                            <span class="ex-count">{{ $years->count() }}</span>
                            <svg class="ex-side" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 6l6 6-6 6"/></svg>
                        </button>
                        <div class="ex-sub" role="group" aria-label="{{ __('exercises.of_branch', ['branch' => $exBranch->name]) }}">
                            <p class="ex-sub-head"><span class="bdot" style="--bh: {{ $exBranch->hue() }}"></span><b>{{ $exBranch->name }}</b><span>{{ $exCount }}</span></p>
                            @foreach ($years as $ex)
                                @include('partials.exercise-year', ['ex' => $ex, 'on' => $exViewing?->id === $ex->id, 'check' => $exCheck])
                            @endforeach
                        </div>
                    </div>
                @endforeach
            @else
                @foreach ($exChoices as $ex)
                    @include('partials.exercise-year', ['ex' => $ex, 'on' => $exViewing?->id === $ex->id, 'check' => $exCheck])
                @endforeach
            @endif
        </form>
    </details>
    @once
    <style>
        /* comme le selecteur de branche (partials/branch-switch) ; un exercice clos ouvert se voit (accent) */
        .exercise summary { display: flex; align-items: center; gap: 6px; padding: 5px 10px; border: 1px solid var(--border);
            border-radius: 99px; color: var(--text); font-size: 14px; font-weight: 500; white-space: nowrap; max-width: 200px; }
        .exercise summary:hover { background: var(--row-hover); }
        .exercise[open] summary { border-color: var(--accent); }
        .exercise.picked summary { border-color: var(--accent); background: var(--accent-soft); color: var(--accent); font-weight: 600; }
        .exercise summary svg { width: 17px; height: 17px; flex: none; color: var(--accent); }
        .exercise summary .chev { width: 14px; height: 14px; color: var(--muted); }
        .ex-label { overflow: hidden; text-overflow: ellipsis; }

        /* le menu : l'annee en cours, puis les branches (ou les annees d'une seule branche) */
        .exercise .ex-menu { width: 300px; gap: 2px; }
        .ex-menu button { display: flex; align-items: center; gap: 10px; width: 100%; padding: 8px 10px; border: 0; border-radius: 8px;
            background: none; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
        .ex-menu button:hover, .ex-branch.open > .ex-open { background: var(--row-hover); }
        .ex-menu button:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }
        .ex-check { width: 16px; height: 16px; flex: none; margin-inline-start: auto; color: var(--accent); }
        .ex-now { padding-block: 9px; }
        .ex-now .ex-ic { display: grid; place-items: center; width: 32px; height: 32px; flex: none; border-radius: 9px; background: var(--accent-soft); color: var(--accent); }
        .ex-now .ex-ic svg { width: 18px; height: 18px; }
        .ex-now .ex-txt { display: flex; flex-direction: column; min-width: 0; line-height: 1.35; }
        .ex-now .ex-txt span { color: var(--muted); font-size: 12.5px; }
        .ex-now.on { background: var(--accent-soft); }
        .ex-now.on b { color: var(--accent); }
        .ex-head { margin: 4px -6px 0; padding: 10px 16px 4px; border-top: 1px solid var(--border); color: var(--muted); font-size: 12.5px; font-weight: 600; }

        /* une branche : sa pastille, son nom, combien d'annees closes, et la fleche vers son panneau */
        .ex-branch { position: relative; }
        .ex-open .ex-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 500; }
        .ex-count { min-width: 24px; padding: 0 7px; border: 1px solid var(--border); border-radius: 99px; background: var(--card); color: var(--muted);
            font-size: 12px; font-weight: 600; line-height: 20px; text-align: center; font-variant-numeric: tabular-nums; }
        .ex-side { width: 15px; height: 15px; flex: none; color: var(--muted); }
        /* la fleche montre le cote du panneau : la fin de ligne, ou l'autre quand la place manque (.flip, choisi a l'ouverture) */
        [dir="rtl"] .ex-side, [dir="ltr"] .ex-menu.flip .ex-side { transform: scaleX(-1); }
        [dir="rtl"] .ex-menu.flip .ex-side { transform: none; }
        .ex-branch.open .ex-side { color: var(--accent); }
        /* la branche de l'annee ouverte */
        .ex-branch.has-on .ex-name { color: var(--accent); font-weight: 600; }
        .ex-branch.has-on .ex-count { border-color: var(--accent); color: var(--accent); }

        /* son panneau : a cote du menu, aligne sur sa ligne */
        .ex-sub { display: none; position: absolute; top: -7px; inset-inline-start: calc(100% + 10px); z-index: 21; flex-direction: column; gap: 2px;
            width: 290px; max-height: min(62vh, 460px); overflow-y: auto; padding: 6px; background: var(--card); border: 1px solid var(--border);
            border-radius: 12px; box-shadow: var(--shadow); }
        .ex-menu.flip .ex-sub { inset-inline-start: auto; inset-inline-end: calc(100% + 10px); }
        .ex-branch.open .ex-sub { display: flex; }
        .ex-sub-head { display: flex; align-items: center; gap: 8px; margin: 0 -6px 4px; padding: 4px 16px 10px; border-bottom: 1px solid var(--border); }
        .ex-sub-head b { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ex-sub-head span:last-child { color: var(--muted); font-size: 12.5px; white-space: nowrap; }

        /* une annee close : son nom, et du premier au dernier jour de ses bons */
        .ex-year .ex-yname { min-width: 0; font-family: var(--font-code); font-size: 16px; font-weight: 700; letter-spacing: .02em; white-space: nowrap; }
        .ex-year .ex-span { margin-inline-start: auto; color: var(--muted); font-size: 12.5px; direction: ltr; unicode-bidi: isolate; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .ex-year .ex-check { margin-inline-start: 0; }
        .ex-year.on { background: var(--accent-soft); }
        .ex-year.on .ex-yname { color: var(--accent); }

        /* telephone : pas de place a cote, le panneau s'ouvre sous sa branche */
        @media (max-width: 700px) {
            .ex-label { max-width: 80px; }
            /* sous la barre, sur toute la largeur (comme les menus des rapports) : pres du bord, il sortait de l'ecran */
            .exercise { position: static; }
            .exercise .ex-menu { width: auto; inset-inline: 8px; max-height: 75vh; overflow-y: auto; }
            .ex-sub { position: static; width: auto; max-height: none; overflow: visible; padding: 2px 0 6px; padding-inline-start: 18px; border: 0; border-radius: 0; box-shadow: none; }
            .ex-sub-head { display: none; }
            .ex-side, [dir="rtl"] .ex-side { transform: rotate(90deg); transition: transform .15s; }
            .ex-branch.open .ex-side { transform: rotate(-90deg); }
        }
    </style>
    <script>
    (() => {
        // les panneaux des branches : survol (un court delai pour l'atteindre en biais), clic, Entree, ou la fleche vers lui ;
        // dans un panneau, haut / bas passent d'une annee a l'autre, la fleche du retour ou Echap revient a la branche
        const menu = document.querySelector('.exercise .ex-menu');
        const branches = menu ? [...menu.querySelectorAll('.ex-branch')] : [];
        if (!branches.length) return;
        const drop = menu.closest('details');
        const rtl = getComputedStyle(menu).direction === 'rtl';
        const narrow = matchMedia('(max-width: 700px)');
        const hover = matchMedia('(hover: hover)');
        const side = () => hover.matches && !narrow.matches;
        let timer = 0;
        const button = item => item.querySelector('.ex-open');
        const years = item => [...item.querySelectorAll('.ex-year')];
        const close = item => {
            item.classList.remove('open');
            button(item).setAttribute('aria-expanded', 'false');
        };
        const open = item => {
            branches.forEach(other => { if (other !== item) close(other); });
            item.classList.add('open');
            button(item).setAttribute('aria-expanded', 'true');
        };
        // le cote des panneaux, a l'ouverture du menu : la fin de ligne, sauf s'il n'y a pas la place (le menu est pres
        // du bord de l'ecran de ce cote) ; alors l'autre
        const place = () => {
            menu.classList.remove('flip');
            if (narrow.matches) return;
            const box = menu.getBoundingClientRect();
            const room = rtl ? box.left : innerWidth - box.right;
            const width = menu.querySelector('.ex-sub').offsetWidth || 290;
            if (room < width + 18) menu.classList.add('flip');
        };
        const enter = item => {
            open(item);
            const list = years(item);
            (list.find(b => b.classList.contains('on')) || list[0])?.focus();
        };
        // la fleche qui va vers le panneau : vers la fin de ligne, ou l'autre quand il s'est retourne
        const toward = () => (rtl !== menu.classList.contains('flip') ? 'ArrowLeft' : 'ArrowRight');
        const step = (list, from, delta) => list[(list.indexOf(from) + delta + list.length) % list.length]?.focus();

        branches.forEach(item => {
            button(item).addEventListener('click', () => (item.classList.contains('open') && !side() ? close(item) : open(item)));
            item.addEventListener('mouseenter', () => {
                if (!side()) return;
                clearTimeout(timer);
                const other = branches.some(b => b !== item && b.classList.contains('open'));
                timer = setTimeout(() => open(item), other ? 180 : 60);
            });
            item.addEventListener('mouseleave', () => {
                if (!side()) return;
                clearTimeout(timer);
                timer = setTimeout(() => { if (!item.querySelector('.ex-sub').contains(document.activeElement)) close(item); }, 320);
            });
        });

        menu.addEventListener('keydown', e => {
            const item = e.target.closest('.ex-branch');
            const vertical = e.key === 'ArrowDown' || e.key === 'ArrowUp';
            const delta = e.key === 'ArrowDown' ? 1 : -1;
            const done = () => { e.preventDefault(); e.stopPropagation(); };
            if (narrow.matches) {
                // sous la branche : tout ce qui se voit, a la suite
                if (vertical) { done(); step([...menu.querySelectorAll('button')].filter(b => b.offsetParent !== null), e.target.closest('button'), delta); }
                return;
            }
            if (item && e.target.closest('.ex-sub')) {
                if (vertical) { done(); step(years(item), e.target.closest('button'), delta); }
                else if (e.key === 'Escape' || e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
                    if (e.key === toward()) return;
                    done();
                    close(item);
                    button(item).focus();
                }
                return;
            }
            if (vertical) {
                // la liste du menu : l'annee en cours et les branches, pas les annees des panneaux
                done();
                branches.forEach(close);
                step([menu.querySelector('.ex-now'), ...branches.map(button)], e.target.closest('button'), delta);
            } else if (item && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) {
                done();
                open(item);
                if (e.key === toward()) enter(item); else close(item);
            } else if (item && (e.key === 'Enter' || e.key === ' ')) {
                done();
                enter(item);
            }
        });
        // a l'ouverture, le clavier sur la branche de l'annee ouverte ; a la fermeture, les panneaux aussi
        drop.addEventListener('toggle', () => {
            if (!drop.open) { clearTimeout(timer); branches.forEach(close); return; }
            place();
            menu.querySelector('.ex-branch.has-on > .ex-open')?.focus();
        });
        narrow.addEventListener('change', () => { branches.forEach(close); if (drop.open) place(); });
    })();
    </script>
    @endonce
@endif
