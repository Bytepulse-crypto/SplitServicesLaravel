@extends('layouts.admin')

@section('title', 'Admin login')

@section('content')
<section class="admin-login">
    <form class="admin-card admin-login-card" method="post" action="{{ route('login.attempt') }}">
        @csrf
        <p class="eyebrow">Split Services</p>
        <h1>Admin login</h1>
        <p class="admin-lead">Sign in to see the service requests customers send from the website.</p>

        <label>
            <span>Email</span>
            <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="admin@admin.com">
        </label>
        @error('email')
            <p class="field-error">{{ $message }}</p>
        @enderror

        <label>
            <span>Password</span>
            <input type="password" name="password" required autocomplete="current-password" placeholder="Your password">
        </label>
        @error('password')
            <p class="field-error">{{ $message }}</p>
        @enderror

        <label class="admin-check">
            <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
            <span>Keep me signed in</span>
        </label>

        <button type="submit" class="btn btn-primary btn-lg">Sign in</button>
    </form>
</section>
@endsection
