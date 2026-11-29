{{--
    Shown when the node edit form's changeset is refused.

    @var \App\Node\Node $node
    @var list<\App\Changeset\ChangesetError> $problems
--}}
@extends('layout')

@section('title', 'Changes not saved')

@section('content')
  <nav aria-label="breadcrumb">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="/">Gallery</a></li>
      <li class="breadcrumb-item"><a href="/node/{{ $node->nid }}">{{ $node->label() }}</a></li>
      <li class="breadcrumb-item active" aria-current="page">Edit</li>
    </ol>
  </nav>

  <div class="alert alert-danger">
    <h1 class="h5 alert-heading">Changes not saved</h1>
    Nothing was saved, including the titles, the annotation setting and the log message.
    @if (!empty($canRestore))
      Return to the form to restore your uncommitted edits and fix the problems below.
    @endif
  </div>

  <table class="table table-sm table-bordered align-middle">
    <thead>
      <tr><th scope="col">Kind</th><th scope="col">Part</th><th scope="col">Annotation</th><th scope="col">Problem</th></tr>
    </thead>
    <tbody>
      @foreach ($problems as $error)
        <tr>
          <td>{{ $error->kind->value }}</td>
          <td>{{ $error->scope }}</td>
          <td><code>{{ $error->id }}</code></td>
          <td>
            {{ $error->message }}
            @if ($error->path !== '')<div class="form-text"><code>{{ $error->path }}</code></div>@endif
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>

  <a class="btn btn-outline-secondary" href="/node/{{ $node->nid }}/edit">Back to the form</a>
@endsection
