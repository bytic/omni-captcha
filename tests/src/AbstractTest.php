<?php

namespace ByTIC\OmniCaptcha\Tests;

use ByTIC\OmniCaptcha\Utility\GoogleRecaptcha;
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
        GoogleRecaptcha::setConfig(null);
        GoogleRecaptcha::setManager(null);
    }
}
