{{--
    Where a successful save lands: what the editor sent, what the site did, and what it now publishes.

    @var int $id
    @var array<string, mixed>|null $submission a row from App\Submission\SubmissionLog
    @var list<array<string, mixed>> $recent
--}}
@extends('layout')

@php
  $isNodeForm = ($submission['submit_mode'] ?? '') === 'node';
  $returnUrl = '/node/' . ($submission['nid'] ?? 0) . ($isNodeForm ? '/edit' : '/annotate');
  $summary = $submission['summary'] ?? [];
  $badges = ['created' => 'text-bg-success', 'updated' => 'text-bg-primary', 'deleted' => 'text-bg-danger'];
  $pretty = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
@endphp

@section('title', $submission === null ? 'Submission not found' : 'Changes saved')

@section('content')
  <nav aria-label="breadcrumb">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="/">Gallery</a></li>
      @if ($submission !== null)
        <li class="breadcrumb-item"><a href="/node/{{ $submission['nid'] }}">{{ $submission['title'] }}</a></li>
      @endif
      <li class="breadcrumb-item active" aria-current="page">Submission {{ $id }}</li>
    </ol>
  </nav>

  @if ($submission === null)
    <div class="alert alert-warning">No submission found with ID {{ $id }}.</div>
  @else
    <div class="alert alert-success">
      <h1 class="h5 alert-heading">Changes saved</h1>
      Saved by {{ $submission['user_name'] }} with {{ $isNodeForm ? 'the node edit form' : 'the Annotate page' }}
      at {{ $submission['created'] }}. The editor was closed so its draft IDs can't be sent twice.
      <a href="{{ $returnUrl }}" class="alert-link">Continue editing</a> to load what was saved.
    </div>
    @if (($summary['pending'] ?? 0) > 0)
      <div class="alert alert-info">
        {{ $summary['pending'] }} {{ $summary['pending'] === 1 ? 'annotation waits' : 'annotations wait' }} for a moderator.
        {{ $summary['pending'] === 1 ? 'It appears' : 'They appear' }} on the item page and in its IIIF annotations once published.
      </div>
    @endif

    <h2 class="h5">Summary</h2>
    <table class="table table-sm w-auto">
      <tbody>
        <tr><th scope="row">Node</th><td>{{ $submission['nid'] }}: {{ $submission['title'] }}</td></tr>
        @if ($isNodeForm)
          <tr><th scope="row">Revision log message</th><td>{{ $submission['revision_log'] }}</td></tr>
        @endif
        <tr><th scope="row">Created</th><td>{{ $summary['created'] ?? 0 }}</td></tr>
        <tr><th scope="row">Updated</th><td>{{ $summary['updated'] ?? 0 }}</td></tr>
        <tr><th scope="row">Deleted</th><td>{{ $summary['deleted'] ?? 0 }}</td></tr>
        <tr><th scope="row">Table of contents</th><td>{{ empty($summary['structuresSaved']) ? 'Unchanged' : 'Saved' }}</td></tr>
      </tbody>
    </table>

    @if ($submission['operations'] !== [])
      <h2 class="h5">Operations</h2>
      <table class="table table-sm table-bordered align-middle">
        <thead>
          <tr><th scope="col">Action</th><th scope="col">Motivation</th><th scope="col">State</th><th scope="col">Sent as</th><th scope="col">Stored as</th></tr>
        </thead>
        <tbody>
          @foreach ($submission['operations'] as $op)
            <tr>
              <td><span class="badge {{ $badges[$op['action']] ?? 'text-bg-secondary' }}">{{ $op['action'] }}</span></td>
              <td>{{ $op['motivation'] ?? '' }}</td>
              <td>{{ $op['action'] === 'delete' ? '' : (\App\Annotation\ModerationState::tryFrom($op['state'] ?? '')?->label() ?? '') }}</td>
              <td><code>{{ $op['submittedId'] }}</code></td>
              <td>
                <a href="{{ $op['storedId'] }}"><code>{{ $op['storedId'] }}</code></a>
                @isset($op['note'])<div class="form-text">{{ $op['note'] }}</div>@endisset
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif

    <h2 class="h5">JSON</h2>
    <ul class="nav nav-tabs" role="tablist">
      <li class="nav-item" role="presentation">
        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#json-sent" type="button" role="tab">Changeset sent by Lychee</button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#json-stored" type="button" role="tab">AnnotationPage published by the site (published annotations only)</button>
      </li>
    </ul>
    <div class="tab-content border border-top-0 p-2 mb-4">
      <pre id="json-sent" class="tab-pane fade show active small mb-0 overflow-auto" style="max-height: 30rem" role="tabpanel">{{ json_encode($submission['changeset'], $pretty) }}</pre>
      <pre id="json-stored" class="tab-pane fade small mb-0 overflow-auto" style="max-height: 30rem" role="tabpanel">{{ json_encode($submission['published_page'], $pretty) }}</pre>
    </div>
  @endif

  @if ($recent !== [])
    <h2 class="h5">Recent submissions</h2>
    <table class="table table-sm table-striped">
      <thead>
        <tr><th scope="col">Submission</th><th scope="col">Node</th><th scope="col">By</th><th scope="col">Created / updated / deleted</th><th scope="col">Saved</th></tr>
      </thead>
      <tbody>
        @foreach ($recent as $row)
          <tr>
            <td><a href="/submissions/{{ $row['id'] }}">{{ $row['id'] }}</a></td>
            <td>{{ $row['title'] }}</td>
            <td>{{ $row['user_name'] }}</td>
            <td>{{ $row['summary']['created'] ?? 0 }} / {{ $row['summary']['updated'] ?? 0 }} / {{ $row['summary']['deleted'] ?? 0 }}</td>
            <td>{{ $row['created'] }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
@endsection
