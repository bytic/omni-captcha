<?php

declare(strict_types=1);

namespace ByTIC\OmniCaptcha\Utility;

use ByTIC\OmniCaptcha\CaptchaManager;
use ByTIC\OmniCaptcha\OmniRecaptchaProvider;
use ByTIC\PackageBase\Utility\PackageConfig as BasePackageConfig;
use Nip\Utility\Arr;

class PackageConfig extends BasePackageConfig
{
    protected $name = OmniRecaptchaProvider::NAME;

    public static function configPath(): string
    {
        return PathsHelpers::config('/omni-captcha.php');
    }

    public static function provider(): string
    {
        return static::instance()->get('provider', 'recaptcha');
    }

    public static function providerOptions(?string $provider = null): array
    {
        return static::instance()->get('providers.' . ($provider ?? static::provider()), []);
    }

    // Resolve each lookup against the same environment and legacy settings as the manager.
    public function get(string $type, $default = null)
    {
        return Arr::get(CaptchaManager::resolveConfig(), $type, $default);
    }

    public static function defaults(): array
    {
        return require self::configPath();
    }
}
