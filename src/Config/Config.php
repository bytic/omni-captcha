<?php

namespace ByTIC\OmniCaptcha\Config;

/**
 * Class Config
 * @package ByTIC\OmniCaptcha\Config
 */
class Config
{
    use Traits\AutoInitTrait;
    use Traits\CanInitFromEnviromentTrait;
    use Traits\CanInitFromConfigTrait;
    use Traits\HasParamsTrait;
}