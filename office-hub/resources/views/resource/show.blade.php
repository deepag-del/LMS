@php use App\Support\Format; use App\Http\Controllers\ResourceController as R; @endphp
<x-layout :title="$d['singular']" :back="route('m.index', $d['slug'])">
  <x-slot:actions>
    @if ($canEdit)<a class="btn" href="{{ route('m.edit', [$d['slug'], $row->id]) }}">Edit</a>@endif
  </x-slot:actions>

  <div class="card">
    <div class="detail-head">
      @foreach ($d['columns'] as $c)
        @if (in_array($c[2] ?? '', ['badge'], true)){!! Format::cell($row, $c, $d) !!}@endif
      @endforeach
    </div>
    <dl class="detail">
      @foreach ($fields as $name => $f)
        @continue(($f['type'] ?? '') === 'password')
        @php $v = $row->{$name}; $type = $f['type'] ?? 'text'; @endphp
        <div><dt>{{ $f['label'] }}</dt><dd>
          @if ($v === null || $v === '')<span class="muted">—</span>
          @elseif ($type === 'money'){{ Format::inr($v, true) }}
          @elseif ($type === 'date'){{ Format::date($v) }}
          @elseif ($type === 'select'){{ R::options($f)[is_bool($v) ? (int) $v : $v] ?? $v }}
          @elseif ($type === 'textarea')<span class="pre">{{ $v }}</span>
          @else{{ $v }}@endif
        </dd></div>
      @endforeach
      @foreach (['days' => 'Working days', 'decider.name' => 'Decided by', 'submitter.name' => 'Submitted by', 'creator.name' => 'Created by', 'paid_on' => 'Paid on', 'done_at' => 'Completed'] as $k => $lbl)
        @php $v = data_get($row, $k); @endphp
        @if ($v && ! isset($fields[$k]))<div><dt>{{ $lbl }}</dt><dd>{{ $v instanceof \DateTimeInterface ? $v->format('d M Y'.($k === 'done_at' ? ', H:i' : '')) : $v }}</dd></div>@endif
      @endforeach
    </dl>
  </div>

  @if ($actions || $canEdit)
    <div class="actionbar">
      @foreach ($actions as $name => $a)
        <form method="post" action="{{ route('m.act', [$d['slug'], $row->id, $name]) }}">@csrf<button class="btn {{ $a['tone'] === 'ok' ? 'primary' : ($a['tone'] === 'bad' ? 'danger' : '') }}">{{ $a['label'] }}</button></form>
      @endforeach
      @if ($canEdit)
        <form method="post" action="{{ route('m.destroy', [$d['slug'], $row->id]) }}" data-confirm="Delete this {{ strtolower($d['singular']) }}? This cannot be undone.">@csrf @method('delete')<button class="btn ghost danger-text">Delete</button></form>
      @endif
    </div>
  @endif
</x-layout>
