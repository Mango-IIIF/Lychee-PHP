<?php

declare(strict_types=1);

namespace Tests;

use App\Account\Account;
use App\Account\AccountRepository;
use App\Node\Node;
use App\Node\NodeRepository;
use Database\Seeders\NodeSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Pcw\Iiif\Presentation\Mapping\IdStrategy;

/**
 * A freshly installed site for each test, in an in-memory SQLite database (phpunit.xml):
 * migrated, with the users, items and collections but not the sample annotations, so each test
 * starts from items with none. (SampleAnnotationsTest adds them.)
 */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected const BASE = 'http://localhost:8080';

    // Users from database/seeders/UserSeeder.php, and what they own (NodeSeeder).
    protected const ADMIN = 1;
    protected const MODERATOR = 99;
    /** Owns the castle (445580), which anyone may annotate. */
    protected const RHYS = 1203;
    protected const SIAN = 2981;
    /** Owns the family pictures (1398731, 1398736), which only she may annotate. */
    protected const JANE = 4567;
    /** Owns nothing. */
    protected const DEMO = 5001;

    protected const CASTLE = 445580;
    protected const FAMILY = 1398731;
    /** Margaret Young's interview (audio) and Danny Frisby's (video), owned by the admin. */
    protected const AUDIO = 550555;
    protected const VIDEO = 574604;
    protected const COLLECTION = 3100001;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([UserSeeder::class, NodeSeeder::class]);
    }

    protected function user(int $uid): Account
    {
        return app(AccountRepository::class)->load($uid) ?? throw new \LogicException("No user $uid");
    }

    protected function node(int $nid): Node
    {
        return app(NodeRepository::class)->load($nid) ?? throw new \LogicException("No node $nid");
    }

    protected static function manifestUri(int $nid): string
    {
        return self::BASE . "/iiif/3/item/$nid/manifest";
    }

    /**
     * The URI of one of an item's canvases: …/canvas/{fid}.
     */
    protected function canvasUri(int $nid, int $index = 0): string
    {
        return app(IdStrategy::class)->canvas($nid, $this->node($nid)->files[$index]->fid);
    }

    /**
     * Logs in as a user for the next requests.
     */
    protected function signIn(int $uid): static
    {
        return $this->actingAs($this->user($uid));
    }
}
