@props(['players' => []])

<h2 class="players-title">Players in this room</h2>
<ul class="players">
    @forelse ($players as $player)
        <li class="player">
            <span class="player__avatar avatar-{{ $player['avatar'] ?? 'blue' }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($player['name'], 0, 1)) }}</span>
            <span class="player__name">{{ $player['name'] }}</span>
            @if (! empty($player['host']))
                <span class="badge">Host</span>
            @endif
        </li>
    @empty
        <li class="players__empty">No players have joined yet.</li>
    @endforelse
</ul>
