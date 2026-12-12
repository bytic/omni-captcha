<?php

namespace ByTIC\GoogleRecaptcha\Forms;

use ByTIC\GoogleRecaptcha\Utility\GoogleRecaptcha;
use ByTIC\OmniCaptcha\CaptchaManager;

/**
 * Trait FomHasRecaptchaTrait
 * @package ByTIC\GoogleRecaptcha\Forms
 */
trait FomHasRecaptchaTrait
{
    protected function initRecaptcha()
    {
        $this->addHidden('recaptchaResponse', 'recaptchaResponse', false);
        $this->getElement('recaptchaResponse')->setId('recaptchaResponse');
    }

    protected function processValidationRecaptcha()
    {
        $manager = GoogleRecaptcha::getManager();
        $hasNativeToken = isset($_POST['g-recaptcha-response']) || isset($_POST['cf-turnstile-response']);
        $resp = $manager instanceof CaptchaManager && $hasNativeToken
            ? $manager->verifyRequest($_POST)
            : $manager->verify($_POST['recaptchaResponse'] ?? '');
        if (!$resp->isSuccess()) {
            $errors = $resp->getErrorCodes();
            $this->addError("Eroare validare email. Va rugam sa mai incercati!");
        }
    }
}