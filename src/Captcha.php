<?php

namespace ByTIC\OmniCaptcha;

class Captcha
{
    private static $manager;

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
