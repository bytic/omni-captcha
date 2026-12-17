<?php

namespace ByTIC\OmniCaptcha;

use Nip\Container\ServiceProviders\Providers\AbstractServiceProvider;

class OmniRecaptchaProvider extends AbstractServiceProvider
{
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
