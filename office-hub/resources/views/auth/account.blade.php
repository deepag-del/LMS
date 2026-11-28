<x-layout title="My account" :formErrorsShown="true">
  <div class="cols">
    <section class="card col">
      <h3>Profile</h3>
      <dl class="detail">
        <div><dt>Name</dt><dd>{{ $u->name }}</dd></div>
        <div><dt>Email</dt><dd>{{ $u->email }}</dd></div>
        <div><dt>Role</dt><dd>{{ \App\Models\User::ROLES[$u->role] ?? $u->role }}</dd></div>
        <div><dt>Employee record</dt><dd>{{ $u->employee ? $u->employee->code.' · '.$u->employee->name : 'Not linked. Ask HR.' }}</dd></div>
      </dl>
    </section>
    <form class="card col form" method="post" action="{{ route('account.password') }}">
      @csrf
      <h3>Change password</h3>
      @if ($errors->any())<div class="flash bad">{{ $errors->first() }}</div>@endif
      <label class="field"><span>Current password</span><input type="password" name="current_password" autocomplete="current-password" required></label>
      <label class="field"><span>New password</span><input type="password" name="password" autocomplete="new-password" minlength="8" required><small class="hint">At least 8 characters.</small></label>
      <label class="field"><span>Repeat new password</span><input type="password" name="password_confirmation" autocomplete="new-password" required></label>
      <div class="formbar"><button class="btn primary">Change password</button></div>
    </form>
  </div>
  <section class="card install-card" id="installCard" hidden>
    <h3>Install on your phone</h3>
    <p>Add {{ config('app.name') }} to your home screen to open it like an app.</p>
    <button class="btn primary" id="installBtn">Install app</button>
  </section>
</x-layout>
