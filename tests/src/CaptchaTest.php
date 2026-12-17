<?php

namespace ByTIC\OmniCaptcha\Tests;

use ByTIC\OmniCaptcha\CaptchaManager;
use ByTIC\OmniCaptcha\Captcha;

/**
 * Class CaptchaTest
 */
class CaptchaTest extends AbstractTest
{

    public function test_initFromEnviroment()
    {
        $dotenv = \Dotenv\Dotenv::createImmutable(TEST_FIXTURE_PATH, '.env.generic');
        $dotenv->load();

        $manager = Captcha::getManager();

        static::assertInstanceOf(CaptchaManager::class, $manager);
        self::assertTrue( $manager->isEnabled());
        self::assertSame('my-key', $manager->getSiteKey());
        self::assertSame('my-secret', $manager->getSecretKey());
    }
}
