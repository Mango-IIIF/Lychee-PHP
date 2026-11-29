/*
 * Mounts <mango-annotation-editor> on a node page and saves its changeset to the server.
 *
 * Settings come from the <script id="drupal-settings"> block (like Drupal's drupalSettings):
 *   mode         "annotate" (AJAX POST) or "node" (hidden field in the node edit form)
 *   csrfToken    sent back in an X-CSRF-TOKEN header (the node form has Laravel's _token field instead)
 *   saveUrl            where the AJAX POST goes
 *   manifestUrl        what the editor opens: the item's public manifest, which the changeset names
 *   editor             the editor's config (its annotations.sources adds the user's pending annotations)
 *   saveLabel          the save button's text
 */

const settings = JSON.parse(document.getElementById('drupal-settings').textContent);

const editor = document.getElementById('editor');
const status = document.getElementById('changeset-status');
const preview = document.getElementById('changeset-json');
const saveButton = document.getElementById('save-button');
const errorBanner = document.getElementById('error-banner');
const nodeForm = document.getElementById('node-form');
const changesetInput = document.getElementById('changeset-input');

// The changeset as last reported by the editor's changesetChange event: what the badges show.
let latest = { hasChanges: false };
let submitting = false;

editor.config = JSON.stringify(settings.editor);
editor.manifestId = settings.manifestUrl;
editor.addEventListener('changesetChange', (event) => showChangeset(event.detail));
if (settings.initialChangeset && typeof editor.setChangeset === 'function') {
  editor.setChangeset(settings.initialChangeset);
}

// Warn before leaving with unsaved changes.
window.addEventListener('beforeunload', (event) => {
  if (!submitting && (latest.hasChanges || editor.hasUnsavedDraft())) {
    event.preventDefault();
  }
});

if (settings.mode === 'node') {
  nodeForm.addEventListener('submit', (event) => {
    if (!confirmUncommittedDraft()) {
      event.preventDefault();
      return;
    }
    changesetInput.value = JSON.stringify(editor.getChangeset());
    setSubmitting(true);
  });
} else {
  saveButton.addEventListener('click', saveWithAjax);
}

async function saveWithAjax() {
  if (!confirmUncommittedDraft()) return;
  const changeset = editor.getChangeset();
  if (!changeset.hasChanges) return;

  errorBanner.hidden = true;
  setSubmitting(true);
  try {
    const response = await fetch(settings.saveUrl, {
      method: 'POST',
      credentials: 'same-origin',
      // Laravel checks X-CSRF-TOKEN, and answers with JSON (also for its own errors) when asked to.
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': settings.csrfToken },
      body: JSON.stringify({ changeset }),
    });
    const data = await response.json();
    if (!response.ok || !data.ok) {
      // Our errors are a list; Laravel's (e.g. 419 for an expired CSRF token) are one message.
      showErrors(response.status, data.errors ?? [{ message: data.message ?? 'The changes could not be saved.' }]);
      setSubmitting(false);
      return;
    }
    // Leave the editor: its draft ids are now stale. Reopening the item loads what was saved.
    window.location.href = data.redirectUrl;
  } catch (error) {
    showErrors('network error', [{ message: error instanceof Error ? error.message : String(error) }]);
    setSubmitting(false);
  }
}

function confirmUncommittedDraft() {
  if (!editor.hasUnsavedDraft()) return true;
  return window.confirm('The annotation form (or the table of contents) has changes you have not applied yet. Save without them?');
}

function setSubmitting(value) {
  submitting = value;
  saveButton.disabled = value || (settings.mode === 'annotate' && !latest.hasChanges);
  saveButton.textContent = value ? 'Saving…' : settings.saveLabel;
}

/** The pending changes as Bootstrap badges, plus the JSON preview. */
function showChangeset(changeset) {
  latest = changeset;
  preview.textContent = JSON.stringify(changeset, null, 2);
  if (changesetInput) changesetInput.value = JSON.stringify(changeset);

  const badges = [
    [changeset.created.length, 'text-bg-success', `${changeset.created.length} created`],
    [changeset.updated.length, 'text-bg-primary', `${changeset.updated.length} updated`],
    [changeset.deleted.length, 'text-bg-danger', `${changeset.deleted.length} deleted`],
    [changeset.structuresChanged, 'text-bg-primary', 'Table of contents changed'],
  ].filter(([show]) => show);
  status.replaceChildren(
    ...(badges.length ? badges : [[true, 'text-bg-secondary', 'No changes']]).map(([, className, text]) => {
      const badge = document.createElement('span');
      badge.className = `badge ${className} me-1`;
      badge.textContent = text;
      return badge;
    }),
  );

  if (settings.mode === 'annotate') saveButton.disabled = submitting || !changeset.hasChanges;
}

/** The server's errors, one per line, e.g. "updated https://…/annotation/3: Your role may not edit this annotation…". */
function showErrors(status, errors) {
  const heading = document.createElement('p');
  heading.className = 'mb-1';
  heading.textContent = `The changes were not saved (${status}). Your edits are still here.`;
  const list = document.createElement('ul');
  list.className = 'mb-0';
  for (const error of errors) {
    const item = document.createElement('li');
    const where = [error.scope, error.id, error.path && `(${error.path})`].filter(Boolean).join(' ');
    item.textContent = where ? `${where}: ${error.message}` : error.message;
    list.append(item);
  }
  errorBanner.replaceChildren(heading, list);
  errorBanner.hidden = false;
}
