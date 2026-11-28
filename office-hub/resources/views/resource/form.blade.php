@php use App\Http\Controllers\ResourceController as R; $editing = $row->exists; @endphp
<x-layout :title="($editing ? 'Edit ' : 'New ').strtolower($d['singular'])" :back="$editing ? route('m.show', [$d['slug'], $row->id]) : route('m.index', $d['slug'])" :formErrorsShown="true">
  <form class="card form" method="post" action="{{ $editing ? route('m.update', [$d['slug'], $row->id]) : route('m.store', $d['slug']) }}" novalidate>
    @csrf @if ($editing) @method('put') @endif
    @if ($errors->any())<div class="flash bad">Please fix the highlighted fields.</div>@endif
    <div class="grid">
    @foreach ($fields as $name => $f)
      @php
        $type = $f['type'] ?? 'text';
        $raw = $row->{$name};
        $val = old($name, $raw instanceof \DateTimeInterface ? $raw->format('Y-m-d') : (is_bool($raw) ? (int) $raw : $raw));
        $rules = $editing ? ($f['rules'] ?? '') : ($f['create_rules'] ?? $f['rules'] ?? '');
        $req = str_contains(is_array($rules) ? implode('|', array_filter($rules, 'is_string')) : $rules, 'required');
      @endphp
      <label class="field {{ $type === 'textarea' ? 'wide' : '' }} {{ $errors->has($name) ? 'err' : '' }}">
        <span>{{ $f['label'] }}@if ($req) <i class="req" title="Required">*</i>@endif</span>
        @if ($type === 'select')
          <select name="{{ $name }}">
            <option value="">—</option>
            @foreach (R::options($f) as $v => $lbl)<option value="{{ $v }}" @selected((string) $val === (string) $v)>{{ $lbl }}</option>@endforeach
          </select>
        @elseif ($type === 'textarea')
          <textarea name="{{ $name }}" rows="4">{{ $val }}</textarea>
        @elseif ($type === 'password')
          <input type="password" name="{{ $name }}" autocomplete="new-password">
        @else
          <input name="{{ $name }}" value="{{ $val }}"
            type="{{ ['money' => 'number', 'number' => 'number', 'date' => 'date', 'email' => 'email'][$type] ?? 'text' }}"
            @if ($type === 'money') step="0.01" min="0" inputmode="decimal" @endif>
        @endif
        @error($name)<small class="errmsg">{{ $message }}</small>@else @isset($f['hint'])<small class="hint">{{ $f['hint'] }}</small>@endisset @enderror
      </label>
    @endforeach
    </div>
    <div class="formbar">
      <button class="btn primary">{{ $editing ? 'Save changes' : 'Save' }}</button>
      <a class="btn ghost" href="{{ $editing ? route('m.show', [$d['slug'], $row->id]) : route('m.index', $d['slug']) }}">Cancel</a>
    </div>
  </form>
</x-layout>
