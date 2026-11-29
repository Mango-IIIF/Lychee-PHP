# Lychee-PHP

A Laravel site that behaves like a small People's Collection Wales: a gallery of items, a page per item with the [Mango](https://github.com/Mango-IIIF/Mango) viewer, logins, and annotating with the [Lychee](https://github.com/Mango-IIIF/Lychee) editor, with moderation. It plays the part of the Drupal work described in the IIIF annotation tender, using the tender's IIIF URLs, and builds every IIIF response with [php-iiif](https://github.com/Mango-IIIF/php-iiif) (`pcw/iiif-presentation`). The data is in SQLite tables shaped like Drupal's.

1. The installer imports each IIIF manifest in `manifests/` as an item node: English and Welsh title and description, creator, date, and one file per image or recording, plus a recording's cover image, transcripts, chapters, licence and credit line. It adds three collections and some [sample annotations](#sample-data).
2. The site builds each item's manifest from those fields with php-iiif, at `/iiif/3/item/{nid}/manifest`. Each canvas is identified by its file id.
3. An item's page shows it in the Mango viewer. Users who may annotate it see **Add an annotation**, which opens Lychee.
4. On save, the page POSTs Lychee's `getChangeset()`. The server checks every change (php-iiif's `AnnotationParser` against the item's manifest, and the tender's permission rules), then saves all of it or none of it.
5. New and changed annotations wait for a moderator. Only published annotations appear at the IIIF URLs.

The sample items are thirteen image manifests from [404mike/iiif-training](https://github.com/404mike/iiif-training), and two recordings from Lychee's demo (`apps/demo/fixtures`): an audio interview (550555) and a video interview (574604), each with a WebVTT transcript, chapters and AI-suggested annotations. Their images, audio and video are served from GitHub Pages, People's Collection Wales and Mux, so the browser needs internet access. The transcripts are stored on the site.

## Run it with Docker

```bash
docker compose up --build        # http://localhost:8080
```

If port 8080 is taken: `APP_PORT=8089 docker compose up --build`.

On first start the container writes Laravel's `.env`, then runs `php artisan site:install`: the migrations, the users, the items and collections, and the sample annotations. The database is `storage/app/lychee.sqlite` in the `storage` volume, so it survives rebuilds; `docker compose down -v` clears it. An existing site is left alone, so after changing the sample data run `site:install --fresh` (below) or `down -v` first.

```bash
docker compose exec app php artisan test                     # the tests
docker compose exec app php artisan site:install --fresh     # start again with a fresh site
```

`app/`, `resources/`, `routes/`, `database/`, `public/assets/` and `tests/` are mounted into the container, so edits show without a rebuild.

## Run it without Docker

You need PHP 8.4+, Composer and Node 22+.

```bash
composer setup                   # .env, app key, site:install, npm ci, npm run build
php artisan serve --port=8080    # http://localhost:8080
php artisan test
```

Set `APP_URL` in `.env` to the address you browse to. The site's IIIF URIs are built from it, so it should not change once annotations exist (like `$base_url` in Drupal's `settings.php`).

## Logging in

Every account's password is **`password`**. Log in with the email address.

| Name | Email | Role | Owns | Their items open to annotation? |
|---|---|---|---|---|
| Site Admin | `admin@example.org` | Administrator | the Penry Williams painting, Merched y Wawr, the two recordings; the oral histories collection | yes |
| Collection Moderator | `moderator@example.org` | Moderator | nothing | n/a |
| Rhys Evans | `rhys@example.org` | Member | the castle, the abandoned building, the beekeeping smoker, the Buenos Aires training day; the Ceredigion collection | yes |
| Siân Morgan | `sian@example.org` | Member | Skomer, the three Manx shearwater items, the Karachi fishing trip; the shearwater collection | yes |
| Jane Jones | `jane@example.org` | Member | the two Jones family pictures | **no**: only Jane may annotate them |
| Tom Davies | `tom@example.org` | Member | nothing (one of the annotators in Lychee's recordings) | n/a |
| Demo User One | `demo1@example.org` | Member | nothing | n/a |
| Demo User Two | `demo2@example.org` | Member | nothing | n/a |

What they can do (tender WP3, `app/Annotation/AnnotationAccess.php`):

- **Annotate an item.** Its owner always may. Anyone logged in may, if the owner has ticked "Let anyone with an account annotate this item" on the Edit form. Each item starts with its owner's default.
- **Edit or delete an annotation.** Its creator, the item's owner, or an admin. A member can't change anyone else's annotation, and nor can a moderator who isn't one of those.
- **Change the table of contents, the titles and the annotation setting.** The item's owner or an admin.
- **Moderate.** Moderators and admins publish or reject pending annotations at **Moderation** in the navbar. Their own annotations are published straight away; everyone else's, new or edited, wait as pending.

Lychee is given the same rules (`editorOptions()`), so it only offers what the server will accept.

## The pages

| Page | Who | What |
|---|---|---|
| `/` | everyone | The gallery: items, then collections |
| `/node/{nid}` | everyone | An item in Mango (`resources/views/partials/viewer.blade.php`). A recording is shown with no brand or title in Mango's top bar, the player stacked above its tabs (transcript, chapters, annotations), no Metadata or Search tab and no audio cover art. Audio is as tall as its controls and open tab (Mango's `av.height: "auto"`); images and video fill a fixed height. Then the English and Welsh description, details, credit line, transcript downloads, published annotations with who wrote them and which an AI suggested, links to its IIIF. The **Add an annotation** button for those who may; **Log in to annotate** for visitors when the item is open. A collection lists its items and opens its IIIF Collection in Mango |
| `/node/{nid}/annotate` | may annotate | Lychee, saving with an AJAX POST. Annotations awaiting moderation are tagged "Awaiting moderation" |
| `/node/{nid}/edit` | owner, admin | The node form: titles, the annotation setting, a revision log message, and Lychee. One POST saves it all, or nothing |
| `/admin/moderation` | moderators | Pending annotations, each with its JSON, to publish or reject |
| `/submissions/{id}` | author, moderators | What a save sent and what the site stored (a debugging aid) |
| `/login` | everyone | Laravel's session login |

## The tender's IIIF URLs

All are public, read-only, built by php-iiif from storage on each request, and sent with CORS and the IIIF JSON-LD content type, so viewers on other sites can load them.

| URL | Returns | Built with |
|---|---|---|
| `/iiif/3/item/{nid}/manifest` | The item's manifest: label, summary, metadata, credit line and navDate from its fields; one canvas per file (`…/canvas/{fid}`), with a recording's cover image and transcripts; the table of contents or chapters; and, once it has published annotations, a reference to them and its search service | `ManifestMapper::mapTranslations()`, configured in `app/Iiif/ItemManifestBuilder.php` |
| `/iiif/3/item/{nid}/annotations` | Its published annotations, as an AnnotationPage | `AnnotationMapper::mapPages()` |
| `/iiif/3/item/{nid}/annotation/{aid}` | One published annotation | `AnnotationMapper::map()` |
| `/iiif/3/item/{nid}/search?q=` | IIIF Content Search 2.0 over its published annotations' labels, text and linked names, in English and Welsh | `SearchResponse`, `TextQuoteSelector` in `app/Iiif/AnnotationSearch.php` |
| `/iiif/3/collection/{nid}` | A collection, listing its items' manifests | `CollectionMapper`, configured in `app/Iiif/CollectionBuilder.php` |

Only the file id is stored for an annotation's target (`field_canvas_key`, a reference to `file_managed`). The canvas URI is built from it when the annotation is published.

An item with no published annotations has no `annotations` or `service` in its manifest; both appear when the first one is published. The `/annotations` and `/search` URLs still answer, with nothing in them.

A recording's transcripts (one WebVTT file per language, tender WP4) are stored at `/storage/transcripts/{nid}-{langcode}.vtt`, also readable from any origin. They are in the manifest as a `supplementing` annotation on the recording's canvas, which Mango and Lychee show as a searchable transcript, and as downloads.

The editor opens the item's public manifest, and also loads a private annotation page, `/node/{nid}/annotate/annotations` (logged in, no CORS), through Lychee's `annotations.sources`. That page adds the pending annotations the user may see (their own; all of them on an item they own; all of them for a moderator), marked `"schema:creativeWorkStatus": "Draft"`, so their work doesn't disappear from the editor while it waits for a moderator, and Lychee tags it "Awaiting moderation" (`app/Iiif/EditorSource.php`). See [issues/README.md](issues/README.md#draft-annotations-who-sees-them).

## Packages

They are installed the way a developer would install them; nothing is vendored into the repository.

| Package | From | Used for |
|---|---|---|
| `laravel/framework` | Composer | Routing, controllers, the service container, Blade, sessions, login, CSRF, the query builder, migrations, seeders, artisan commands, tests |
| `pcw/iiif-presentation` | Composer, from GitHub (not on Packagist yet): a `vcs` repository in `composer.json`, pinned by `composer.lock` | Building, parsing, mapping, validating and serialising IIIF |
| `@mango-iiif/lychee` | npm | The annotation editor. `npm run build` copies its standalone bundle to `public/vendor/lychee` |
| `@mango-iiif/iiif-viewer` | npm | Mango, the viewer on item and collection pages, images and recordings alike (it plays audio and video with `@mango-iiif/av`, which it bundles). Lychee depends on it too; it is listed directly because the site uses it directly. `npm run build` copies it to `public/vendor/mango` |
| `bootstrap` | npm | The page layout. `npm run build` copies it to `public/vendor/bootstrap` |

## How the code maps to Drupal

| Here (Laravel) | Role | Drupal |
|---|---|---|
| `routes/web.php` | Every route; `{node}` is loaded or the request is a 404 | `*.routing.yml`, with a `{node}` parameter converter |
| `app/Http/Controllers/` | Thin controllers: check access, call a service, return a view or a response | Controllers and form submit handlers |
| `app/Providers/AppServiceProvider.php` | Registers php-iiif's services and the login's user provider; Laravel builds the rest from their constructors | `*.services.yml` |
| `app/Account/` | Users with their roles' permissions; `AccountUserProvider` lets Laravel's login read the Drupal-shaped user tables | The user entity, `AccountInterface`, `current_user` |
| Laravel's `web` and `auth` middleware | Sessions, login, and CSRF on every POST (`@csrf` in forms, `X-CSRF-TOKEN` on AJAX) | The session, `_user_is_logged_in`, `form_token` |
| `resources/views/*.blade.php` | Bootstrap 5 pages | Twig templates |
| `database/migrations/` | Drupal-shaped tables (below) | Entity and field storage schema |
| `database/seeders/` + `app/Console/Commands/InstallSite.php` | Roles, users, items, collections, sample annotations | `drush site:install` + a migration |
| `app/Node/` | Nodes and their files; `ManifestImporter` parses a manifest into fields; `CanvasMigrationMap` remembers which file each source canvas became | Node storage; a migration's process plugins and map table |
| `app/Iiif/` | The IIIF URLs: manifests, collections, annotation pages, search, and the editor's private annotation page | A controller using php-iiif |
| `app/Annotation/AnnotationFields.php` | **The field mapping**: names every annotation field (`STORAGE`), and builds the `AnnotationMappingConfig` php-iiif reads in both directions | The annotation entity type's field definitions |
| `app/Annotation/AnnotationStorage.php` | Loads and saves annotation entities across their tables, with their moderation state | `$entityTypeManager->getStorage('annotation')` |
| `app/Annotation/AnnotationAccess.php` | Who may annotate, edit, delete and moderate | An entity access handler + `*.permissions.yml` |
| `app/Changeset/` | `ChangesetValidator` checks everything and lists **every** problem; `ChangesetService::save()` applies it in one transaction | The service a controller calls |
| `app/Submission/SubmissionLog.php` | A copy of every accepted changeset, shown on `/submissions/{id}`: a debugging aid for the POC | Not needed; Drupal's logging if wanted |
| `public/assets/annotate.js` | Mounts the editor on the Annotate and Edit pages and posts its changeset | A library attached to the page, reading `drupalSettings` |

Laravel's own `users` migration, `User` model and password resets are not used: users live in Drupal-shaped tables. `config/` holds only what differs from Laravel's defaults: the login's user provider (`auth.php`), the session cookie (`session.php`) and cache hardening (`cache.php`).

## The database

Table names follow Drupal's SQL storage, so the queries read like the ones Drupal runs:

| Tables | Holds |
|---|---|
| `users`, `users_field_data`, `user__roles`, `user__field_allow_annotations`, `role`, `role__permissions` | The eight users (with password hashes), their roles, and each one's default annotation setting. Drupal keeps roles in config; two tables stand in for it |
| `node`, `node_field_data`, `node_revision` | Items and collections. `node_field_data` has one row per language (`en`, `cy`); every save of the node form adds a revision with its log message |
| `node__body` | The description, per language |
| `file_managed` | Every file: images and recordings hosted elsewhere (the uri is a URL), and transcripts stored on the site (`public://…`) |
| `node__field_media` | Each item's images or recording, in order, with their size or length and labels. Each is one canvas |
| `node__field_cover`, `node__field_transcript` | A recording's cover image, and its WebVTT transcripts with their languages |
| `node__field_media_type`, `node__field_creator`, `node__field_date`, `node__field_licence`, `node__field_attribution`, `node__field_allow_annotations`, `node__field_iiif_structures` | The other item fields; the last is the table of contents or chapters (JSON) |
| `node__field_items` | A collection's items |
| `migrate_map_iiif_canvas` | Which file each source canvas became |
| `annotation`, `annotation_field_data` | Each annotation's id, uuid, creator, moderation state and dates |
| `annotation__{field}` | One table per field in `AnnotationFields::STORAGE`: `entity_id`, `delta`, `{field}_{property}`. Besides text, labels, targets and linked resources, these record which AI tool suggested an annotation, its classification (Person, Place…) and its text's purpose, as written by Lychee's RAMP prototype |
| `annotation_changeset_log` | Every accepted changeset, for the submission page |

## Where php-iiif is used

| php-iiif | Used in | For |
|---|---|---|
| `ManifestMapper`, `MappingConfig`, `MediaResolver`, `MapRightsResolver` | `ItemManifestBuilder`, `NodeMediaResolver` | Each item's manifest, from its translations (`Node::translations()`, shaped like Drupal's `$node->toArray()`); the resolver says what each file is (image, sound, video or WebVTT transcript) and supplies the cover image; the licence becomes part of the attribution. Untranslated fields (creator, date, credit line) are `translatable: false`, and the transcripts come from `transcripts('field_transcript', for: 'field_media', downloads: true)` |
| `CollectionMapper::mapTranslations()` | `CollectionBuilder` | Collections in English and Welsh, with each member described by the item mapping |
| `TemplateIdStrategy` / `PublishingIdStrategy` (with the tender's templates, in `UriScheme`) | `AppServiceProvider` | Minting `…/iiif/3/item/{nid}/manifest`, `…/canvas/{fid}`, `…/annotation/{aid}`, `…/annotations`, `…/search` and `…/collection/{nid}`, and reading them back when an annotation comes back to be changed |
| `AnnotationMappingConfig` | `AnnotationFields::mapping()` | Describing the annotation fields once, including the creator as a Person with their name, the moderation state (`status()`: pending as `"Draft"`, rejected as `"Rejected"`), and the RAMP fields (`annotationGenerator`, `classification`, `bodyPurpose`, `resourceFormat`) |
| `AnnotationParser` | `ChangesetValidator` | W3C JSON → field values, given the item's `Manifest`, so a target on any other canvas or manifest is refused |
| `AnnotationMapper::check()` | `ChangesetValidator` | Motivation rules, e.g. a tag needs text |
| `AnnotationMapper::mapPages()` / `map()` | `AnnotationPagePublisher`, `EditorSource`, `AnnotationSearch` | Stored fields → annotations |
| `PresentationInput::structures()` (`maxRangeLevels: 2`) | `ChangesetValidator`, `ItemManifestBuilder`, `ManifestImporter` | Cleaning and validating an untrusted table of contents or chapters, two levels deep, on this item's canvases only |
| `SearchResponse`, `TextQuoteSelector` | `AnnotationSearch` | Content Search 2.0 responses |
| `Serializer` | `IiifResponse` | Writing IIIF JSON |
| `Validator` | `tests/Feature/SiteTest.php` | Checking every manifest and collection |

## Rules the server enforces

Covered by `tests/Feature/` (`php artisan test`).

- **Who:** the user comes from the login session, never from the request body.
- **Own vs. any:** the creator is read from the stored annotation; a `creator` in the submitted JSON is ignored.
- **What can change:** an update or delete must name a URI this site minted for this item; anything else is read-only (**422**).
- **Where:** each target must be one of this item's canvases, and any manifest it names must be this item's.
- **All or nothing:** any error rejects the whole changeset, and the node form's revision with it. The response lists every problem as `{kind, scope, id, path, message}`; the status is 422 (invalid) over 409 (conflict, e.g. already deleted) over 403 (forbidden). A missing or expired CSRF token is Laravel's **419**.
- **Retries:** a create whose draft UUID is already stored returns the existing URI and isn't saved again.
- **Moderation:** pending and rejected annotations never appear at the IIIF URLs or in search.

## Sample data

- `manifests/{nid}.json`: the items. Their owners are set in `database/seeders/NodeSeeder.php`. `550555.json` and `574604.json` are Lychee's demo recordings, unchanged.
- `manifests/files/{nid}/`: local copies of files a manifest names but can't be fetched from (the recordings' transcripts, which Lychee's demo serves from its dev server). The importer stores them on the site.
- `manifests/collections/{nid}.json`: three collections: a title per language, a description, an owner and the items' nids.
- `manifests/annotations/{nid}.json`: annotations on ten items, by different users. Between them they cover notes, tags, transcriptions, identifications (Wikidata) and links to other items; boxes, a polygon, whole images and time ranges; English-only and bilingual text. Those on the two recordings are Lychee's demo annotations (`annotations.json`), suggested by its RAMP prototype, with their AI generator and classifications; they were regrouped by creator, given draft ids and stripped of `creator`. Each file lists, per user, annotations written as Lychee sends them:

  ```json
  [
    { "uid": 4567, "annotations": [ { "id": "urn:uuid:…", "type": "Annotation", "motivation": "commenting", "body": …, "target": … } ] },
    { "uid": 1203, "state": "pending", "annotations": [ … ] }
  ]
  ```

  They name the source manifests' canvases. `AnnotationSeeder` moves each one onto the site's own canvas through `migrate_map_iiif_canvas`, then saves each user's list as one changeset through `ChangesetService`, exactly as the editor's save does. So the sample data passes the same checks, and a mistake in a file stops the install. Groups marked `"state": "pending"` are left for a moderator: three annotations, to try the queue with.

The tests start without the sample annotations, apart from `SampleAnnotationsTest`, which adds them.

## Left for the Drupal build

Issues raised for php-iiif, Lychee and Mango, all now fixed, are in [issues/README.md](issues/README.md). The POC stops short of the following, which a production Drupal site would decide on or build:

1. **Rejected annotations disappear.** The editor's page leaves them out, so a contributor never learns one was rejected. Lychee can show them read-only with a "Rejected" tag, and the mapping already writes the state; whether to show them is for PCW to decide.
2. **Edits wait in place.** A member's edit of a published annotation takes it off the public page until a moderator approves it again; Drupal's content moderation would keep the published version live meanwhile. Nobody is notified of decisions.
3. **The node form can't recover.** A rejected node-form save loses the annotation edits: Lychee has no API to load a changeset back in.
4. **No conflict detection between two editors.** Lychee sends no version with `updated`, so concurrent edits overwrite each other.
5. **No transcript upload, no caching, English interface.** Transcripts arrive with the imported manifests; there is no form to upload or replace one (WP4). Manifests are built on every request. The pages' own text isn't translated into Welsh.
