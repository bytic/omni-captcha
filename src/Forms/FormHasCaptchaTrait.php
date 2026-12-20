<?php

namespace ByTIC\OmniCaptcha\Forms;

use ByTIC\OmniCaptcha\Forms\Elements\OmniCaptcha;
use ByTIC\OmniCaptcha\Utility\Captcha;

trait FormHasCaptchaTrait
{
    private ?OmniCaptcha $captchaElement = null;

    protected function initCaptcha(): void
    {
        $this->initOmniCaptcha();
    }

    protected function initOmniCaptcha(): void
    {
        if ($this->captchaElement === null) {
            $this->captchaElement = new OmniCaptcha($this, $this->getCaptchaManager());
            $this->addElement($this->captchaElement);
        }
    }

    protected function getDataFromRequest($request)
    {
        parent::getDataFromRequest($request);
        if ($this->captchaElement !== null) {
            // ByTIC caches field errors and binds only the registered element name.
            $this->errorsByField = null;
            $this->captchaElement->bindRequest($request);
        }
    }

    protected function getCaptchaManager()
    {
        return Captcha::getManager();
    }
}
