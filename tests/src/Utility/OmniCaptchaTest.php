<?php

namespace ByTIC\OmniCaptcha\Tests\Utility;

use ByTIC\OmniCaptcha\CaptchaManager;
use ByTIC\OmniCaptcha\Tests\AbstractTest;
use ByTIC\OmniCaptcha\Utility\OmniCaptcha;

/**
 * Class OmniCaptchaTest
 * @package ByTIC\NewRelic\Tests\Utility
 */
class OmniCaptchaTest extends AbstractTest
{

    public function test_initFromEnviroment()
    {
        $dotenv = \Dotenv\Dotenv::createImmutable(TEST_FIXTURE_PATH, '.env.generic');
        $dotenv->load();

        $manager = OmniCaptcha::getManager();

        static::assertInstanceOf(CaptchaManager::class, $manager);
        self::assertTrue( $manager->isEnabled());
        self::assertSame('my-key', $manager->getSiteKey());
        self::assertSame('my-secret', $manager->getSecretKey());
    }
}
