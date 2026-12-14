<?php

namespace ByTIC\OmniCaptcha\Forms;

use ByTIC\OmniCaptcha\Utility\GoogleRecaptcha;
use ByTIC\OmniCaptcha\Forms\FormHasCaptchaTrait;

/**
 * Trait FomHasRecaptchaTrait
 * @package ByTIC\OmniCaptcha\Forms
 */
trait FomHasRecaptchaTrait
{
    use FormHasCaptchaTrait;

    protected function initRecaptcha()
    {
        $this->addHidden('recaptchaResponse', 'recaptchaResponse', false);
        $this->getElement('recaptchaResponse')->setId('recaptchaResponse');
    }

    protected function processValidationRecaptcha()
    {
        $request = $_POST;
        $field = $this->getCaptchaManager()->getResponseField();
        if (!array_key_exists($field, $request) && array_key_exists('recaptchaResponse', $request)) {
            $request[$field] = $request['recaptchaResponse'];
        }
        $this->processValidationCaptcha($request);
    }

    protected function getCaptchaManager()
    {
        return GoogleRecaptcha::getManager();
    }
}