{{--
    The login form. The demo accounts are listed in README.md.
--}}
@extends('layout')

@section('title', 'Log in')

@section('content')
  <div class="row justify-content-center">
    <div class="col-sm-8 col-md-6 col-lg-4">
      <h1 class="h3">Log in</h1>
      <form method="post" action="/login" novalidate>
        @csrf
        <div class="mb-3">
          <label for="email" class="form-label">Email address</label>
          <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus
            @class(['form-control', 'is-invalid' => $errors->has('email')]) />
          @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
          <label for="password" class="form-label">Password</label>
          <input id="password" name="password" type="password" autocomplete="current-password" required
            @class(['form-control', 'is-invalid' => $errors->has('password')]) />
          @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <button type="submit" class="btn btn-primary">Log in</button>
      </form>
      <p class="form-text mt-3">The demo accounts and their passwords are in the project's README.</p>
    </div>
  </div>
@endsection
