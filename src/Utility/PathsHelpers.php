<?php

declare(strict_types=1);

namespace ByTIC\OmniCaptcha\Utility;

/**
 *
 */
class PathsHelpers
{
    public static function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function config(string $path = ''): string
    {
        $directory = static::basePath() . DIRECTORY_SEPARATOR . 'config';
        return $path === '' ? $directory : $directory . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
    }
}
