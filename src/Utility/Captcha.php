<?php

declare(strict_types=1);

namespace ByTIC\OmniCaptcha\Utility;

use ByTIC\OmniCaptcha\CaptchaManager;

/** @mixin CaptchaManager */
class Captcha
{
    private static ?CaptchaManager $manager = null;

    public static function getManager(): CaptchaManager
    {
        if (self::$manager === null) {
            self::$manager = CaptchaManager::fromEnvironment();
        }
        return self::$manager;
    }

    public static function setManager(?CaptchaManager $manager): void
    {
        self::$manager = $manager;
    }

    public static function __callStatic($name, $arguments)
    {
        return self::getManager()->$name(...$arguments);
    }
}
