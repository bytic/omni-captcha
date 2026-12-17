<?php

namespace ByTIC\OmniCaptcha\Forms;

use ByTIC\OmniCaptcha\Utility\Captcha;
use Symfony\Component\HttpFoundation\Request;

trait FormHasCaptchaTrait
{
    protected function renderCaptcha(): string
    {
        return $this->getCaptchaManager()->render();
    }

    protected function processValidationCaptcha(array|Request|null $request = null): void
    {
        $response = $this->getCaptchaManager()->verifyRequest($request ?? $_POST);
        if (!$response->isSuccess()) {
            $this->addError('Eroare validare email. Va rugam sa mai incercati!');
        }
    }

    protected function getCaptchaManager()
    {
        return Captcha::getManager();
    }
}
