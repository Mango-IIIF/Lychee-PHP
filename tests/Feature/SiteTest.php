<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Annotation\AnnotationAccess;
use App\Changeset\Changeset;
use App\Changeset\ChangesetRejected;
use App\Changeset\ChangesetService;
use App\Iiif\CollectionBuilder;
use App\Iiif\IiifResponse;
use App\Iiif\ItemManifestBuilder;
use App\Node\NodeRepository;
use Database\Seeders\RecordingTranscriptSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Pcw\Iiif\Presentation\Model\Resource;
use Pcw\Iiif\Presentation\Validation\Validator;
use Tests\LycheeJson;
use Tests\TestCase;

/**
 * The import, the manifests the site builds (tender WP1), what each user may do, and the node form.
 */
final class SiteTest extends TestCase
{
    public function testEveryManifestIsImportedAsAnItemWithItsFilesAndTranslations(): void
    {
        $items = app(NodeRepository::class)->items();

        self::assertCount(15, $items);
        $castle = $items[self::CASTLE];
        self::assertSame(['en' => 'Aberystwyth Castle, January 2015', 'cy' => 'Castell Aberystwyth, Ionawr 2015'], $castle->title);
        self::assertArrayHasKey('cy', $castle->body);
        self::assertSame('Gruffydd E. Jones', $castle->creator);
        self::assertSame('2015-04-30', $castle->date);
        self::assertSame('Rhys Evans', $castle->ownerName);
        self::assertSame('https://404mike.github.io/iiif-training/images/22.jpg', $castle->files[0]->url);
        self::assertSame([1100, 715], [$castle->files[0]->width, $castle->files[0]->height]);
        self::assertCount(13, $items[3026706]->files);
    }

    public function testRecordingsAreImportedWithTheirCoverTranscriptAndCredit(): void
    {
        $audio = $this->node(self::AUDIO);
        self::assertSame('audio', $audio->mediaType);
        self::assertSame(3282.385, $audio->files[0]->duration);
        self::assertSame('Audio · 54:42', $audio->mediaSummary());
        self::assertSame('https://www.peoplescollection.wales/sites/default/files/images/2017/February/VSW065.4_1.jpg', $audio->cover?->url);
        self::assertSame('en', $audio->transcripts[0]->langcode);
        self::assertStringEndsWith('/storage/transcripts/550555-en.vtt', $audio->transcripts[0]->url);
        self::assertSame('creative-archive', $audio->licence);
        self::assertStringStartsWith('Recording © Women\'s Archive Wales 2014.', (string) $audio->attribution);

        $video = $this->node(self::VIDEO);
        self::assertSame('video', $video->mediaType);
        self::assertSame([1280, 720, 846.64], [$video->files[0]->width, $video->files[0]->height, $video->files[0]->duration]);
    }

    public function testItemsStartWithTheirOwnersAnnotationSetting(): void
    {
        self::assertTrue($this->node(self::CASTLE)->allowsAnnotations);
        self::assertFalse($this->node(self::FAMILY)->allowsAnnotations);
    }

    public function testCollectionsListTheirItems(): void
    {
        $collections = app(NodeRepository::class)->collections();

        self::assertCount(3, $collections);
        self::assertSame([3026546, 3026556, 3026706], $collections[self::COLLECTION]->items);
    }

    public function testACollectionAndItsMembersAreLabelledInEnglishAndWelsh(): void
    {
        $collection = json_decode((string) IiifResponse::of(app(CollectionBuilder::class)->build($this->node(self::COLLECTION)))->getContent(), true);

        self::assertSame(['Arbrawf Boston aderyn drycin Manaw, 1952'], $collection['label']['cy']);
        self::assertSame(["Rosario Mazzeo releasing Manx Shearwater 'AX 6587' from Boston, USA, 1952"], $collection['items'][0]['label']['en']);
        self::assertSame(['Rosario Mazzeo yn rhyddhau aderyn Drycin Manaw (AX 6587) o Foston, UDA, 1952'], $collection['items'][0]['label']['cy']);
    }

    public function testEveryManifestAndCollectionIsValidIiif(): void
    {
        foreach (app(NodeRepository::class)->items() as $item) {
            self::assertSame([], self::errors(app(ItemManifestBuilder::class)->build($item)), "Item {$item->nid}");
        }
        foreach (app(NodeRepository::class)->collections() as $collection) {
            self::assertSame([], self::errors(app(CollectionBuilder::class)->build($collection)), "Collection {$collection->nid}");
        }
    }

    public function testTheManifestUsesTheTendersUris(): void
    {
        $this->publishAnnotationOnTheCastle();
        $manifest = $this->manifestJson(self::CASTLE);
        $fid = $this->node(self::CASTLE)->files[0]->fid;

        self::assertSame(self::BASE . '/iiif/3/item/445580/manifest', $manifest['id']);
        self::assertSame(self::BASE . "/iiif/3/item/445580/canvas/$fid", $manifest['items'][0]['id']);
        self::assertSame([['id' => self::BASE . '/iiif/3/item/445580/annotations', 'type' => 'AnnotationPage']], $manifest['annotations']);
        self::assertSame(['id' => self::BASE . '/iiif/3/item/445580/search', 'type' => 'SearchService2'], $manifest['service'][0]);
    }

    public function testAnItemWithNoPublishedAnnotationsHasNoAnnotationPageOrSearch(): void
    {
        $manifest = $this->manifestJson(self::CASTLE);

        self::assertArrayNotHasKey('annotations', $manifest);
        self::assertArrayNotHasKey('service', $manifest);
    }

    public function testAnAudioManifestHasItsRecordingCoverChaptersAndCredit(): void
    {
        $manifest = $this->manifestJson(self::AUDIO);
        $canvas = $manifest['items'][0];

        self::assertSame(3282.385, $canvas['duration']);
        self::assertSame('Sound', $canvas['items'][0]['items'][0]['body']['type']);
        // The cover is shown while it plays, and before.
        self::assertSame('Image', $canvas['accompanyingCanvas']['items'][0]['items'][0]['body']['type']);
        self::assertArrayHasKey('placeholderCanvas', $canvas);
        // 14 chapters under one table of contents, on this site's canvas.
        self::assertCount(14, $manifest['structures'][0]['items']);
        self::assertSame($canvas['id'] . '#t=0,190', $manifest['structures'][0]['items'][0]['items'][0]['id']);
        // The credit line, with the licence.
        self::assertStringContainsString('Creative Archive Licence</a>', $manifest['requiredStatement']['value']['en'][0]);
    }

    public function testBothRecordingsHaveEnglishAndWelshTranscriptsAndDownloads(): void
    {
        foreach ([self::AUDIO, self::VIDEO] as $nid) {
            $canvas = $this->manifestJson($nid)['items'][0];
            $transcript = $canvas['annotations'][0]['items'][0];
            self::assertSame('supplementing', $transcript['motivation']);
            self::assertSame('Choice', $transcript['body']['type']);

            $tracks = $transcript['body']['items'];
            self::assertSame(['en', 'cy'], array_column($tracks, 'language'));
            self::assertSame(['text/vtt', 'text/vtt'], array_column($tracks, 'format'));
            self::assertSame(array_column($tracks, 'id'), array_column($canvas['rendering'], 'id'));
            self::assertStringEndsWith("/storage/transcripts/$nid-cy.vtt", $tracks[1]['id']);
            self::assertArrayHasKey('cy', $tracks[1]['label']);

            $disk = Storage::disk('public');
            self::assertSame(
                file_get_contents(base_path("manifests/files/$nid/transcript-cy.vtt")),
                $disk->get("transcripts/$nid-cy.vtt"),
            );
        }
    }

    public function testExistingInstallationsCanAddTheWelshTracksWithoutReimportingItems(): void
    {
        DB::table('node__field_transcript')->where('field_transcript_langcode', 'cy')->delete();
        $audio = $this->node(self::AUDIO);
        $video = $this->node(self::VIDEO);

        $this->seed(RecordingTranscriptSeeder::class);
        $fileCount = DB::table('file_managed')->count();
        $this->seed(RecordingTranscriptSeeder::class);

        self::assertSame($fileCount, DB::table('file_managed')->count());
        foreach ([$audio, $video] as $before) {
            $after = $this->node($before->nid);
            self::assertSame($before->vid, $after->vid);
            self::assertSame($before->transcripts[0]->fid, $after->transcripts[0]->fid);
            self::assertSame(['en', 'cy'], array_column($after->transcripts, 'langcode'));
        }
    }

    public function testAVideoManifestHasItsStreamAndPoster(): void
    {
        $canvas = $this->manifestJson(self::VIDEO)['items'][0];

        self::assertSame([1280, 720, 846.64], [$canvas['width'], $canvas['height'], $canvas['duration']]);
        self::assertSame(['type' => 'Video', 'format' => 'application/vnd.apple.mpegurl'], array_intersect_key($canvas['items'][0]['items'][0]['body'], ['type' => 1, 'format' => 1]));
        self::assertArrayHasKey('placeholderCanvas', $canvas);
        self::assertArrayNotHasKey('accompanyingCanvas', $canvas);
    }

    public function testTheManifestCarriesTheItemsFieldsInEnglishAndWelsh(): void
    {
        $manifest = $this->manifestJson(self::CASTLE);

        self::assertSame(['en' => ['Aberystwyth Castle, January 2015'], 'cy' => ['Castell Aberystwyth, Ionawr 2015']], $manifest['label']);
        self::assertSame(['en', 'cy'], array_keys($manifest['summary']));
        self::assertSame('2015-04-30T00:00:00Z', $manifest['navDate']);
        self::assertSame(['en' => ['Creator'], 'cy' => ['Crëwr']], $manifest['metadata'][0]['label']);
        self::assertSame(['none' => ['Gruffydd E. Jones']], $manifest['metadata'][0]['value']);
    }

    public function testTheManifestOmitsMissingOptionalFieldsAndKeepsAnUnparsedDateAsMetadata(): void
    {
        DB::table('node__body')->where('entity_id', self::CASTLE)->update(['body_value' => ' ']);
        DB::table('node__field_creator')->where('entity_id', self::CASTLE)->delete();
        DB::table('node__field_date')->where('entity_id', self::CASTLE)->update(['field_date_value' => 'circa 2015']);

        $manifest = $this->manifestJson(self::CASTLE);

        self::assertArrayNotHasKey('summary', $manifest);
        self::assertArrayNotHasKey('requiredStatement', $manifest);
        self::assertArrayNotHasKey('navDate', $manifest);
        self::assertSame([['en' => ['Date'], 'cy' => ['Dyddiad']], ['en' => ['Contributed by'], 'cy' => ['Cyfrannwyd gan']]], array_column($manifest['metadata'], 'label'));
        self::assertSame(['none' => ['circa 2015']], $manifest['metadata'][0]['value']);

        DB::table('users_field_data')->where('uid', self::RHYS)->update(['status' => 0]);

        $manifest = $this->manifestJson(self::CASTLE);
        self::assertSame([['en' => ['Date'], 'cy' => ['Dyddiad']]], array_column($manifest['metadata'], 'label'));
    }

    public function testTheEditorOffersWhatTheServerWillAccept(): void
    {
        $access = app(AnnotationAccess::class);
        $castle = $this->node(self::CASTLE);

        self::assertSame(['permissions' => ['edit' => 'all', 'delete' => 'all'], 'visibility' => 'all', 'contents' => true], $access->editorOptions($this->user(self::ADMIN), $castle));
        // The owner may change everything on their item.
        self::assertSame(['permissions' => ['edit' => 'all', 'delete' => 'all'], 'visibility' => 'all', 'contents' => true], $access->editorOptions($this->user(self::RHYS), $castle));
        // Anyone else, moderators included, only their own annotations.
        self::assertSame(['permissions' => ['edit' => 'own', 'delete' => 'own'], 'visibility' => 'all', 'contents' => false], $access->editorOptions($this->user(self::MODERATOR), $castle));
        self::assertSame(['permissions' => ['edit' => 'own', 'delete' => 'own'], 'visibility' => 'all', 'contents' => false], $access->editorOptions($this->user(self::DEMO), $castle));
    }

    public function testTheNodeFormSavesARevision(): void
    {
        $nodes = app(NodeRepository::class);
        $vid = $nodes->saveForm($this->node(self::CASTLE), ['en' => 'Aberystwyth Castle in the snow', 'cy' => 'Castell Aberystwyth yn yr eira'], false, 'Better title', self::RHYS);

        $saved = $this->node(self::CASTLE);
        self::assertSame(['en' => 'Aberystwyth Castle in the snow', 'cy' => 'Castell Aberystwyth yn yr eira'], $saved->title);
        self::assertFalse($saved->allowsAnnotations);
        self::assertSame($vid, $saved->vid);
        self::assertSame('Better title', DB::table('node_revision')->where('vid', $vid)->value('revision_log'));
    }

    public function testARejectedChangesetRollsBackTheNodeRevisionToo(): void
    {
        $castle = $this->node(self::CASTLE);
        $bad = new Changeset(self::manifestUri(self::CASTLE), deleted: ['https://example.org/not-ours']);

        try {
            DB::connection()->transaction(fn (): array => [
                app(NodeRepository::class)->saveForm($castle, ['en' => 'Should not stick'], false, '', self::RHYS),
                app(ChangesetService::class)->save($bad, $castle, $this->user(self::RHYS)),
            ]);
            self::fail('The changeset was saved');
        } catch (ChangesetRejected) {
        }

        self::assertSame('Aberystwyth Castle, January 2015', $this->node(self::CASTLE)->label());
        self::assertTrue($this->node(self::CASTLE)->allowsAnnotations);
    }

    /**
     * php-iiif's validator's errors (not warnings), e.g. "items[0]: Canvas must have width and height".
     *
     * @return list<string>
     */
    private static function errors(Resource $resource): array
    {
        $errors = [];
        foreach ((new Validator())->validate($resource) as $violation) {
            if ($violation->isError()) {
                $errors[] = "{$violation->path}: {$violation->message}";
            }
        }

        return $errors;
    }

    /**
     * The manifest as the site serves it.
     *
     * @return array<string, mixed>
     */
    private function manifestJson(int $nid): array
    {
        return json_decode((string) IiifResponse::of(app(ItemManifestBuilder::class)->build($this->node($nid)))->getContent(), true);
    }

    /**
     * A moderator's tag on the castle, published straight away.
     */
    private function publishAnnotationOnTheCastle(): void
    {
        $tag = LycheeJson::tag(LycheeJson::draft(), $this->canvasUri(self::CASTLE), self::manifestUri(self::CASTLE), 'castle');
        app(ChangesetService::class)->save(new Changeset(self::manifestUri(self::CASTLE), created: [$tag]), $this->node(self::CASTLE), $this->user(self::MODERATOR));
    }
}
