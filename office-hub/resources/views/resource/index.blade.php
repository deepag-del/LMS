@php use App\Support\Format; use App\Http\Controllers\ResourceController as R;
  $title = $viewAll ? $d['title'] : (['leave' => 'My leave', 'expenses' => 'My claims', 'tasks' => 'My tasks'][$d['slug']] ?? $d['title']); @endphp
<x-layout :title="$title">
  <x-slot:actions>
    @if ($canCreate)<a class="btn primary" href="{{ route('m.create', $d['slug']) }}">@include('partials.icon', ['name' => 'plus'])<span class="hide-sm">New {{ strtolower($d['singular']) }}</span></a>@endif
  </x-slot:actions>

  <form class="toolbar" method="get">
    <label class="search">@include('partials.icon', ['name' => 'search'])<input type="search" name="q" value="{{ request('q') }}" placeholder="Search {{ strtolower($d['title']) }}" aria-label="Search"></label>
    @foreach ($d['filters'] ?? [] as $key => $f)
      <select name="{{ $key }}" aria-label="{{ $f['label'] }}" onchange="this.form.submit()">
        <option value="">{{ $f['label'] }}: all</option>
        @foreach (R::options($f) as $v => $lbl)<option value="{{ $v }}" @selected((string) ($filters[$key] ?? '') === (string) $v)>{{ $lbl }}</option>@endforeach
      </select>
    @endforeach
    <button class="btn">Go</button>
    <a class="btn ghost" href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}" title="Download as CSV (opens in Excel)">@include('partials.icon', ['name' => 'download'])<span class="hide-sm">Excel</span></a>
  </form>

  @if ($rows->isEmpty())
    <div class="card empty"><p>Nothing here yet.</p>@if ($canCreate)<a class="btn primary" href="{{ route('m.create', $d['slug']) }}">Add the first {{ strtolower($d['singular']) }}</a>@endif</div>
  @else
    <div class="card flush">
      <table class="list">
        <thead><tr>@foreach ($d['columns'] as $c)<th class="{{ ($c[2] ?? '') === 'money' ? 'r' : '' }}">{{ $c[1] }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach ($rows as $row)
          <tr>@foreach ($d['columns'] as $i => $c)<td data-label="{{ $c[1] }}" class="{{ ($c[2] ?? '') === 'money' ? 'r' : '' }} {{ $i === 0 ? 'first' : '' }}">{!! Format::cell($row, $c, $d) !!}</td>@endforeach</tr>
        @endforeach
        </tbody>
      </table>
    </div>
    <div class="pager">
      <span class="muted">{{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }}</span>
      @if ($rows->previousPageUrl())<a class="btn sm" href="{{ $rows->previousPageUrl() }}">‹ Prev</a>@endif
      @if ($rows->nextPageUrl())<a class="btn sm" href="{{ $rows->nextPageUrl() }}">Next ›</a>@endif
    </div>
  @endif
</x-layout>
