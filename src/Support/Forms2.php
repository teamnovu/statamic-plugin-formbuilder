<?php

namespace Teamnovu\Formbuilder\Support;

/**
 * Detects Statamic's Forms 2 (Statamic 6.44+), where emails became connections,
 * form fields moved into the form file and submissions run through SubmitForm.
 *
 * Classes that extend Forms 2 classes live in src/Forms2 and must only be
 * referenced when this returns true; they cannot be loaded on older versions.
 */
class Forms2
{
    private static ?bool $enabled = null;

    public static function enabled(): bool
    {
        return self::$enabled ??= class_exists(\Statamic\Forms\Connectors\Connector::class);
    }
}
