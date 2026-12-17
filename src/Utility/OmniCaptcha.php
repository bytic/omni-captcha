<?php

namespace ByTIC\OmniCaptcha\Utility;

use ByTIC\OmniCaptcha\Captcha;
use ByTIC\OmniCaptcha\CaptchaManager;
use ByTIC\OmniCaptcha\Config\Config;

class OmniCaptcha
{
    /**
     * @var null|CaptchaManager
     */
    protected static $manager = null;

    protected static $config = null;

    /**
     * @param $method
     * @param $arguments
     * @return mixed
     */
    public static function __callStatic($method, $arguments)
    {
        return call_user_func_array([static::getManager(), $method], $arguments);
    }

    /**
     * @return CaptchaManager
     */
    public static function getManager()
    {
        if (self::$manager === null) {
            static::initManager();
        }

        return self::$manager;
    }

    protected static function initManager()
    {
        if (self::$config === null && CaptchaManager::isConfigured()) {
            self::setManager(Captcha::getManager());
            return;
        }

        $config = static::getConfig();
        self::setManager(new CaptchaManager([
            'provider' => 'recaptcha',
            'enabled' => $config->isEnabled(),
            'providers' => [
                'recaptcha' => [
                    'site_key' => $config->getSiteKey(),
                    'secret_key' => $config->getSecretKey(),
                ],
            ],
        ]));
    }

    /**
     * @param CaptchaManager $manager
     */
    public static function setManager($manager)
    {
        self::$manager = $manager;
    }

    /**
     * @return Config
     */
    protected static function getConfig()
    {
        if (self::$config === null) {
            self::$config = Config::autoInit();
        }

        return self::$config;
    }

    /**
     * @param $config
     */
    public static function setConfig($config)
    {
        self::$config = $config;
    }
}
