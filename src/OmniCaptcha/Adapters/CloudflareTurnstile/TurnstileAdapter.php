<?php

namespace ByTIC\OmniCaptcha\Adapters\CloudflareTurnstile;

use ByTIC\OmniCaptcha\Adapters\SiteVerifyAdapter;
use ReCaptcha\RequestMethod;

class TurnstileAdapter extends SiteVerifyAdapter
{
    public function __construct(string $secret, ?RequestMethod $transport = null)
    {
        parent::__construct($secret, true, null, null, $transport);
    }
}
