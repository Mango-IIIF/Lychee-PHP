<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Account\Account;
use App\Annotation\AnnotationFields;
use App\Annotation\AnnotationStorage;
use App\Annotation\ModerationState;
use App\Changeset\Changeset;
use App\Changeset\ChangesetRejected;
use App\Changeset\ChangesetResult;
use App\Changeset\ChangesetService;
use App\Iiif\AnnotationPagePublisher;
use App\Iiif\ItemManifestBuilder;
use App\Node\Node;
use Illuminate\Support\Facades\DB;
use Pcw\Iiif\Presentation\Mapping\IdStrategy;
use Pcw\Iiif\Presentation\Serializer\V3\Serializer;
use Tests\LycheeJson;
use Tests\TestCase;

/**
 * The save rules, through ChangesetService, mostly on the castle (445580): Rhys owns it and lets
 * anyone annotate it.
 */
final class ChangesetServiceTest extends TestCase
{
    private Node $castle;
    private string $manifest;
    private string $canvas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->castle = $this->node(self::CASTLE);
        $this->manifest = self::manifestUri(self::CASTLE);
        $this->canvas = $this->canvasUri(self::CASTLE);
    }

    // Moderation

    public function testAMembersNewAnnotationWaitsForModeration(): void
    {
        $result = $this->save(self::JANE, created: [$this->comment(LycheeJson::draft())]);

        self::assertSame([LycheeJson::draft() => self::BASE . '/iiif/3/item/445580/annotation/1'], $result->idMap);
        self::assertSame(1, $result->summary()['pending']);
        self::assertSame([], $this->publishedPage()['items']);

        $this->publish(1);
        self::assertCount(1, $this->publishedPage()['items']);
    }

    public function testModeratorsAnnotationsArePublishedStraightAway(): void
    {
        $this->save(self::MODERATOR, created: [$this->comment(LycheeJson::draft())]);

        self::assertCount(1, $this->publishedPage()['items']);
    }

    public function testAMembersEditSendsAPublishedAnnotationBackToModeration(): void
    {
        $id = $this->createAs(self::JANE, publish: true);
        $this->save(self::JANE, updated: [$this->comment($id, 'Changed')]);

        self::assertSame([], $this->publishedPage()['items']);
    }

    // Who may annotate an item (crowdsourcing)

    public function testAnyMemberMayAnnotateAnItemItsOwnerOpenedToEveryone(): void
    {
        self::assertTrue($this->castle->allowsAnnotations);

        self::assertCount(1, $this->save(self::DEMO, created: [$this->comment(LycheeJson::draft())])->idMap);
    }

    public function testOnlyTheOwnerMayAnnotateAnItemTheyKeptToThemselves(): void
    {
        $family = $this->node(self::FAMILY);
        self::assertFalse($family->allowsAnnotations);
        $annotation = LycheeJson::comment(LycheeJson::draft(), $this->canvasUri(self::FAMILY), self::manifestUri(self::FAMILY));
        $changeset = new Changeset(self::manifestUri(self::FAMILY), created: [$annotation]);

        $rejected = $this->rejectedChangeset($changeset, $family, self::DEMO);
        self::assertSame(403, $rejected->httpStatus());
        self::assertCount(1, app(ChangesetService::class)->save($changeset, $family, $this->user(self::JANE))->idMap);
    }

    public function testCollectionsAreNotAnnotated(): void
    {
        $collection = $this->node(self::COLLECTION);

        self::assertSame(422, $this->rejectedChangeset(new Changeset(self::BASE . '/iiif/3/collection/' . self::COLLECTION), $collection, self::ADMIN)->httpStatus());
    }

    // Who may edit and delete an annotation: its creator, the item's owner, or an admin

    public function testTheSiteDecidesTheCreatorNotTheSubmittedJson(): void
    {
        $forged = ['creator' => ['id' => Account::uriOf(self::ADMIN), 'type' => 'Person']] + $this->comment(LycheeJson::draft());
        $this->save(self::MODERATOR, created: [$forged]);

        $published = $this->publishedPage()['items'][0];
        self::assertSame(['id' => Account::uriOf(self::MODERATOR), 'type' => 'Person', 'name' => 'Collection Moderator'], $published['creator']);
        self::assertSame('xywh=pixel:10,20,30,40', $published['target']['selector']['value']);
    }

    public function testAMemberCannotEditSomeoneElsesAnnotationEvenByClaimingToBeItsCreator(): void
    {
        $id = $this->createAs(self::JANE);
        $forged = ['creator' => ['id' => Account::uriOf(self::SIAN), 'type' => 'Person']] + $this->comment($id, 'Hijacked');

        self::assertSame(403, $this->rejected(self::SIAN, updated: [$forged])->httpStatus());
        self::assertSame(403, $this->rejected(self::SIAN, deleted: [$id])->httpStatus());
    }

    public function testAModeratorWhoIsNotTheCreatorCannotEditEither(): void
    {
        $id = $this->createAs(self::JANE);

        self::assertSame(403, $this->rejected(self::MODERATOR, updated: [$this->comment($id, 'Moderated')])->httpStatus());
    }

    public function testTheItemsOwnerMayEditAndDeleteAnyAnnotationOnIt(): void
    {
        $id = $this->createAs(self::JANE, publish: true);

        $this->save(self::RHYS, updated: [$this->comment($id, 'Corrected by the owner')]);
        $stored = app(AnnotationStorage::class)->load(1);
        self::assertSame(self::JANE, AnnotationFields::ownerOf($stored), 'Editing keeps the creator');

        $this->save(self::RHYS, deleted: [$id]);
        self::assertNull(app(AnnotationStorage::class)->load(1));
    }

    public function testAnAdminMayDeleteAnyAnnotation(): void
    {
        $id = $this->createAs(self::JANE);
        $this->save(self::ADMIN, deleted: [$id]);

        self::assertNull(app(AnnotationStorage::class)->load(1));
    }

    // What can be changed

    public function testSendingTheSameDraftAgainDoesNotSaveItTwice(): void
    {
        $draft = $this->comment(LycheeJson::draft());
        $this->save(self::MODERATOR, created: [$draft]);
        $again = $this->save(self::MODERATOR, created: [$draft]);

        self::assertSame(self::BASE . '/iiif/3/item/445580/annotation/1', $again->idMap[$draft['id']]);
        self::assertCount(1, $this->publishedPage()['items']);
    }

    public function testAnnotationsTheSiteDidNotMintAreReadOnly(): void
    {
        $rejected = $this->rejected(self::ADMIN, updated: [$this->comment('https://example.org/someone-elses/annotation/9')]);

        self::assertSame(422, $rejected->httpStatus());
        self::assertSame('updated', $rejected->errors[0]->scope);
    }

    public function testAnAnnotationOfAnotherItemCannotBeReachedThroughThisOne(): void
    {
        $id = $this->createAs(self::JANE);

        self::assertSame(422, $this->rejected(self::ADMIN, deleted: [str_replace('/item/445580/', '/item/1126971/', $id)])->httpStatus());
    }

    public function testDeletingAnAnnotationThatIsAlreadyGoneIsAConflict(): void
    {
        $id = $this->createAs(self::JANE);
        $this->save(self::JANE, deleted: [$id]);

        self::assertSame(409, $this->rejected(self::JANE, deleted: [$id])->httpStatus());
    }

    public function testUpdatingOrDeletingWithAStaleExpectedModifiedTimestampIsAConflict(): void
    {
        $id = $this->createAs(self::JANE, publish: true);
        $published = $this->publishedPage()['items'][0];
        $currentVersion = $published['modified'] ?? $published['created'];

        // Matching timestamp succeeds.
        $matching = new Changeset(
            $this->manifest,
            updated: [$this->comment($id, 'Fresh edit')],
            expectedModified: [$id => $currentVersion],
        );
        app(ChangesetService::class)->save($matching, $this->castle, $this->user(self::JANE));

        // Stale timestamp fails with 409 Conflict on both update and delete.
        $staleTimestamp = '2020-01-01T00:00:00Z';
        $staleUpdate = new Changeset(
            $this->manifest,
            updated: [$this->comment($id, 'Stale overwrite')],
            expectedModified: [$id => $staleTimestamp],
        );
        self::assertSame(409, $this->rejectedChangeset($staleUpdate, $this->castle, self::JANE)->httpStatus());

        $staleDelete = new Changeset(
            $this->manifest,
            deleted: [$id],
            expectedModified: [$id => $staleTimestamp],
        );
        self::assertSame(409, $this->rejectedChangeset($staleDelete, $this->castle, self::JANE)->httpStatus());
    }

    public function testNewAnnotationsMustHaveADraftId(): void
    {
        self::assertSame(422, $this->rejected(self::JANE, created: [$this->comment(self::BASE . '/iiif/3/item/445580/annotation/77')])->httpStatus());
    }

    public function testOneBadAnnotationMeansNothingIsSaved(): void
    {
        $good = $this->comment(LycheeJson::draft(1));
        $bad = ['stylesheet' => 'x.css'] + $this->comment(LycheeJson::draft(2));

        $rejected = $this->rejected(self::MODERATOR, created: [$good, $bad]);

        self::assertSame('stylesheet', $rejected->errors[0]->path);
        self::assertSame(0, DB::table('annotation')->count());
    }

    // Where an annotation may point

    public function testTheTargetMustBeOneOfThisItemsCanvases(): void
    {
        $elsewhere = LycheeJson::comment(LycheeJson::draft(1), 'https://example.org/another/canvas/1', $this->manifest);
        $otherItem = LycheeJson::comment(LycheeJson::draft(2), $this->canvasUri(1126971), $this->manifest);

        $rejected = $this->rejected(self::JANE, created: [$elsewhere, $otherItem]);
        self::assertSame(422, $rejected->httpStatus());
        // Both are refused, each with at least one error about its target.
        self::assertSame([LycheeJson::draft(1), LycheeJson::draft(2)], array_values(array_unique(array_map(static fn ($e): ?string => $e->id, $rejected->errors))));
        self::assertSame(['target'], array_values(array_unique(array_map(static fn ($e): string => explode('.', $e->path)[0], $rejected->errors))));
    }

    public function testTheTargetMustNotClaimAnotherManifest(): void
    {
        $annotation = LycheeJson::comment(LycheeJson::draft(), $this->canvas, 'https://example.org/another/manifest');

        self::assertSame(422, $this->rejected(self::JANE, created: [$annotation])->httpStatus());
    }

    public function testTheChangesetMustBeForThisItem(): void
    {
        $changeset = new Changeset('https://example.org/other/manifest', created: [$this->comment(LycheeJson::draft())]);

        self::assertSame(422, $this->rejectedChangeset($changeset, $this->castle, self::JANE)->httpStatus());
    }

    public function testOnlyTheFileIdIsStoredNotTheCanvasUri(): void
    {
        $this->save(self::JANE, created: [$this->comment(LycheeJson::draft())]);

        self::assertSame($this->castle->files[0]->fid, (int) DB::table('annotation__field_canvas_key')->value('field_canvas_key_target_id'));
        self::assertSame(0, DB::table('annotation__field_target_uri')->count());
    }

    // The table of contents

    public function testOnlyTheOwnerOrAnAdminMayChangeTheTableOfContentsAndItAppearsInTheManifest(): void
    {
        $structures = [[
            'id' => $this->manifest . '/range/1',
            'type' => 'Range',
            'label' => ['en' => ['Part 1']],
            // Lychee writes a thumbnail on its chapters.
            'thumbnail' => [['id' => 'https://404mike.github.io/iiif-training/images/22.jpg', 'type' => 'Image', 'format' => 'image/jpeg']],
            'items' => [['id' => $this->canvas, 'type' => 'Canvas']],
        ]];

        // A member who may annotate the item, and a moderator, may not change its chapters.
        self::assertSame(403, $this->rejected(self::JANE, structures: $structures)->httpStatus());
        self::assertSame(403, $this->rejected(self::MODERATOR, structures: $structures)->httpStatus());
        // Its owner (Rhys) and an admin may.
        self::assertTrue($this->save(self::RHYS, structures: $structures)->structuresSaved);

        $manifest = json_decode(app(Serializer::class)->serialize(app(ItemManifestBuilder::class)->build($this->castle)), true);
        self::assertSame('Part 1', $manifest['structures'][0]['label']['en'][0]);

        $structures[0]['label'] = ['en' => ['Part one']];
        self::assertTrue($this->save(self::ADMIN, structures: $structures)->structuresSaved);
        $manifest = json_decode(app(Serializer::class)->serialize(app(ItemManifestBuilder::class)->build($this->castle)), true);
        self::assertSame('Part one', $manifest['structures'][0]['label']['en'][0]);
    }

    public function testATableOfContentsCannotPointAtAnotherItemsCanvas(): void
    {
        $structures = [['id' => $this->manifest . '/range/1', 'type' => 'Range', 'label' => ['en' => ['Part 1']], 'items' => [['id' => $this->canvasUri(1126971), 'type' => 'Canvas']]]];

        self::assertSame(422, $this->rejected(self::RHYS, structures: $structures)->httpStatus());
    }

    // AI-written text

    public function testTheAiModelThatWroteTheTextIsStoredOnceForEveryLanguage(): void
    {
        $model = ['type' => 'Software', 'name' => 'Example vision model'];
        $note = $this->bilingualNote(LycheeJson::draft(1), $model, $model);

        $this->save(self::MODERATOR, created: [$note]);

        self::assertSame(['Example vision model'], DB::table('annotation__field_generator')->pluck('field_generator_value')->all());
        $bodies = $this->publishedPage()['items'][0]['body']['items'];
        self::assertSame([$model, $model], array_column($bodies, 'generator'));
    }

    public function testTextWrittenByTwoDifferentModelsIsRefused(): void
    {
        $note = $this->bilingualNote(LycheeJson::draft(1), ['type' => 'Software', 'name' => 'Model A'], ['type' => 'Software', 'name' => 'Model B']);

        self::assertSame(422, $this->rejected(self::MODERATOR, created: [$note])->httpStatus());
    }

    public function testATagCannotSayWhatKindOfThingItIs(): void
    {
        // A "classifying" body, as Lychee's RAMP prototype used to write: there's no field for it.
        $tag = LycheeJson::tag(LycheeJson::draft(1), $this->canvas, $this->manifest, 'Danny Frisby');
        $tag['body'] = [$tag['body'], ['type' => 'TextualBody', 'value' => 'Person', 'purpose' => 'classifying', 'format' => 'text/plain']];

        self::assertSame(422, $this->rejected(self::MODERATOR, created: [$tag])->httpStatus());
    }

    // Helpers

    /**
     * A note in English and Welsh, as Lychee writes it (a Choice), with the model that wrote each.
     *
     * @param array<string, string> $enModel
     * @param array<string, string> $cyModel
     *
     * @return array<string, mixed>
     */
    private function bilingualNote(string $id, array $enModel, array $cyModel): array
    {
        $note = LycheeJson::comment($id, $this->canvas, $this->manifest);
        $note['body'] = ['type' => 'Choice', 'items' => [
            ['type' => 'TextualBody', 'value' => 'A castle by the sea', 'format' => 'text/plain', 'language' => 'en', 'generator' => $enModel],
            ['type' => 'TextualBody', 'value' => 'Castell ger y môr', 'format' => 'text/plain', 'language' => 'cy', 'generator' => $cyModel],
        ]];

        return $note;
    }

    /**
     * @return array<string, mixed>
     */
    private function comment(string $id, string $text = 'A note'): array
    {
        return LycheeJson::comment($id, $this->canvas, $this->manifest, $text);
    }

    /**
     * @return string the new annotation's URI
     */
    private function createAs(int $uid, bool $publish = false): string
    {
        $draft = LycheeJson::draft(random_int(1, 999999));
        $uri = $this->save($uid, created: [$this->comment($draft)])->idMap[$draft];
        if ($publish) {
            $this->publish((int) app(IdStrategy::class)->parseAnnotation($uri)['key']);
        }

        return $uri;
    }

    private function publish(int $id): void
    {
        app(AnnotationStorage::class)->setState($id, ModerationState::Published);
    }

    /**
     * @param list<mixed> $created
     * @param list<mixed> $updated
     * @param list<mixed> $deleted
     * @param list<mixed>|null $structures
     */
    private function save(int $uid, array $created = [], array $updated = [], array $deleted = [], ?array $structures = null): ChangesetResult
    {
        $changeset = new Changeset($this->manifest, $created, $updated, $deleted, $structures !== null, $structures);

        return app(ChangesetService::class)->save($changeset, $this->castle, $this->user($uid));
    }

    /**
     * @param list<mixed> $created
     * @param list<mixed> $updated
     * @param list<mixed> $deleted
     * @param list<mixed>|null $structures
     */
    private function rejected(int $uid, array $created = [], array $updated = [], array $deleted = [], ?array $structures = null): ChangesetRejected
    {
        return $this->rejectedChangeset(new Changeset($this->manifest, $created, $updated, $deleted, $structures !== null, $structures), $this->castle, $uid);
    }

    private function rejectedChangeset(Changeset $changeset, Node $node, int $uid): ChangesetRejected
    {
        try {
            app(ChangesetService::class)->save($changeset, $node, $this->user($uid));
        } catch (ChangesetRejected $rejected) {
            return $rejected;
        }
        self::fail('The changeset was saved');
    }

    /**
     * The castle's public AnnotationPage.
     *
     * @return array<string, mixed>
     */
    private function publishedPage(): array
    {
        return json_decode(app(Serializer::class)->serialize(app(AnnotationPagePublisher::class)->page($this->castle)), true);
    }
}
