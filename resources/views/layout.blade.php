{{--
    The page frame. $account (the logged-in user, or null) and $canModerate come from the view
    composer in App\Providers\AppServiceProvider.
--}}
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>@yield('title') | Lychee-PHP</title>
    <link rel="icon" href="data:," />
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css" />
  </head>
  <body>
    <nav class="navbar navbar-expand bg-dark" data-bs-theme="dark">
      <div class="container-fluid">
        <a class="navbar-brand" href="/">Lychee-PHP</a>
        <ul class="navbar-nav me-auto">
          <li class="nav-item"><a class="nav-link" href="/">Gallery</a></li>
          @if ($canModerate)
            <li class="nav-item"><a class="nav-link" href="/admin/moderation">Moderation</a></li>
          @endif
        </ul>
        @if ($account)
          <form class="d-flex align-items-center gap-2" method="post" action="/logout">
            @csrf
            <span class="navbar-text small">{{ $account->label() }}</span>
            <button type="submit" class="btn btn-sm btn-outline-light">Log out</button>
          </form>
        @else
          <a class="btn btn-sm btn-outline-light" href="/login">Log in</a>
        @endif
      </div>
    </nav>

    <main class="container-fluid py-3">
      @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
      @endif
      @yield('content')
    </main>

    <script src="/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
  </body>
</html>
