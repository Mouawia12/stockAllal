{{-- Une annee close dans le menu "السنة المالية" (partials/exercise-switch) : son nom, du premier au dernier jour de ses bons. --}}
<button type="submit" name="exercise_id" value="{{ $ex->id }}" @class(['ex-year', 'on' => $on])>
    <span class="ex-yname">{{ $ex->name ?? '#'.$ex->id }}</span>
    @if ($ex->first_day && $ex->last_day)<span class="ex-span">{{ $ex->first_day->format('d/m/Y') }} → {{ $ex->last_day->format('d/m/Y') }}</span>@endif
    @if ($on){!! $check !!}@endif
</button>
