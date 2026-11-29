<?php

declare(strict_types=1);

namespace App\Changeset;

/**
 * Why part of a changeset was refused. It decides the HTTP status of the whole response.
 */
enum ErrorKind: string
{
    /** The JSON can't be stored as sent (422). */
    case Invalid = 'invalid';
    /** The stored data has changed since the editor loaded it, e.g. an annotation was deleted (409). */
    case Conflict = 'conflict';
    /** The user is not allowed to do this (403). */
    case Forbidden = 'forbidden';

    public function httpStatus(): int
    {
        return match ($this) {
            self::Invalid => 422,
            self::Conflict => 409,
            self::Forbidden => 403,
        };
    }
}
