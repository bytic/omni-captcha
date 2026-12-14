<?php

namespace ByTIC\OmniCaptcha\Config;

/**
 * Interface ConfigEnv
 * @package ByTIC\OmniCaptcha\Config
 */
interface ConfigEnv
{
    const ENABLED = 'GOOGLE_RECAPTCHA_ENABLED';

    const SITE_KEY = 'GOOGLE_RECAPTCHA_SITE_KEY';

    const SECRET_KEY = 'GOOGLE_RECAPTCHA_SECRET_KEY';
}