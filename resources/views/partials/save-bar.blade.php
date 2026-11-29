{{--
    The pending changes and the save button. In the node form it submits the form; on the
    Annotate tab public/assets/annotate.js sends the changeset with an AJAX POST.
    The label is not "Save annotation(s)": that is the editor's own button for one annotation.
--}}
<div class="d-flex justify-content-between align-items-center mb-3">
  <div id="changeset-status"><span class="badge text-bg-secondary">No changes</span></div>
  <button type="{{ $mode === 'node' ? 'submit' : 'button' }}" id="save-button" class="btn btn-primary" @disabled($mode !== 'node')>
    {{ $settings['saveLabel'] }}
  </button>
</div>
