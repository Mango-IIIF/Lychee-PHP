{{--
    The item in Mango.

    @var \App\Node\Node $node
    @var string $manifestUrl
--}}
@php
  // <mango-viewer>'s JSON config. A recording uses Mango's av mode, whose player options sit at the
  // top level of the config: no Mango top bar (the page has the title), the player stacked above
  // its tabs, the chapters tab (shown when the manifest has structures), no metadata tab (the page
  // lists the details), no search tab (the transcript tab has its own find; Mango leaves it out by
  // default) and no cover art.
  // Audio is as tall as its controls and tab bar, and an open tab up to 480px: Mango sizes itself
  // (height "auto"), so the page gives it no height. Images and video fill a fixed height.
  $mangoConfig = ['theme' => 'light', 'language' => 'en'];
  $mode = 'viewer';
  if ($node->mediaType !== 'image') {
      $mode = 'av';
      $mangoConfig += [
          'header' => ['showBrand' => false, 'showTitle' => false],
          'layout' => 'stacked',
          'panels' => ['chapters' => true, 'metadata' => false],
          'showAudioArtwork' => false,
          ...($node->mediaType === 'audio' ? ['height' => 'auto', 'maxPanelHeight' => '480px'] : []),
      ];
  }
  $height = $node->mediaType === 'audio' ? '' : ' --mango-viewer-height: min(75vh, 800px);';
@endphp

<div class="border mb-3">
  <mango-viewer id="viewer" mode="{{ $mode }}" manifest-id="{{ $manifestUrl }}" config="{{ json_encode($mangoConfig) }}" style="display: block;{{ $height }}"></mango-viewer>
</div>
<script type="module" src="/vendor/mango/mango-viewer-element.js"></script>
