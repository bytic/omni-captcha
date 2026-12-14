<?php

namespace ByTIC\OmniCaptcha\Adapters\GoogleRecaptcha;

use ByTIC\OmniCaptcha\Adapters\SiteVerifyAdapter;
use ByTIC\OmniCaptcha\Adapters\AdapterInterface;
use ByTIC\OmniCaptcha\Adapters\GoogleWidget;
use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestMethod;

class RecaptchaAdapter extends SiteVerifyAdapter implements AdapterInterface
{
    private $siteKey;
    private $action;

    public function __construct(?string $secret, ?string $action = null, ?float $minimumScore = null, ?RequestMethod $transport = null, ?string $siteKey = null, ?ReCaptcha $client = null, ?callable $clientFactory = null)
    {
        parent::__construct($secret, false, $action, $minimumScore, $transport, $client, $clientFactory);
        $this->siteKey = $siteKey;
        $this->action = $action;
    }

    public function render(): string
    {
        return GoogleWidget::render($this->siteKey, $this->action, false);
    }

    public function getResponseField(): string
    {
        return 'g-recaptcha-response';
    }
}
