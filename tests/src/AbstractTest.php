<?php

namespace ByTIC\OmniCaptcha\Tests;

use ByTIC\OmniCaptcha\Utility\OmniCaptcha;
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
        OmniCaptcha::setConfig(null);
        OmniCaptcha::setManager(null);
    }
}
