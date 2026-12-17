<?php

namespace ByTIC\OmniCaptcha;

use ByTIC\OmniCaptcha\Utility\Captcha;
use Nip\Container\ServiceProviders\Providers\AbstractServiceProvider;

class OmniRecaptchaProvider extends AbstractServiceProvider
{
    public const NAME = 'omni-captcha';

    public function provides()
    {
        return ['recaptcha', 'captcha'];
    }

    public function register()
    {
        $manager = function () {
            return Captcha::getManager();
        };
        $this->getContainer()->share('captcha', $manager);
        $this->getContainer()->share('recaptcha', $manager);
    }
}
