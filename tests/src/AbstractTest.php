<?php

namespace ByTIC\OmniCaptcha\Tests;

use ByTIC\OmniCaptcha\Captcha;
use PHPUnit\Framework\TestCase;

/**
 * Class AbstractTest
 * @package ByTIC\OmniCaptcha\Tests
 */
abstract class AbstractTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Captcha::setManager(null);
    }
}
