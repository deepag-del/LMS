@php use App\Models\Attendance; use App\Support\Format; $d0 = $month->copy(); $lead = $d0->dayOfWeekIso - 1; @endphp
<x-layout title="My attendance">
  @if (! $emp)
    <div class="card empty"><p>Your sign-in is not linked to an employee record yet. Ask HR to link it.</p></div>
  @else
    <form class="toolbar" method="get">
      <label class="field inline"><span>Month</span><input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ today()->format('Y-m') }}" onchange="this.form.submit()"></label>
    </form>
    <div class="card">
      <div class="cal">
        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $w)<b>{{ $w }}</b>@endforeach
        @for ($i = 0; $i < $lead; $i++)<span></span>@endfor
        @for ($d = $month->copy(); $d->lte($month->copy()->endOfMonth()); $d->addDay())
          @php $m = $marks[$d->toDateString()] ?? null; @endphp
          <span class="day {{ $m ? Format::tone($m->status) : ($d->isSunday() ? 'off' : '') }} {{ $d->isToday() ? 'today' : '' }}" title="{{ $m ? Attendance::STATUSES[$m->status] : '' }}">
            <i>{{ $d->day }}</i>@if ($m)<small>{{ ['present' => 'P', 'wfh' => 'WFH', 'half_day' => '½', 'leave' => 'L', 'absent' => 'A'][$m->status] }}</small>@endif
            @if ($m?->check_in)<small class="t">{{ substr($m->check_in, 0, 5) }}</small>@endif
          </span>
        @endfor
      </div>
    </div>
    <div class="chips">
      @foreach (Attendance::STATUSES as $k => $lbl)<span class="badge {{ Format::tone($k) }}">{{ $lbl }}: {{ $marks->where('status', $k)->count() }}</span>@endforeach
    </div>
    <p><a class="btn" href="{{ route('m.create', 'leave') }}">Apply for leave</a></p>
  @endif
</x-layout>
