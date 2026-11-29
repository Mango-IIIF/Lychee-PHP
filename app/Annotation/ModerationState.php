<?php

declare(strict_types=1);

namespace App\Annotation;

/**
 * Where an annotation is in moderation. (Drupal: a content_moderation workflow's states.)
 *
 * New and edited annotations wait as Pending until a moderator publishes or rejects them, unless
 * a moderator or admin made the change. Only Published annotations are public.
 */
enum ModerationState: string
{
    case Pending = 'pending';
    case Published = 'published';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for moderation',
            self::Published => 'Published',
            self::Rejected => 'Rejected',
        };
    }
}
