<?php

declare(strict_types=1);

namespace App\Submission;

use App\Account\Account;
use App\Changeset\ChangesetResult;
use App\Node\Node;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * Keeps a copy of every accepted changeset in annotation_changeset_log, so the submission page can
 * show exactly what was sent and what the site stored. A debugging aid for the POC.
 */
final class SubmissionLog
{
    private const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
    private const JSON_COLUMNS = ['summary', 'id_map', 'operations', 'changeset', 'published_page'];

    public function __construct(private readonly ConnectionInterface $db)
    {
    }

    /**
     * @param array<mixed> $changeset exactly what the editor sent
     * @param array<string, mixed> $publishedPage the item's AnnotationPage after saving
     * @param int|null $vid the node revision saved with it (node edit form only)
     *
     * @return int the submission's id
     */
    public function add(string $mode, Node $node, Account $account, array $changeset, ChangesetResult $result, array $publishedPage, ?int $vid = null): int
    {
        return (int) $this->db->table('annotation_changeset_log')->insertGetId([
            'nid' => $node->nid,
            'uid' => $account->uid,
            'submit_mode' => $mode,
            'vid' => $vid,
            'created' => now()->getTimestamp(),
            'summary' => json_encode($result->summary(), self::JSON),
            'id_map' => json_encode($result->idMap, self::JSON),
            'operations' => json_encode($result->operations, self::JSON),
            'changeset' => json_encode($changeset, self::JSON),
            'published_page' => json_encode($publishedPage, self::JSON),
        ]);
    }

    /**
     * @return array<string, mixed>|null the submission with its node title, user name and revision log
     */
    public function find(int $id): ?array
    {
        $row = $this->query()->where('l.id', $id)->first();

        return $row === null ? null : self::decode($row);
    }

    /**
     * @param int|null $uid only this user's; null for everyone's
     *
     * @return list<array<string, mixed>> newest first
     */
    public function recent(int $limit = 10, ?int $uid = null): array
    {
        return $this->query()
            ->when($uid !== null, static fn (Builder $query) => $query->where('l.uid', $uid))
            ->orderByDesc('l.id')
            ->limit($limit)
            ->get()
            ->map(self::decode(...))
            ->all();
    }

    /**
     * Each submission with its node's (English) title, the user's name and any revision log message.
     */
    private function query(): Builder
    {
        return $this->db->table('annotation_changeset_log as l')
            ->join('node_field_data as n', static fn ($join) => $join->on('n.nid', '=', 'l.nid')->where('n.default_langcode', 1))
            ->join('users_field_data as u', 'u.uid', '=', 'l.uid')
            ->leftJoin('node_revision as r', 'r.vid', '=', 'l.vid')
            ->select(['l.*', 'n.title', 'u.name as user_name', 'r.revision_log']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(object $row): array
    {
        $row = (array) $row;
        foreach (self::JSON_COLUMNS as $column) {
            $row[$column] = json_decode((string) $row[$column], true, flags: JSON_THROW_ON_ERROR);
        }
        $row['created'] = gmdate('Y-m-d H:i:s', (int) $row['created']) . ' UTC';

        return $row;
    }
}
