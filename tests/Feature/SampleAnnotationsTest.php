<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Account\Account;
use App\Annotation\AnnotationStorage;
use App\Annotation\ModerationState;
use Database\Seeders\AnnotationSeeder;
use Tests\LycheeJson;
use Tests\TestCase;

/**
 * The sample annotations in manifests/annotations/, which site:install adds after the items.
 */
final class SampleAnnotationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AnnotationSeeder::class);
    }

    public function testEveryFileIsSavedAndPublishedUnlessItSaysPending(): void
    {
        $files = glob(base_path('manifests/annotations/*.json')) ?: [];
        self::assertNotEmpty($files);

        foreach ($files as $file) {
            $published = 0;
            foreach (json_decode((string) file_get_contents($file), true) as $group) {
                $published += ($group['state'] ?? 'published') === 'published' ? count($group['annotations']) : 0;
            }
            $nid = basename($file, '.json');
            $this->getJson("/iiif/3/item/$nid/annotations")->assertOk()->assertJsonCount($published, 'items');
        }
        self::assertCount(3, app(AnnotationStorage::class)->loadByState(ModerationState::Pending));
    }

    public function testTheyAreMovedOntoTheSitesOwnCanvases(): void
    {
        $items = $this->getJson('/iiif/3/item/445580/annotations')->json('items');

        self::assertSame($this->canvasUri(self::CASTLE), $items[0]['target']['source']['id']);
        // A link to another item points at that item's page on this site.
        $link = collect($this->getJson('/iiif/3/item/3026546/annotations')->json('items'))->firstWhere('motivation', 'linking');
        self::assertSame('http://localhost:8080/node/3026556', $link['body'][1]['source']['id']);
    }

    public function testAiSuggestedAnnotationsOnARecordingKeepTheirGeneratorClassificationAndTimeRange(): void
    {
        $tag = collect($this->getJson('/iiif/3/item/574604/annotations')->json('items'))
            ->firstWhere(fn (array $a): bool => ($a['body'][0]['value'] ?? null) === 'British Army');

        self::assertSame(['type' => 'Software', 'name' => 'RAMP prototype: machine-generated draft, unreviewed'], $tag['generator']);
        self::assertSame(['tagging', 'classifying'], [$tag['body'][0]['purpose'], $tag['body'][1]['purpose']]);
        self::assertSame('Concept', $tag['body'][1]['value']);
        self::assertSame(['id' => 'https://www.wikidata.org/wiki/Q222595', 'type' => 'Text', 'format' => 'text/html'], $tag['body'][2]['source']);
        self::assertSame($this->canvasUri(self::VIDEO), $tag['target']['source']['id']);
        self::assertSame('t=54.04,115.34', $tag['target']['selector']['value']);
        // Credited to the user the sample names (user 1203 in Lychee's demo data).
        self::assertSame('Rhys Evans', $tag['creator']['name']);
    }

    public function testTheyKeepTheirAuthorsAndShapes(): void
    {
        $items = $this->getJson('/iiif/3/item/445580/annotations')->json('items');

        self::assertSame(['Jane Jones', 'Rhys Evans', 'Siân Morgan'], array_column(array_column($items, 'creator'), 'name'));
        self::assertSame(Account::uriOf(self::JANE), $items[0]['creator']['id']);
        self::assertStringStartsWith('<svg><polygon', $items[1]['target']['selector']['value']);
    }

    public function testTheirAuthorsAndTheItemsOwnerCanEditThemAndOthersCannot(): void
    {
        $janes = $this->getJson('/iiif/3/item/445580/annotations')->json('items.0');
        $changeset = fn (string $text): array => LycheeJson::changeset(self::manifestUri(self::CASTLE), updated: [
            ['body' => ['type' => 'TextualBody', 'value' => $text, 'format' => 'text/plain', 'language' => 'en']] + $janes,
        ]);

        $this->signIn(self::SIAN)->postJson('/node/445580/annotations', ['changeset' => $changeset('Not mine')])->assertForbidden();
        $this->signIn(self::JANE)->postJson('/node/445580/annotations', ['changeset' => $changeset('Mine')])->assertOk();
        $this->signIn(self::RHYS)->postJson('/node/445580/annotations', ['changeset' => $changeset('On my item')])->assertOk();
    }

    public function testInstallingAgainDoesNotDuplicateThem(): void
    {
        $this->seed(AnnotationSeeder::class);

        $this->getJson('/iiif/3/item/445580/annotations')->assertJsonCount(3, 'items');
    }
}
