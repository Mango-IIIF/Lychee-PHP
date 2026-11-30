<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Annotation\AnnotationStorage;
use App\Annotation\ModerationState;
use Database\Seeders\UserSeeder;
use Tests\LycheeJson;
use Tests\TestCase;

/**
 * The routes, as the browser uses them. (Laravel skips its CSRF check while testing.)
 */
final class HttpTest extends TestCase
{
    private const PRESENTATION_JSON = 'application/ld+json;profile="http://iiif.io/api/presentation/3/context.json"';

    // Public pages

    public function testTheGalleryListsCollectionsAndItems(): void
    {
        // The items first, then the collections.
        $this->get('/')->assertOk()
            ->assertSeeInOrder(['Items', 'Aberystwyth Castle, January 2015', 'Collections', 'The Manx Shearwater Boston experiment, 1952'])
            ->assertSee('Log in');
    }

    public function testAnItemPageShowsTheViewerAndItsDetails(): void
    {
        $this->get('/node/445580')->assertOk()
            ->assertSee('<mango-viewer id="viewer" mode="viewer" manifest-id="' . self::manifestUri(self::CASTLE) . '"', false)
            ->assertSee('Castell Aberystwyth, Ionawr 2015')
            ->assertSee('Gruffydd E. Jones')
            ->assertSee('Log in to annotate');
    }

    public function testTheCallToActionIsOnlyShownToThoseWhoMayAnnotate(): void
    {
        $this->signIn(self::DEMO)->get('/node/445580')->assertSee('Add an annotation');
        $this->signIn(self::DEMO)->get('/node/1398731')->assertDontSee('Add an annotation')->assertSee('Only the owner may annotate');
        $this->signIn(self::JANE)->get('/node/1398731')->assertSee('Add an annotation')->assertSee('Edit');
    }

    public function testBehindAnHttpsProxyTheEditorIsGivenHttpsUrls(): void
    {
        // As on Vercel: TLS ends at the proxy, which forwards plain HTTP with X-Forwarded-Proto.
        // http:// URLs on an https page are blocked as mixed content, so the editor couldn't load
        // the user's pending annotations or save.
        $page = $this->signIn(self::RHYS)
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443'])
            ->get('/node/445580/annotate')->assertOk()->getContent();

        self::assertStringContainsString('https:\/\/localhost\/node\/445580\/annotations', $page);
        self::assertStringContainsString('https:\/\/localhost\/node\/445580\/annotate\/annotations', $page);
        self::assertStringNotContainsString('http:\/\/localhost\/node', $page);
    }

    public function testMangoShowsARecordingInAvModeAndAnImageInViewerMode(): void
    {
        // In av mode the player options sit at the top level of the config, not under "av".
        $recording = static fn (array $av): array => ['theme' => 'light', 'language' => 'en', 'header' => ['showBrand' => false, 'showTitle' => false],
            'layout' => 'stacked', 'panels' => ['chapters' => true, 'metadata' => false], 'showAudioArtwork' => false, ...$av];
        $fixedHeight = 'style="display: block; --mango-viewer-height: min(75vh, 800px);"';

        // Audio: Mango sizes itself to the player and its open tab.
        $this->get('/node/550555')->assertOk()
            ->assertSee('<mango-viewer id="viewer" mode="av" manifest-id="' . self::manifestUri(self::AUDIO) . '"', false)
            ->assertSee('config="' . e(json_encode($recording(['height' => 'auto', 'maxPanelHeight' => '480px']))) . '"', false)
            ->assertSee('style="display: block;"', false)
            ->assertDontSee('mango-av', false);
        // Video and images fill a fixed height.
        $this->get('/node/574604')->assertOk()
            ->assertSee('<mango-viewer id="viewer" mode="av" manifest-id="' . self::manifestUri(self::VIDEO) . '"', false)
            ->assertSee('config="' . e(json_encode($recording([]))) . '"', false)
            ->assertSee($fixedHeight, false);
        $this->get('/node/445580')
            ->assertSee('mode="viewer"', false)
            ->assertSee('config="' . e(json_encode(['theme' => 'light', 'language' => 'en'])) . '"', false)
            ->assertSee($fixedHeight, false);
    }

    public function testACollectionPageShowsItsItems(): void
    {
        $this->get('/node/3100001')->assertOk()
            ->assertSee('manifest-id="' . self::BASE . '/iiif/3/collection/3100001"', false)
            ->assertSee('Draft article regarding the Manx Shearwater Boston Experiment by R M Lockley, 1952');
    }

    public function testAnUnknownNodeIsNotFound(): void
    {
        $this->get('/node/999')->assertNotFound();
    }

    // Logging in

    public function testUsersLogInWithTheirEmailAndPassword(): void
    {
        $this->post('/login', ['email' => 'jane@pcw.wales', 'password' => UserSeeder::PASSWORD])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->user(self::JANE));

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function testAWrongPasswordIsRefused(): void
    {
        $this->from('/login')->post('/login', ['email' => 'jane@pcw.wales', 'password' => 'wrong'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function testTheEditorNeedsALoginAndPermission(): void
    {
        $this->get('/node/445580/annotate')->assertRedirect('/login');
        $this->signIn(self::DEMO)->get('/node/1398731/annotate')->assertForbidden();
        $this->signIn(self::DEMO)->get('/node/445580/edit')->assertForbidden();
    }

    public function testTheAnnotatePageGivesTheEditorItsSourceAndOptions(): void
    {
        $this->signIn(self::DEMO)->get('/node/445580/annotate')->assertOk()
            ->assertSee('<mango-annotation-editor id="editor">', false)
            // The public manifest, and the user's pending annotations as a further source.
            ->assertSee('"manifestUrl":"' . str_replace('/', '\/', self::manifestUri(self::CASTLE)) . '"', false)
            ->assertSee('"sources":["' . str_replace('/', '\/', self::BASE . '/node/445580/annotate/annotations') . '"]', false)
            ->assertDontSee('editorManifestUrl')
            ->assertSee('"permissions":{"edit":"own","delete":"own"}', false)
            ->assertSee('checked by a moderator');
    }

    // Saving

    public function testSavingAChangesetReturnsTheNewUrisAndThatTheyWaitForModeration(): void
    {
        $this->signIn(self::DEMO)
            ->postJson('/node/445580/annotations', ['changeset' => $this->castleChangeset(created: [$this->tag(LycheeJson::draft(), 'castle')])])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('idMap.' . str_replace('.', '\.', LycheeJson::draft()), self::BASE . '/iiif/3/item/445580/annotation/1')
            ->assertJsonPath('summary.pending', 1);
    }

    public function testARejectedChangesetListsEveryProblem(): void
    {
        $this->signIn(self::JANE)->postJson('/node/445580/annotations', ['changeset' => $this->castleChangeset(created: [$this->tag(LycheeJson::draft(), 'castle')])]);

        $this->signIn(self::DEMO)
            ->postJson('/node/445580/annotations', ['changeset' => $this->castleChangeset(updated: [$this->tag(self::BASE . '/iiif/3/item/445580/annotation/1', 'hijacked')])])
            ->assertForbidden()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('errors.0.kind', 'forbidden')
            ->assertJsonPath('errors.0.scope', 'updated');
    }

    public function testTheOwnersNodeFormSavesTheRevisionAndAnnotationsThenRedirects(): void
    {
        $response = $this->signIn(self::RHYS)->post('/node/445580/edit', [
            'title_en' => 'Aberystwyth Castle in the snow',
            'title_cy' => 'Castell Aberystwyth yn yr eira',
            'allow_annotations' => '0',
            'revision_log' => 'Tagged it',
            'changeset_json' => json_encode($this->castleChangeset(created: [$this->tag(LycheeJson::draft(), 'castle')])),
        ]);

        $response->assertStatus(303)->assertRedirect('/submissions/1');
        $this->get('/submissions/1')->assertOk()->assertSee('Aberystwyth Castle in the snow')->assertSee('Tagged it')->assertSee('waits for a moderator');
        self::assertFalse($this->node(self::CASTLE)->allowsAnnotations);
    }

    public function testOthersCannotUseTheNodeForm(): void
    {
        $this->signIn(self::DEMO)->post('/node/445580/edit', ['title_en' => 'Mine now', 'changeset_json' => json_encode($this->castleChangeset())])->assertForbidden();
    }

    public function testARejectedNodeFormChangesNothing(): void
    {
        $submitted = $this->castleChangeset(deleted: ['https://example.org/not-ours']);
        $this->signIn(self::RHYS)->post('/node/445580/edit', [
            'title_en' => 'Should not stick',
            'changeset_json' => json_encode($submitted),
        ])->assertStatus(422)->assertSee('Changes not saved');

        $this->get('/')->assertSee('Aberystwyth Castle, January 2015')->assertDontSee('Should not stick');

        // Returning to the edit form restores the uncommitted title and changeset.
        $this->signIn(self::RHYS)->get('/node/445580/edit')->assertOk()
            ->assertSee('Should not stick')
            ->assertSee('"initialChangeset":', false);
    }

    public function testSubmissionsAreOnlyShownToTheirAuthorAndModerators(): void
    {
        $this->signIn(self::DEMO)->postJson('/node/445580/annotations', ['changeset' => $this->castleChangeset(created: [$this->tag(LycheeJson::draft(), 'castle')])]);

        $this->get('/submissions/1')->assertOk();
        $this->signIn(self::SIAN)->get('/submissions/1')->assertForbidden();
        $this->signIn(self::MODERATOR)->get('/submissions/1')->assertOk();
    }

    // The public IIIF URLs

    public function testTheIiifUrlsAreReadableFromAnyOriginAndOnlyShowPublishedAnnotations(): void
    {
        $this->signIn(self::DEMO)->postJson('/node/445580/annotations', ['changeset' => $this->castleChangeset(created: [$this->tag(LycheeJson::draft(), 'castle')])]);

        $this->get('/iiif/3/item/445580/manifest')->assertOk()
            ->assertHeader('Content-Type', self::PRESENTATION_JSON)
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertJsonPath('id', self::manifestUri(self::CASTLE));
        $this->getJson('/iiif/3/item/445580/annotations')->assertOk()->assertJsonCount(0, 'items');
        $this->get('/iiif/3/item/445580/annotation/1')->assertNotFound();

        app(AnnotationStorage::class)->setState(1, ModerationState::Published);
        $this->getJson('/iiif/3/item/445580/annotations')
            ->assertJsonPath('items.0.creator.name', 'Demo User One')
            // A string, as the IIIF validator and Cookbook expect (php-iiif used to write ["en"]).
            ->assertJsonPath('items.0.body.language', 'en');
        $this->getJson('/iiif/3/item/445580/annotation/1')->assertOk()->assertJsonPath('body.value', 'castle');
    }

    public function testSearchFindsPublishedAnnotationsOnThisItemOnly(): void
    {
        $this->signIn(self::MODERATOR)->postJson('/node/445580/annotations', ['changeset' => $this->castleChangeset(created: [$this->tag(LycheeJson::draft(1), 'Gorsedd stones')])]);
        $this->signIn(self::DEMO)->postJson('/node/445580/annotations', ['changeset' => $this->castleChangeset(created: [$this->tag(LycheeJson::draft(2), 'Gorsedd circle')])]);

        $this->get('/iiif/3/item/445580/search?q=gorsedd')->assertOk()
            ->assertHeader('Content-Type', 'application/ld+json;profile="http://iiif.io/api/search/2/context.json"')
            ->assertJsonPath('@context', 'http://iiif.io/api/search/2/context.json')
            ->assertJsonPath('partOf.total', 1)
            ->assertJsonPath('items.0.body.value', 'Gorsedd stones')
            ->assertJsonPath('annotations.0.items.0.target.selector.0.exact', 'Gorsedd');
        $this->getJson('/iiif/3/item/1126971/search?q=gorsedd')->assertJsonPath('partOf.total', 0);
    }

    public function testCollectionsHaveTheirOwnUrl(): void
    {
        $this->getJson('/iiif/3/collection/3100001')->assertOk()
            ->assertJsonPath('type', 'Collection')
            ->assertJsonPath('items.0.id', self::manifestUri(3026546));
        $this->get('/iiif/3/collection/445580')->assertNotFound();
        $this->get('/iiif/3/item/3100001/manifest')->assertNotFound();
    }

    // What the editor loads

    public function testPendingAnnotationsAreOnlySeenByTheirCreatorTheItemsOwnerAndModerators(): void
    {
        $this->signIn(self::DEMO)->postJson('/node/445580/annotations', ['changeset' => $this->castleChangeset(created: [$this->tag(LycheeJson::draft(1), 'mine')])]);
        $this->signIn(self::SIAN)->postJson('/node/445580/annotations', ['changeset' => $this->castleChangeset(created: [$this->tag(LycheeJson::draft(2), 'hers')])]);

        // Each creator sees their own, not the other's, marked as waiting for a moderator. The page
        // is private: no CORS, and there is no private copy of the manifest any more.
        $this->signIn(self::DEMO)->getJson('/node/445580/annotate/annotations')->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin')
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.body.value', 'mine')
            ->assertJsonPath('items.0.schema:creativeWorkStatus', 'Draft');
        $this->get('/node/445580/annotate/manifest')->assertNotFound();
        // The public page has neither, and no status.
        $this->getJson('/iiif/3/item/445580/annotations')->assertJsonCount(0, 'items');
        $this->signIn(self::SIAN)->getJson('/node/445580/annotate/annotations')->assertJsonCount(1, 'items')->assertJsonPath('items.0.body.value', 'hers');
        // Another editor sees neither.
        $this->signIn(self::JANE)->getJson('/node/445580/annotate/annotations')->assertJsonCount(0, 'items');
        // The item's owner and moderators see both.
        $this->signIn(self::RHYS)->getJson('/node/445580/annotate/annotations')->assertJsonCount(2, 'items');
        $this->signIn(self::MODERATOR)->getJson('/node/445580/annotate/annotations')->assertJsonCount(2, 'items');
    }

    // Moderation

    public function testModeratorsPublishAndRejectPendingAnnotations(): void
    {
        $this->signIn(self::DEMO)->postJson('/node/445580/annotations', ['changeset' => $this->castleChangeset(created: [
            $this->tag(LycheeJson::draft(1), 'castle'),
            $this->tag(LycheeJson::draft(2), 'spam'),
        ])]);
        $this->get('/admin/moderation')->assertForbidden();

        $this->signIn(self::MODERATOR)->get('/admin/moderation')->assertOk()->assertSee('castle')->assertSee('spam');
        $this->post('/admin/moderation/1', ['decision' => 'publish'])->assertRedirect('/admin/moderation');
        $this->post('/admin/moderation/2', ['decision' => 'reject']);

        $this->getJson('/iiif/3/item/445580/annotations')->assertJsonCount(1, 'items')->assertJsonPath('items.0.body.value', 'castle')
            // Published: no moderation state.
            ->assertJsonMissingPath('items.0.schema:creativeWorkStatus');
        $this->get('/admin/moderation')->assertSee('Nothing is waiting');
    }

    // Helpers

    /**
     * @param list<mixed> $created
     * @param list<mixed> $updated
     * @param list<mixed> $deleted
     *
     * @return array<string, mixed>
     */
    private function castleChangeset(array $created = [], array $updated = [], array $deleted = []): array
    {
        return LycheeJson::changeset(self::manifestUri(self::CASTLE), $created, $updated, $deleted);
    }

    /**
     * @return array<string, mixed>
     */
    private function tag(string $id, string $text): array
    {
        return LycheeJson::tag($id, $this->canvasUri(self::CASTLE), self::manifestUri(self::CASTLE), $text);
    }
}
