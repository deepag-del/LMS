@php
  use App\Support\Format;
  $me = $data['me']; $att = $me['attendance'];
  $hour = now()->hour; $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
@endphp
<x-layout title="Dashboard">
  <section class="hello">
    <div>
      <h2>{{ $greet }}, {{ strtok($me['name'], ' ') }}</h2>
      <p class="muted">{{ now()->format('l, d F Y') }}</p>
    </div>
    @if ($me['employee_id'])
      <div class="punch">
        @if (! $att || ! $att['check_in'])
          <span class="muted">{{ $att ? \App\Models\Attendance::STATUSES[$att['status']] ?? '' : 'Not checked in' }}</span>
          <form method="post" action="{{ route('attendance.check', 'in') }}">@csrf<button class="btn primary lg">Check in</button></form>
        @elseif (! $att['check_out'])
          <span>In since <b>{{ substr($att['check_in'], 0, 5) }}</b></span>
          <form method="post" action="{{ route('attendance.check', 'out') }}">@csrf<button class="btn lg">Check out</button></form>
        @else
          <span>{{ substr($att['check_in'], 0, 5) }} – {{ substr($att['check_out'], 0, 5) }}</span><span class="badge ok">Day done</span>
        @endif
      </div>
    @endif
  </section>

  {{-- My day --}}
  <div class="tiles">
    <a class="tile" href="{{ route('m.index', ['tasks', 'state' => 'mine']) }}"><small>My open tasks</small><b>{{ $me['open_tasks'] }}</b>
      @if ($me['overdue_tasks'])<em class="bad">{{ $me['overdue_tasks'] }} overdue</em>@else<em>none overdue</em>@endif</a>
    <a class="tile" href="{{ route('m.index', ['leave', 'status' => 'pending']) }}"><small>My leave awaiting approval</small><b>{{ $me['pending_leave'] }}</b><em>{{ $me['pending_leave'] ? 'awaiting HR / manager' : 'nothing pending' }}</em></a>
    <a class="tile" href="{{ route('m.index', 'expenses') }}"><small>My claims not yet paid</small><b>{{ Format::inrShort($me['unpaid_claims_amount']) }}</b><em>{{ $me['pending_claims'] }} awaiting approval</em></a>
    @isset($data['tasks']['all_open'])
      <a class="tile" href="{{ route('m.index', ['tasks', 'state' => 'overdue']) }}"><small>All open tasks</small><b>{{ $data['tasks']['all_open'] }}</b>
        <em class="{{ $data['tasks']['all_overdue'] ? 'bad' : '' }}">{{ $data['tasks']['all_overdue'] }} overdue</em></a>
    @endisset
  </div>

  <div class="cols">
    <div class="col">
      {{-- Approvals --}}
      @if ($data['approvals'])
        <section class="card">
          <h3>Waiting for your approval <span class="count">{{ count($data['approvals']) }}</span></h3>
          <ul class="queue">
            @foreach ($data['approvals'] as $a)
              <li>
                <a href="{{ route('m.show', [$a['kind'], $a['id']]) }}" class="q-main">
                  <span><b>{{ $a['who'] }}</b> <span class="badge plain">{{ $a['kind'] === 'leave' ? 'Leave' : 'Claim' }}</span></span>
                  <span>{{ $a['what'] }} · {{ $a['when'] }}</span>
                  @if ($a['note'])<small class="muted">{{ \Illuminate\Support\Str::limit($a['note'], 80) }}</small>@endif
                </a>
                <div class="q-act">
                  <form method="post" action="{{ route('m.act', [$a['kind'], $a['id'], 'approve']) }}">@csrf<button class="btn primary sm">Approve</button></form>
                  <form method="post" action="{{ route('m.act', [$a['kind'], $a['id'], 'reject']) }}">@csrf<button class="btn sm">Reject</button></form>
                </div>
              </li>
            @endforeach
          </ul>
        </section>
      @endif

      {{-- Tasks --}}
      <section class="card">
        <h3>Today's work <a class="more" href="{{ route('m.index', 'tasks') }}">All tasks ›</a></h3>
        @forelse ($data['tasks']['list'] as $t)
          <div class="task">
            <form method="post" action="{{ route('m.act', ['tasks', $t['id'], 'done']) }}">@csrf<button class="tick" title="Mark done" aria-label="Mark “{{ $t['title'] }}” done"></button></form>
            <a href="{{ route('m.show', ['tasks', $t['id']]) }}">
              <b>{{ $t['title'] }}</b>
              <small class="muted">{{ \App\Models\Task::AREAS[$t['area']] ?? '' }}@if (! $t['mine'] && $t['assignee']) · {{ $t['assignee'] }}@endif</small>
            </a>
            <span class="badge {{ Format::tone($t['state']) }}">{{ $t['due'] ? ($t['state'] === 'overdue' ? 'Overdue · ' : '').\Illuminate\Support\Carbon::parse($t['due'])->format('d M') : 'No date' }}</span>
          </div>
        @empty
          <p class="muted">No open tasks. <a href="{{ route('m.create', 'tasks') }}">Add one</a></p>
        @endforelse
      </section>

      @isset($data['finance'])
        @php $f = $data['finance']; @endphp
        <section class="card">
          <h3>Payments due this week <a class="more" href="{{ route('m.index', ['bills', 'kind' => 'payable', 'state' => 'open']) }}">All bills ›</a></h3>
          @forelse ($f['upcoming'] as $b)
            <a class="pay" href="{{ route('m.show', ['bills', $b['id']]) }}">
              <span><b>{{ $b['party'] }}</b><small class="muted">{{ $b['ref_no'] }}</small></span>
              <span class="num">{{ Format::inr($b['amount']) }}</span>
              <span class="badge {{ $b['overdue'] ? 'bad' : 'warn' }}">{{ $b['overdue'] ? 'Overdue' : 'Due' }} {{ \Illuminate\Support\Carbon::parse($b['due'])->format('d M') }}</span>
            </a>
          @empty
            <p class="muted">Nothing due in the next 7 days.</p>
          @endforelse
        </section>
      @endisset
    </div>

    <div class="col">
      @isset($data['hr'])
        @php $h = $data['hr']; @endphp
        <section class="card">
          <h3>People today <a class="more" href="{{ route('attendance') }}">Register ›</a></h3>
          <div class="minis">
            <div><b>{{ $h['present'] }}</b><small>present of {{ $h['headcount'] }}</small></div>
            <div><b>{{ $h['on_leave'] }}</b><small>on leave</small></div>
            <div><b class="{{ $h['absent'] ? 'bad-text' : '' }}">{{ $h['absent'] }}</b><small>absent</small></div>
            <div><b class="{{ $h['not_marked'] ? 'warn-text' : '' }}">{{ $h['not_marked'] }}</b><small>not marked</small></div>
          </div>
          <div class="cbars" role="img" aria-label="Attendance rate over the last working days">
            @foreach ($h['trend'] as $p)
              <div class="cbar" title="{{ $p['label'] }}: {{ $p['rate'] }}% present"><span class="v">{{ $p['rate'] }}%</span><i style="height: {{ max($p['rate'], 2) }}%"></i><span class="l">{{ $p['label'] }}</span></div>
            @endforeach
          </div>
          @if ($h['pending_leave'])<p><a href="{{ route('m.index', ['leave', 'status' => 'pending']) }}">{{ $h['pending_leave'] }} leave {{ \Illuminate\Support\Str::plural('request', $h['pending_leave']) }} pending ›</a></p>@endif
        </section>
      @endisset

      @isset($data['finance'])
        <section class="card">
          <h3>Money</h3>
          <div class="minis two">
            <div><b>{{ Format::inrShort($f['payable_due_7']) }}</b><small>to pay in 7 days</small></div>
            <div><b class="{{ $f['payable_overdue'] ? 'bad-text' : '' }}">{{ Format::inrShort($f['payable_overdue']) }}</b><small>payables overdue</small></div>
            <div><b>{{ Format::inrShort($f['receivable_open']) }}</b><small>to receive</small></div>
            <div><b class="{{ $f['receivable_overdue'] ? 'bad-text' : '' }}">{{ Format::inrShort($f['receivable_overdue']) }}</b><small>receivables overdue</small></div>
            <div><b>{{ Format::inrShort($f['expense_month']) }}</b><small>spent this month</small></div>
            <div><b>{{ Format::inrShort($f['claims_to_pay']) }}</b><small>approved claims to pay</small></div>
          </div>
          @php $maxM = max(array_column($f['months'], 'total') ?: [1]) ?: 1; @endphp
          <h4>Approved spend, last 6 months</h4>
          <div class="cbars" role="img" aria-label="Approved expenses by month">
            @foreach ($f['months'] as $m)
              <div class="cbar" title="{{ $m['label'] }}: {{ Format::inr($m['total']) }}"><span class="v">{{ Format::inrShort($m['total']) }}</span><i style="height: {{ max(100 * $m['total'] / $maxM, 2) }}%"></i><span class="l">{{ $m['label'] }}</span></div>
            @endforeach
          </div>
          @if ($f['by_category'])
            @php $maxC = $f['by_category'][0]['total'] ?: 1; @endphp
            <h4>This month by category</h4>
            <div class="hbars">
              @foreach ($f['by_category'] as $c)
                <a href="{{ route('m.index', ['expenses', 'category' => $c['category'], 'month' => now()->format('Y-m')]) }}" class="hbar"><span>{{ $c['label'] }}</span><i><s style="width: {{ 100 * $c['total'] / $maxC }}%"></s></i><b class="num">{{ Format::inrShort($c['total']) }}</b></a>
              @endforeach
            </div>
          @endif
        </section>
      @endisset

      @isset($data['office'])
        <section class="card">
          <h3>Office & assets <a class="more" href="{{ route('m.index', 'assets') }}">Assets ›</a></h3>
          <div class="minis">
            <div><b>{{ $data['office']['assets_total'] }}</b><small>assets in service</small></div>
            <a href="{{ route('m.index', ['assets', 'status' => 'repair']) }}"><b class="{{ $data['office']['in_repair'] ? 'warn-text' : '' }}">{{ $data['office']['in_repair'] }}</b><small>in repair</small></a>
            <a href="{{ route('m.index', ['assets', 'warranty' => '30']) }}"><b class="{{ $data['office']['warranty_30'] ? 'warn-text' : '' }}">{{ $data['office']['warranty_30'] }}</b><small>warranty ends ≤30 days</small></a>
          </div>
        </section>
      @endisset

      <section class="card">
        <h3>Notices <a class="more" href="{{ route('m.index', 'notices') }}">All ›</a></h3>
        @forelse ($data['notices'] as $n)
          <article class="notice"><b>{{ $n['title'] }}</b><p>{{ \Illuminate\Support\Str::limit($n['body'], 220) }}</p><small class="muted">{{ $n['by'] }} · {{ \Illuminate\Support\Carbon::parse($n['on'])->format('d M') }}</small></article>
        @empty
          <p class="muted">No current notices.</p>
        @endforelse
      </section>
    </div>
  </div>
</x-layout>
