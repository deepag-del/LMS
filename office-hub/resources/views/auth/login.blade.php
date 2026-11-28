<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Sign in · {{ config('app.name') }}</title>
<meta name="theme-color" content="#0f766e">
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<link rel="icon" href="{{ asset('icons/icon-192.png') }}">
<link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
<script>try{var t=localStorage.getItem('theme');if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
</head>
<body class="auth">
  <form class="card login" method="post" action="{{ url('/login') }}">
    @csrf
    <div class="brand big"><span class="logo">OH</span><span>{{ config('app.name') }}</span></div>
    <p class="muted">HR · Finance · Admin, in one place.</p>
    @if ($errors->any())<div class="flash bad" role="alert">{{ $errors->first() }}</div>@endif
    <label class="field"><span>Email</span><input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
    <label class="field"><span>Password</span>
      <span class="pw"><input type="password" name="password" id="pw" autocomplete="current-password" required>
      <button type="button" class="btn ghost sm" onclick="var p=document.getElementById('pw');p.type=p.type==='password'?'text':'password';this.textContent=p.type==='password'?'Show':'Hide'">Show</button></span></label>
    <label class="check"><input type="checkbox" name="remember" value="1" @checked(old('remember', true))> Keep me signed in on this device</label>
    <button class="btn primary lg block">Sign in</button>
    <p class="muted small">Forgot your password? Ask your admin to reset it.</p>
  </form>
  <script src="{{ asset('js/app.js') }}" defer></script>
</body>
</html>
