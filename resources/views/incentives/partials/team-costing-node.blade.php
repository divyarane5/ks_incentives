@php
    $p = $data['people'][$id];
    $kids = $data['children'][$id] ?? [];
    $times = $p['times'];
    $low = $times !== null && $times < \App\Services\TeamCostingService::RED_BELOW_TIMES;
    $timesBadge = $times === null ? '<span class="tc-times tc-none">no cost</span>'
        : '<span class="tc-times '.($low ? 'tc-red' : 'tc-ok').'">'.rtrim(rtrim(number_format($times, 2), '0'), '.').'x</span>';
@endphp
@if ($kids)
<details class="tc-node tc-depth-{{ min($depth, 3) }}" @if ($depth === 0 && $open) open @endif>
    <summary>
        <div class="tc-who">
            <span class="tc-name">{{ $p['name'] }}</span>
            <span class="badge bg-label-primary">{{ $p['role'] }}</span>
            @if ($p['status'] === 'Exited')<span class="badge bg-label-secondary">Left</span>@endif
            <span class="tc-sub">{{ $countBelow($id) + 1 }} people · {{ $p['team_bookings'] }} {{ \Illuminate\Support\Str::plural('booking', $p['team_bookings']) }}</span>
        </div>
        <div class="tc-nums">
            <div><span class="l">Cost</span>₹{{ $inr($p['team_cost']) }}</div>
            <div><span class="l">Collected</span>₹{{ $inr($p['team_collection']) }}</div>
            <div><span class="l">Times</span>{!! $timesBadge !!}</div>
        </div>
    </summary>
    <div class="tc-body">
        <div class="tc-own">Own cost ₹{{ $inr($p['cost']) }}@if ($p['collection'] > 0) · own collection ₹{{ $inr($p['collection']) }}@endif</div>
        @foreach ($kids as $kid)
            @include('incentives.partials.team-costing-node', ['id' => $kid, 'depth' => $depth + 1, 'open' => false])
        @endforeach
    </div>
</details>
@else
<div class="tc-leaf">
    <div class="tc-who">
        <span class="tc-name">{{ $p['name'] }}</span>
        <span class="badge bg-label-secondary">{{ $p['role'] }}</span>
        @if ($p['status'] === 'Exited')<span class="badge bg-label-secondary">Left</span>@endif
        @if ($p['bookings'])<span class="tc-sub">{{ $p['bookings'] }} {{ \Illuminate\Support\Str::plural('booking', $p['bookings']) }}</span>@endif
    </div>
    <div class="tc-nums">
        <div><span class="l">Cost</span>₹{{ $inr($p['team_cost']) }}</div>
        <div><span class="l">Collected</span>₹{{ $inr($p['team_collection']) }}</div>
        <div><span class="l">Times</span>{!! $timesBadge !!}</div>
    </div>
</div>
@endif
