<?php

namespace ByTIC\OmniCaptcha\Adapters\GoogleRecaptcha;

use ByTIC\OmniCaptcha\Adapters\SiteVerifyAdapter;
use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestMethod;

class RecaptchaAdapter extends SiteVerifyAdapter
{
    public function __construct(string $secret, ?string $action = null, ?float $minimumScore = null, ?RequestMethod $transport = null, ?ReCaptcha $client = null)
    {
        parent::__construct($secret, false, $action, $minimumScore, $transport, $client);
    }
}
