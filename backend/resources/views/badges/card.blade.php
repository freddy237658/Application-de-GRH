<div class="card">
    <div class="head">
        <div class="slot"></div>
        @if ($logo)
            <img class="logo" src="{{ $logo }}" alt="">
        @else
            <div class="org">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::limit($organization->name, 40)) }}</div>
        @endif
        <div class="sub">CARTE PROFESSIONNELLE</div>
    </div>
    <div class="photo">
        @if ($card['photo'])
            <img src="{{ $card['photo'] }}" alt="">
        @else
            <div class="initials">{{ $card['initials'] }}</div>
        @endif
    </div>
    <div class="name">{{ \Illuminate\Support\Str::limit($card['employee']->fullName(), 34) }}</div>
    @if ($card['employee']->job_title)
        <div class="job">{{ \Illuminate\Support\Str::limit($card['employee']->job_title, 40) }}</div>
    @endif
    <div class="num">{{ $card['employee']->employee_number }}</div>
    <div class="qr"><img src="{{ $card['qr'] }}" alt=""></div>
    <div class="hint">Présentez ce badge devant le kiosque</div>
    @if ($card['badge']->expires_at)
        <div class="exp">Valable jusqu'au {{ $card['badge']->expires_at->timezone($organization->timezone)->format('d/m/Y') }}</div>
    @endif
    <div class="foot">INNOVPOINTAGE · {{ $card['badge']->badge_number }}</div>
</div>
