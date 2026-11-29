<?php

declare(strict_types=1);

namespace App\Iiif;

use App\Node\FileStorage;
use Pcw\Iiif\Presentation\Mapping\Resolver\MediaResolver;
use Pcw\Iiif\Presentation\Mapping\Resolver\MediaResult;
use Pcw\Iiif\Presentation\Model\Content\ContentResource;
use Pcw\Iiif\Presentation\Model\Content\Image;
use Pcw\Iiif\Presentation\Model\Content\Sound;
use Pcw\Iiif\Presentation\Model\Content\Text;
use Pcw\Iiif\Presentation\Model\Content\Video;
use Pcw\Iiif\Presentation\Value\LanguageMap;

/**
 * Tells php-iiif's ManifestMapper what each file an item references is:
 *
 * - field_media: an image (width and height), a sound (duration) or a video (all three). Each
 *   becomes one canvas, keyed by its fid: …/canvas/{fid}.
 * - field_cover: the image shown with audio, and before a video plays.
 * - field_transcript: a recording's WebVTT transcript, labelled in its own language. ManifestMapper
 *   adds its language from the reference's langcode.
 *
 * Drupal's media entities would say this; here the type comes from the file's MIME type.
 */
final class NodeMediaResolver implements MediaResolver
{
    public function __construct(private readonly FileStorage $files)
    {
    }

    /**
     * @param array{target_id?: int, width?: ?int, height?: ?int, duration?: ?float, title_en?: ?string, title_cy?: ?string, langcode?: string, label?: string} $reference
     */
    public function resolve(string $field, array $reference): ?MediaResult
    {
        $file = isset($reference['target_id']) ? $this->files->load((int) $reference['target_id']) : null;
        if ($file === null) {
            return null;
        }
        if ($field === 'field_transcript') {
            $transcript = Text::create($file['url'], 'text/vtt');
            if (isset($reference['langcode'], $reference['label'])) {
                $transcript->setLabel([$reference['langcode'] => $reference['label']]);
            }

            return MediaResult::create(key: $file['fid'], content: $transcript);
        }
        $width = $reference['width'] ?? null;
        $height = $reference['height'] ?? null;
        $content = $this->content($file['url'], $file['filemime'], $width, $height, $reference['duration'] ?? null);
        if ($content === null) {
            return null;
        }
        $content->setLabel(LanguageMap::from(['en' => $reference['title_en'] ?? null, 'cy' => $reference['title_cy'] ?? null]));

        return MediaResult::create(
            key: $file['fid'],
            content: $content,
            thumbnail: $content instanceof Image ? Image::withoutDimensions($file['url'], $file['filemime']) : null,
            width: $content instanceof Sound ? null : $width,
            height: $content instanceof Sound ? null : $height,
        );
    }

    /**
     * The file as IIIF content, or null if something it needs (a size or duration) is missing.
     */
    private function content(string $url, string $mime, ?int $width, ?int $height, ?float $duration): ?ContentResource
    {
        return match (true) {
            str_starts_with($mime, 'image/') => $width !== null && $height !== null ? Image::create($url, $mime, $width, $height) : null,
            str_starts_with($mime, 'audio/') => $duration !== null ? Sound::create($url, $mime, $duration) : null,
            // Video files, and HLS streams (application/vnd.apple.mpegurl).
            default => $width !== null && $height !== null && $duration !== null ? Video::create($url, $mime, $width, $height, $duration) : null,
        };
    }
}
