{{--
    The home page: every item, newest first, then the collections.

    @var array<int, \App\Node\Node> $items
    @var array<int, \App\Node\Node> $collections
    @var array<int, int> $annotationCounts nid => published annotations
--}}
@extends('layout')

@section('title', 'Gallery')

@section('content')
  <h1 class="h4">Items</h1>
  <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-4 g-3">
    @foreach ($items as $item)
      <div class="col">
        <div class="card h-100">
          @if ($item->thumbnail())
            <div class="ratio ratio-4x3">
              <img src="{{ $item->thumbnail()->url }}" alt="" class="card-img-top object-fit-cover" loading="lazy" />
            </div>
          @endif
          <div class="card-body">
            <h2 class="h6 card-title"><a href="/node/{{ $item->nid }}" class="stretched-link">{{ $item->label() }}</a></h2>
            <p class="card-text small text-body-secondary mb-0">{{ $item->ownerName }}</p>
          </div>
          <div class="card-footer small text-body-secondary d-flex justify-content-between">
            <span>{{ $item->mediaSummary() }}</span>
            <span>
              {{ $annotationCounts[$item->nid] ?? 0 }} {{ ($annotationCounts[$item->nid] ?? 0) === 1 ? 'annotation' : 'annotations' }}
              @if ($item->allowsAnnotations)
                <span class="badge text-bg-success ms-1">Open to annotation</span>
              @endif
            </span>
          </div>
        </div>
      </div>
    @endforeach
  </div>

  @if ($collections !== [])
    <h1 class="h4 mt-4">Collections</h1>
    <div class="row row-cols-1 row-cols-md-2 g-3">
      @foreach ($collections as $collection)
        <div class="col">
          <div class="card h-100">
            <div class="card-body">
              <h2 class="h5 card-title"><a href="/node/{{ $collection->nid }}" class="stretched-link">{{ $collection->label() }}</a></h2>
              <p class="card-text text-body-secondary mb-0">{{ count($collection->items) }} items · {{ $collection->ownerName }}</p>
            </div>
          </div>
        </div>
      @endforeach
    </div>
  @endif
@endsection
