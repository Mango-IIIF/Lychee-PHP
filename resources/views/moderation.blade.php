{{--
    The moderation queue.

    @var list<array{id: int, node: ?\App\Node\Node, author: string, motivation: ?string, text: string, json: string}> $pending
--}}
@extends('layout')

@section('title', 'Moderation')

@section('content')
  <h1 class="h3">Annotations waiting for moderation</h1>

  @if ($pending === [])
    <p class="text-body-secondary">Nothing is waiting.</p>
  @else
    <table class="table align-middle">
      <thead>
        <tr><th scope="col">Item</th><th scope="col">By</th><th scope="col">Kind</th><th scope="col">Text</th><th scope="col">Decision</th></tr>
      </thead>
      <tbody>
        @foreach ($pending as $annotation)
          <tr>
            <td>
              @if ($annotation['node'])
                <a href="/node/{{ $annotation['node']->nid }}">{{ $annotation['node']->label() }}</a>
              @endif
            </td>
            <td>{{ $annotation['author'] }}</td>
            <td>{{ $annotation['motivation'] }}</td>
            <td>
              {{ $annotation['text'] }}
              <details class="small mt-1">
                <summary>JSON</summary>
                <pre class="bg-body-tertiary border p-2 mt-1 mb-0 overflow-auto" style="max-height: 20rem">{{ $annotation['json'] }}</pre>
              </details>
            </td>
            <td class="text-nowrap">
              <form method="post" action="/admin/moderation/{{ $annotation['id'] }}" class="d-inline">
                @csrf
                <button type="submit" name="decision" value="publish" class="btn btn-sm btn-success">Publish</button>
                <button type="submit" name="decision" value="reject" class="btn btn-sm btn-outline-danger">Reject</button>
              </form>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
@endsection
