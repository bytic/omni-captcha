<?php

namespace ByTIC\GoogleRecaptcha\Tests\Form;

use ByTIC\GoogleRecaptcha\Tests\Fixtures\Forms\ContactForm;
use ByTIC\GoogleRecaptcha\Tests\AbstractTest;
use ByTIC\GoogleRecaptcha\Config\Config;
use ByTIC\GoogleRecaptcha\Forms\FomHasRecaptchaTrait;
use ByTIC\GoogleRecaptcha\Utility\GoogleRecaptcha;
use ReCaptcha\RequestMethod;
use ReCaptcha\RequestParameters;

/**
 * Class FomHasRecaptchaTraitTest
 * @package ByTIC\GoogleRecaptcha\Tests\Form
 */
class FomHasRecaptchaTraitTest extends AbstractTest
{
    public function test_initRecaptcha()
    {
        $form = new ContactForm();
        $render = $form->render();
        self::assertIsString($render);
    }

    public function testLegacyManagerAcceptsNativeGoogleToken(): void
    {
        $previousPost = $_POST;
        $config = new Config();
        $config->setSecretKey('secret');
        GoogleRecaptcha::setConfig($config);
        $manager = GoogleRecaptcha::getManager();
        self::assertNotInstanceOf(\ByTIC\OmniCaptcha\CaptchaManager::class, $manager);
        $transport = new class implements RequestMethod {
            public $tokens = [];

            public function submit(RequestParameters $params)
            {
                $this->tokens[] = $params->toArray()['response'];
                return '{"success":true}';
            }
        };
        $manager->setClient(new \ReCaptcha\ReCaptcha('secret', $transport));
        $form = new class {
            use FomHasRecaptchaTrait {
                processValidationRecaptcha as public validateCaptcha;
            }

            public $errors = [];

            public function addError($error)
            {
                $this->errors[] = $error;
            }
        };
        try {
            $_POST = ['g-recaptcha-response' => 'native-token', 'recaptchaResponse' => ''];
            $form->validateCaptcha();
            self::assertSame(['native-token'], $transport->tokens);
            self::assertSame([], $form->errors);

            $_POST = ['recaptchaResponse' => 'legacy-token'];
            $form->validateCaptcha();
            self::assertSame(['native-token', 'legacy-token'], $transport->tokens);

            foreach ([['bad'], 123, false, null] as $token) {
                $_POST = ['g-recaptcha-response' => $token, 'recaptchaResponse' => 'fallback-token'];
                $form->validateCaptcha();
            }
            self::assertCount(4, $form->errors);
            self::assertSame(['native-token', 'legacy-token'], $transport->tokens);

            $_POST = ['recaptchaResponse' => ['bad']];
            $form->validateCaptcha();
            self::assertCount(5, $form->errors);
        } finally {
            $_POST = $previousPost;
            GoogleRecaptcha::setConfig(null);
            GoogleRecaptcha::setManager(null);
        }
    }
}
