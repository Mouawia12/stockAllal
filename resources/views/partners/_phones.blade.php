{{--
    Les numeros d'un client ou d'un fournisseur dans sa ligne (App\Support\PhoneNumbers) : deux au plus, l'un sous l'autre,
    chacun avec ce qui est ecrit a cote de lui ; les autres dans un petit menu "+2" (details.drop, layouts/app), avec le
    texte de Gescomm quand il y a plus que des numeros. Sur un telephone, un numero s'appelle (partners/_phones-style).
--}}
@use('App\Support\Highlight')
@php
    $P = __('partners');
    $more = count($numbers) - 2;
    $labelled = collect($numbers)->contains(fn (array $n) => $n['label'] !== null);
@endphp
@if ($numbers !== [])
<div class="tels">
    {{-- l'infobulle : le texte de Gescomm, quand un nom est ecrit avec les numeros (a qui est lequel se lit la) --}}
    <div class="tels-top" @if ($labelled) title="{{ $raw }}" @endif>
        @foreach (array_slice($numbers, 0, 2) as $n)
            <span class="tel-line">@if ($n['number'] !== null)<a class="tel" href="tel:{{ $n['tel'] }}" tabindex="-1" draggable="false">{{ Highlight::phone($n['number'], $terms) }}</a>@endif @if ($n['label'] !== null)<bdi class="tel-label">{{ Highlight::html($n['label'], $terms) }}</bdi>@endif</span>
        @endforeach
    </div>
    @if ($more > 0)
        <details class="drop tels-more">
            <summary title="{{ $P['all_phones'] }}" aria-label="{{ $P['all_phones'] }}"><span class="num">+{{ $more }}</span></summary>
            <div class="drop-menu">
                @foreach ($numbers as $n)
                    <span class="tel-line">@if ($n['number'] !== null)<a class="tel" href="tel:{{ $n['tel'] }}" draggable="false">{{ Highlight::phone($n['number'], $terms) }}</a>@endif @if ($n['label'] !== null)<bdi class="tel-label">{{ Highlight::html($n['label'], $terms) }}</bdi>@endif</span>
                @endforeach
                @if ($labelled)
                    <p class="tels-raw"><span>{{ $P['phone_raw'] }}</span><bdi>{{ $raw }}</bdi></p>
                @endif
            </div>
        </details>
    @endif
</div>
@endif
