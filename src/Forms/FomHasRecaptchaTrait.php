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
        $hasNativeToken = array_key_exists('g-recaptcha-response', $_POST) || array_key_exists('cf-turnstile-response', $_POST);
        $token = array_key_exists('g-recaptcha-response', $_POST)
            ? $_POST['g-recaptcha-response']
            : ($_POST['recaptchaResponse'] ?? '');
        $resp = $manager instanceof CaptchaManager && $hasNativeToken
            ? $manager->verifyRequest($_POST)
            : $manager->verify(is_string($token) ? $token : '');
        if (!$resp->isSuccess()) {
            $errors = $resp->getErrorCodes();
            $this->addError("Eroare validare email. Va rugam sa mai incercati!");
        }
    }
}