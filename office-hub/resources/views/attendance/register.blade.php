@php use App\Models\Attendance; @endphp
<x-layout title="Attendance">
  <x-slot:actions><a class="btn" href="{{ route('attendance.report') }}">Monthly report</a></x-slot:actions>
  <form class="toolbar" method="get">
    <label class="field inline"><span>Date</span><input type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" onchange="this.form.submit()"></label>
    <select name="department_id" onchange="this.form.submit()" aria-label="Department">
      <option value="">All departments</option>
      @foreach ($departments as $id => $n)<option value="{{ $id }}" @selected($dept == $id)>{{ $n }}</option>@endforeach
    </select>
    <span class="muted">{{ $date->format('l') }}@if ($date->isSunday()) · Sunday (weekly off)@endif</span>
  </form>

  @php $counts = $marks->countBy('status'); @endphp
  <div class="chips">
    @foreach (Attendance::STATUSES as $k => $lbl)<span class="badge {{ \App\Support\Format::tone($k) }}">{{ $lbl }}: {{ $counts[$k] ?? 0 }}</span>@endforeach
    <span class="badge plain">Not marked: {{ $employees->count() - $marks->count() }}</span>
  </div>

  <form method="post" action="{{ route('attendance.save') }}" class="card flush">
    @csrf <input type="hidden" name="date" value="{{ $date->toDateString() }}">
    @if ($canEdit)
      <div class="regbar"><span class="muted">Tap a status for each person, then save.</span>
        <button type="button" class="btn sm" data-fill="present">Mark unmarked as present</button></div>
    @endif
    <table class="list register">
      <thead><tr><th>Employee</th><th>In / out</th><th>Status</th></tr></thead>
      <tbody>
      @foreach ($employees as $e)
        @php $m = $marks[$e->id] ?? null; @endphp
        <tr>
          <td class="first"><b>{{ $e->name }}</b><small class="muted">{{ $e->code }} · {{ $e->department?->name }}</small></td>
          <td data-label="In / out">{{ $m?->check_in ? substr($m->check_in, 0, 5) : '—' }} / {{ $m?->check_out ? substr($m->check_out, 0, 5) : '—' }}</td>
          <td data-label="Status">
            <div class="seg" role="radiogroup" aria-label="Status for {{ $e->name }}">
              @foreach (Attendance::STATUSES as $k => $lbl)
                <label title="{{ $lbl }}"><input type="radio" name="status[{{ $e->id }}]" value="{{ $k }}" @checked($m?->status === $k) @disabled(! $canEdit)><span>{{ ['present' => 'P', 'wfh' => 'WFH', 'half_day' => '½', 'leave' => 'L', 'absent' => 'A'][$k] }}</span></label>
              @endforeach
            </div>
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
    @if ($canEdit)<div class="formbar sticky"><button class="btn primary">Save attendance</button></div>@endif
  </form>
  <p class="muted small">P = present · WFH = work from home · ½ = half day · L = leave · A = absent. Approved leave is marked automatically.</p>
</x-layout>
