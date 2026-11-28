@props(["title" => null, "back" => null, "formErrorsShown" => null])
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#0f766e">
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<link rel="icon" href="{{ asset('icons/icon-192.png') }}">
<link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
<script>try{var t=localStorage.getItem('theme');if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
</head>
<body>
@php $nav = \App\Support\Nav::for(auth()->user()); $me = auth()->user(); @endphp
<div class="shell">
  <aside class="side" id="side">
    <a class="brand" href="{{ route('home') }}"><span class="logo">OH</span><span>{{ config('app.name') }}</span></a>
    <nav>
      @foreach ($nav as $group => $items)
        @if ($group !== 'Home')<div class="navgroup">{{ $group }}</div>@endif
        @foreach ($items as $it)
          <a href="{{ $it['route'] }}" class="navlink {{ $it['active'] ? 'on' : '' }}">@include('partials.icon', ['name' => $it['icon']]) {{ $it['label'] }}</a>
        @endforeach
      @endforeach
    </nav>
    <div class="sidefoot">
      <a href="{{ route('account') }}" class="who"><span class="avatar">{{ mb_substr($me->name, 0, 1) }}</span><span><b>{{ $me->name }}</b><small>{{ \App\Models\User::ROLES[$me->role] ?? $me->role }}</small></span></a>
      <form method="post" action="{{ route('logout') }}">@csrf<button class="btn ghost sm" title="Sign out">@include('partials.icon', ['name' => 'logout']) Sign out</button></form>
    </div>
  </aside>
  <div class="scrim" id="scrim"></div>

  <main class="main">
    <header class="top">
      <button class="iconbtn menu-btn" id="menuBtn" aria-label="Menu">@include('partials.icon', ['name' => 'menu'])</button>
      @if ($back)<a class="iconbtn" href="{{ $back }}" aria-label="Back">@include('partials.icon', ['name' => 'back'])</a>@endif
      <h1>{{ $title ?? 'Dashboard' }}</h1>
      <div class="top-actions">
        {{ $actions ?? '' }}
        <button class="iconbtn" id="themeBtn" aria-label="Switch light / dark">@include('partials.icon', ['name' => 'sun'])</button>
      </div>
    </header>

    @if (session('ok'))<div class="flash ok" role="status">{{ session('ok') }}</div>@endif
    @if (session('error'))<div class="flash bad" role="alert">{{ session('error') }}</div>@endif
    @if ($errors->any() && ! $formErrorsShown)<div class="flash bad" role="alert">{{ $errors->first() }}</div>@endif

    <div class="content">{{ $slot }}</div>
  </main>
</div>

{{-- Bottom tab bar on phones --}}
<nav class="tabs" aria-label="Quick menu">
  <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'on' : '' }}">@include('partials.icon', ['name' => 'home'])<span>Home</span></a>
  <a href="{{ route('m.index', 'tasks') }}" class="{{ request()->is('m/tasks*') ? 'on' : '' }}">@include('partials.icon', ['name' => 'check'])<span>Tasks</span></a>
  <a href="{{ route('attendance') }}" class="{{ request()->routeIs('attendance*') ? 'on' : '' }}">@include('partials.icon', ['name' => 'clock'])<span>Attendance</span></a>
  <a href="{{ route('m.index', 'expenses') }}" class="{{ request()->is('m/expenses*') ? 'on' : '' }}">@include('partials.icon', ['name' => 'receipt'])<span>Claims</span></a>
  <button type="button" id="moreBtn">@include('partials.icon', ['name' => 'more'])<span>More</span></button>
</nav>
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
</body>
</html>
