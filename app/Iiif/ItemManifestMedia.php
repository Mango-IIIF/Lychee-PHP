<?php

declare(strict_types=1);

namespace App\Iiif;

use App\Node\Node;
use App\Node\NodeFile;
use Pcw\Iiif\Presentation\Exception\MappingException;
use Pcw\Iiif\Presentation\Mapping\PublishingIdStrategy;
use Pcw\Iiif\Presentation\Model\Canvas;
use Pcw\Iiif\Presentation\Model\Content\Image;
use Pcw\Iiif\Presentation\Model\Content\Sound;
use Pcw\Iiif\Presentation\Model\Content\Text;
use Pcw\Iiif\Presentation\Model\Content\UnsizedImage;
use Pcw\Iiif\Presentation\Model\Content\Video;
use Pcw\Iiif\Presentation\Model\Manifest;
use Pcw\Iiif\Presentation\Value\LanguageMap;

/**
 * Builds canvases and transcript annotations from the item's files.
 */
final class ItemManifestMedia
{
    public function __construct(private readonly PublishingIdStrategy $ids) {}

    public function cover(Node $node): ?Image
    {
        if ($node->cover === null) {
            return null;
        }

        $cover = $this->content($node->cover);
        if ($cover !== null && ! $cover instanceof Image) {
            throw new MappingException('field_cover did not resolve to an image');
        }

        return $cover;
    }

    public function addCanvases(Manifest $manifest, Node $node, ?Image $cover): void
    {
        foreach ($node->files as $file) {
            $content = $this->content($file);
            if ($content === null) {
                continue;
            }

            $id = $this->ids->canvas($node->nid, $file->fid);
            if ($manifest->canvas($id) !== null) {
                throw new MappingException("Duplicate Canvas ID: $id");
            }

            $canvas = Canvas::forContent($id, $content);
            if ($content->getLabel() !== null) {
                $canvas->setLabel($content->getLabel());
            }

            if ($content instanceof Image) {
                $canvas->addThumbnail(Image::withoutDimensions($file->url, $file->mime));
            }
            if ($cover !== null) {
                $this->applyCover($canvas, $content, $cover);
            }
            $manifest->addItem($canvas);
        }

        if ($manifest->getItems() === []) {
            throw new MappingException(sprintf('Item "%s" has no mappable canvases', $node->nid));
        }
    }

    public function firstCanvasThumbnail(Node $node): ?UnsizedImage
    {
        foreach ($node->files as $file) {
            $content = $this->content($file);
            if ($content === null) {
                continue;
            }

            return $content instanceof Image ? Image::withoutDimensions($file->url, $file->mime) : null;
        }

        return null;
    }

    public function addTranscripts(Manifest $manifest, Node $node): void
    {
        if ($node->transcripts === []) {
            return;
        }

        // The first audio or video canvas carries the transcripts and downloads.
        foreach ($manifest->getItems() as $canvas) {
            if ($canvas->getDuration() !== null) {
                $this->addCanvasTranscripts($canvas, $node);

                return;
            }
        }
    }

    private function addCanvasTranscripts(Canvas $canvas, Node $node): void
    {
        $files = [];
        foreach ($node->transcripts as $transcript) {
            $file = Text::create($transcript->url, 'text/vtt');
            $file->setLabel([$transcript->langcode => $transcript->label]);
            if ($transcript->langcode !== LanguageMap::NONE) {
                $file->addLanguage($transcript->langcode);
            }
            $files[] = $file;

            $canvas->addRendering(
                $transcript->url,
                $file->getLabel() ?? $transcript->url,
                'text/vtt',
                'Text',
                $file->getLanguages()[0] ?? null,
            );
        }
        $canvas->addTranscript($files);
    }

    private function applyCover(Canvas $canvas, Image|Sound|Video $content, Image $cover): void
    {
        if ($content instanceof Sound) {
            $canvas->setAccompanyingImage($cover);
        }
        if ($content instanceof Sound || $content instanceof Video) {
            $canvas->setPlaceholderImage($cover);
        }
    }

    /**
     * The file as IIIF content, or null if something it needs (a size or duration) is missing.
     */
    private function content(NodeFile $file): Image|Sound|Video|null
    {
        $width = $file->width;
        $height = $file->height;
        $duration = $file->duration;
        $content = match (true) {
            $file->isImage() => $width !== null && $height !== null ? Image::create($file->url, $file->mime, $width, $height) : null,
            str_starts_with($file->mime, 'audio/') => $duration !== null ? Sound::create($file->url, $file->mime, $duration) : null,
            // Video files, and HLS streams (application/vnd.apple.mpegurl).
            default => $width !== null && $height !== null && $duration !== null ? Video::create($file->url, $file->mime, $width, $height, $duration) : null,
        };
        $content?->setLabel(LanguageMap::from($file->label));

        return $content;
    }
}
