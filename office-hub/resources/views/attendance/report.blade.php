<x-layout title="Attendance report" :back="route('attendance')">
  <form class="toolbar" method="get">
    <label class="field inline"><span>Month</span><input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ today()->format('Y-m') }}" onchange="this.form.submit()"></label>
    <span class="muted">{{ $workdays }} working days so far (Mon–Sat)</span>
    <button type="button" class="btn ghost" onclick="window.print()">Print</button>
  </form>
  <div class="card flush">
    <table class="list">
      <thead><tr><th>Employee</th><th class="r">Present</th><th class="r">WFH</th><th class="r">Half day</th><th class="r">Leave</th><th class="r">Absent</th><th class="r">Not marked</th><th class="r">Paid days</th></tr></thead>
      <tbody>
      @foreach ($employees as $e)
        @php $r = $rows[$e->id] ?? collect(); $p = $r['present'] ?? 0; $w = $r['wfh'] ?? 0; $h = $r['half_day'] ?? 0; $l = $r['leave'] ?? 0; $a = $r['absent'] ?? 0;
             $nm = max($workdays - ($p + $w + $h + $l + $a), 0); @endphp
        <tr>
          <td class="first"><b>{{ $e->name }}</b><small class="muted">{{ $e->code }} · {{ $e->department?->name }}</small></td>
          <td class="r" data-label="Present">{{ $p }}</td><td class="r" data-label="WFH">{{ $w }}</td><td class="r" data-label="Half day">{{ $h }}</td>
          <td class="r" data-label="Leave">{{ $l }}</td><td class="r {{ $a ? 'bad-text' : '' }}" data-label="Absent">{{ $a }}</td>
          <td class="r {{ $nm ? 'warn-text' : '' }}" data-label="Not marked">{{ $nm }}</td><td class="r" data-label="Paid days"><b>{{ $p + $w + $l + $h / 2 }}</b></td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
  <p class="muted small">Paid days = present + WFH + approved leave + ½ × half days. Unpaid leave is counted under Leave; adjust in payroll.</p>
</x-layout>
