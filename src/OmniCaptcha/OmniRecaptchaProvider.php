<?php

namespace ByTIC\OmniCaptcha;

use ByTIC\GoogleRecaptcha\Utility\GoogleRecaptcha;
use Nip\Container\ServiceProviders\Providers\AbstractServiceProvider;

class OmniRecaptchaProvider extends AbstractServiceProvider
{
    public function provides()
    {
        return ['recaptcha', 'captcha'];
    }

    public function register()
    {
        $this->registerAgent();
        $this->getContainer()->share('captcha', function () {
            return Captcha::getManager();
        });
    }

    protected function registerAgent()
    {
        $this->getContainer()->share('recaptcha', function () {
            return GoogleRecaptcha::getManager();
        });
    }
}
