{{--
    A collection's page: its items, and the IIIF Collection in the Mango viewer.

    @var \App\Node\Node $collection
    @var list<\App\Node\Node> $items
    @var string $collectionUrl
--}}
@extends('layout')

@section('title', $collection->label())

@section('content')
  <nav aria-label="breadcrumb">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="/">Gallery</a></li>
      <li class="breadcrumb-item active" aria-current="page">{{ $collection->label() }}</li>
    </ol>
  </nav>

  <h1 class="h3 mb-0">{{ $collection->label() }}</h1>
  @if (isset($collection->title['cy']) && $collection->title['cy'] !== $collection->label())
    <p class="lead" lang="cy">{{ $collection->title['cy'] }}</p>
  @endif
  @isset($collection->body['en'])
    <p>{{ $collection->body['en'] }}</p>
  @endisset
  <p class="small"><a href="{{ $collectionUrl }}">IIIF Collection</a> · Curated by {{ $collection->ownerName }}</p>

  <div class="list-group mb-3">
    @foreach ($items as $item)
      <a href="/node/{{ $item->nid }}" class="list-group-item list-group-item-action">{{ $item->label() }}</a>
    @endforeach
  </div>

  <div class="border">
    <mango-viewer mode="viewer" manifest-id="{{ $collectionUrl }}" config='{"theme":"light","language":"en"}' style="display: block; --mango-viewer-height: min(75vh, 800px);"></mango-viewer>
  </div>
  <script type="module" src="/vendor/mango/mango-viewer-element.js"></script>
@endsection
