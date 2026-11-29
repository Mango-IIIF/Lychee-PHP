<?php

declare(strict_types=1);

namespace App\Node;

use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Files in file_managed. (Drupal: the file entity, File::load(), file_create_url().)
 *
 * A file's uri is either a URL (images and recordings hosted elsewhere) or public://path for a
 * file stored on this site, in Laravel's "public" disk (storage/app/public, served at /storage).
 */
final class FileStorage
{
    private const PUBLIC_SCHEME = 'public://';

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Filesystems $filesystems,
    ) {
    }

    /**
     * @return array{fid: int, uri: string, url: string, filemime: string}|null
     */
    public function load(int $fid): ?array
    {
        $row = $this->db->table('file_managed')->where('fid', $fid)->first(['fid', 'uri', 'filemime']);

        return $row === null ? null : [
            'fid' => (int) $row->fid,
            'uri' => (string) $row->uri,
            'url' => $this->url((string) $row->uri),
            'filemime' => (string) $row->filemime,
        ];
    }

    /**
     * A file_managed row for a file that already exists at $uri.
     *
     * @return int its fid
     */
    public function create(string $uri, string $mime, int $ownerUid): int
    {
        return (int) $this->db->table('file_managed')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'uid' => $ownerUid,
            'filename' => basename((string) (parse_url($uri, PHP_URL_PATH) ?: $uri)),
            'uri' => $uri,
            'filemime' => $mime,
            'created' => now()->getTimestamp(),
        ], 'fid');
    }

    /**
     * Copies a local file onto the public disk.
     *
     * @return string its uri, public://$path
     */
    public function storePublic(string $sourcePath, string $path): string
    {
        $this->filesystems->disk('public')->put($path, (string) file_get_contents($sourcePath));

        return self::PUBLIC_SCHEME . $path;
    }

    /**
     * The URL a browser loads the file from.
     */
    public function url(string $uri): string
    {
        return str_starts_with($uri, self::PUBLIC_SCHEME)
            ? $this->filesystems->disk('public')->url(substr($uri, strlen(self::PUBLIC_SCHEME)))
            : $uri;
    }
}
