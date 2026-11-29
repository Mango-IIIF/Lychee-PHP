{{--
    An item's page: Mango (partials/viewer), its details, and the call to action to annotate it
    (tender WP8.1 and WP8.2).

    @var \App\Node\Node $node
    @var string $manifestUrl
    @var string $annotationsUrl
    @var int $annotationCount published annotations
    @var list<array{kind: string, text: string, author: string, generator: ?string}> $annotations the published annotations
    @var list<string> $contributors who wrote them
    @var int $myPending the logged-in user's annotations waiting for moderation
    @var bool $canAnnotate
    @var bool $canEdit
    @var array<int, \App\Node\Node> $collections the collections it is in
--}}
@extends('layout')

@section('title', $node->label())

@section('content')
  <nav aria-label="breadcrumb">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="/">Gallery</a></li>
      <li class="breadcrumb-item active" aria-current="page">{{ $node->label() }}</li>
    </ol>
  </nav>

  <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div class="min-w-0 flex-grow-1">
      <h1 class="h3 mb-0">{{ $node->label() }}</h1>
      @if (isset($node->title['cy']) && $node->title['cy'] !== $node->label())
        <p class="lead mb-0" lang="cy">{{ $node->title['cy'] }}</p>
      @endif
    </div>
    <div class="d-flex gap-2 flex-shrink-0">
      @if ($canAnnotate)
        <a class="btn btn-primary" href="/node/{{ $node->nid }}/annotate">Add an annotation <span lang="cy">/ Ychwanegu anodiad</span></a>
      @elseif (!auth()->check() && $node->allowsAnnotations)
        <a class="btn btn-outline-primary" href="/login">Log in to annotate</a>
      @endif
      @if ($canEdit)
        <a class="btn btn-outline-secondary" href="/node/{{ $node->nid }}/edit">Edit</a>
      @endif
    </div>
  </div>

  @if ($myPending > 0)
    <div class="alert alert-info">
      {{ $myPending }} of your annotations {{ $myPending === 1 ? 'is' : 'are' }} waiting for a moderator. They appear here once published.
    </div>
  @endif

  @include('partials.viewer')

  <div class="row g-4">
    <div class="col-lg-8">
      @foreach (['en' => 'English', 'cy' => 'Cymraeg'] as $langcode => $language)
        @isset($node->body[$langcode])
          <h2 class="h5">{{ $language }}</h2>
          <p lang="{{ $langcode }}" style="white-space: pre-line">{{ $node->body[$langcode] }}</p>
        @endisset
      @endforeach

      @if ($annotations !== [])
        {{-- Also in the viewer's Annotations panel; listed here for readers who don't open it. --}}
        <h2 class="h5">Annotations</h2>
        <table class="table table-sm">
          <thead><tr><th scope="col">Kind</th><th scope="col">Annotation</th><th scope="col">By</th></tr></thead>
          <tbody>
            @foreach ($annotations as $annotation)
              <tr>
                <td>{{ $annotation['kind'] }}</td>
                <td>
                  {{ $annotation['text'] }}
                  @if ($annotation['generator'])
                    <div class="small text-body-secondary">Suggested by AI: {{ $annotation['generator'] }}</div>
                  @endif
                </td>
                <td>{{ $annotation['author'] }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>
    <div class="col-lg-4">
      <table class="table table-sm">
        <tbody>
          @if ($node->creator)
            <tr><th scope="row">Creator</th><td>{{ $node->creator }}</td></tr>
          @endif
          @if ($node->date)
            <tr><th scope="row">Date</th><td>{{ $node->date }}</td></tr>
          @endif
          <tr><th scope="row">Contributed by</th><td>{{ $node->ownerName }}</td></tr>
          <tr><th scope="row">Media</th><td>{{ $node->mediaSummary() }}</td></tr>
          @foreach ($node->transcripts as $transcript)
            <tr><th scope="row">Transcript</th><td><a href="{{ $transcript->url }}" hreflang="{{ $transcript->langcode }}">{{ $transcript->label }}</a></td></tr>
          @endforeach
          @if ($node->attribution)
            <tr><th scope="row">Credit</th><td class="small">{{ $node->attribution }}</td></tr>
          @endif
          <tr>
            <th scope="row">Annotations</th>
            <td>
              {{ $annotationCount }}
              @if ($contributors !== [])
                <div class="small text-body-secondary">by {{ implode(', ', $contributors) }}</div>
              @endif
            </td>
          </tr>
          <tr>
            <th scope="row">Annotating</th>
            <td>{{ $node->allowsAnnotations ? 'Anyone with an account may annotate' : 'Only the owner may annotate' }}</td>
          </tr>
          @foreach ($collections as $collection)
            <tr><th scope="row">Collection</th><td><a href="/node/{{ $collection->nid }}">{{ $collection->label() }}</a></td></tr>
          @endforeach
        </tbody>
      </table>

      <h2 class="h6">IIIF</h2>
      <ul class="list-unstyled small">
        <li><a href="{{ $manifestUrl }}">Manifest</a></li>
        @if ($annotationCount > 0)
          <li><a href="{{ $annotationsUrl }}">Annotations</a></li>
        @endif
      </ul>
    </div>
  </div>
@endsection
