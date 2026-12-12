<?php

namespace ByTIC\GoogleRecaptcha;

use ByTIC\GoogleRecaptcha\Utility\GoogleRecaptcha;
use ByTIC\OmniCaptcha\Captcha;
use Nip\Container\ServiceProviders\Providers\AbstractServiceProvider;

/**
 * Class GoogleRecaptchaProvider
 * @package ByTIC\NewRelic
 */
class GoogleRecaptchaProvider extends AbstractServiceProvider
{
    /**
     * Returns a boolean if checking whether this provider provides a specific
     * service or returns an array of provided services if no argument passed.
     *
     * @return array
     */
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
        $this->getContainer()->share(
            'recaptcha',
            function () {
                return GoogleRecaptcha::getManager();
            }
        );
    }

}