<?php

namespace ByTIC\OmniCaptcha\Tests\Form;

use ByTIC\OmniCaptcha\Tests\Fixtures\Forms\ContactForm;
use ByTIC\OmniCaptcha\Tests\AbstractTest;
use ByTIC\OmniCaptcha\Forms\FomHasRecaptchaTrait;
use ByTIC\OmniCaptcha\Utility\OmniCaptcha;
use ByTIC\OmniCaptcha\Adapters\AdapterInterface;
use ByTIC\OmniCaptcha\Captcha;
use ByTIC\OmniCaptcha\CaptchaManager;
use ByTIC\OmniCaptcha\Forms\FormHasCaptchaTrait;
use ByTIC\OmniCaptcha\Response;
use ReCaptcha\ReCaptcha;
use Symfony\Component\HttpFoundation\Request;
use ByTIC\OmniCaptcha\Config\Config;
use ReCaptcha\RequestMethod;
use ReCaptcha\RequestParameters;

/**
 * Class FomHasRecaptchaTraitTest
 * @package ByTIC\OmniCaptcha\Tests\Form
 */
class FomHasRecaptchaTraitTest extends AbstractTest
{
    public function test_initRecaptcha()
    {
        $form = new ContactForm();
        $render = $form->render();
        self::assertIsString($render);
    }

    public function testGenericFormValidationWorksForEachProvider(): void
    {
        $adapter = new class implements AdapterInterface {
            public $token;
            public $field;

            public function render(): string
            {
                return 'site';
            }

            public function getResponseField(): string
            {
                return $this->field;
            }

            public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response
            {
                $this->token = $token;
                return new Response($token === 'valid');
            }
        };
        $form = new class {
            use FormHasCaptchaTrait;
            public $errors = [];

            public function validateCaptcha($request): void
            {
                $this->processValidationCaptcha($request);
            }

            public function captchaMarkup(): string
            {
                return $this->renderCaptcha();
            }

            public function addError($message): void
            {
                $this->errors[] = $message;
            }
        };

        try {
            foreach (['recaptcha' => 'g-recaptcha-response', 'enterprise' => 'g-recaptcha-response', 'turnstile' => 'cf-turnstile-response'] as $provider => $field) {
                $adapter->field = $field;
                Captcha::setManager(new CaptchaManager([
                    'provider' => $provider,
                    'providers' => [$provider => ['site_key' => 'site', 'mode' => 'checkbox']],
                ], $adapter));
                self::assertStringContainsString('site', $form->captchaMarkup());
                $form->errors = [];
                $form->validateCaptcha(Request::create('/', 'POST', [$field => 'valid']));
                self::assertSame('valid', $adapter->token);
                self::assertSame([], $form->errors);
                $form->validateCaptcha([$field => 'invalid']);
                self::assertCount(1, $form->errors);
                $form->validateCaptcha([]);
                self::assertCount(2, $form->errors);
            }
        } finally {
            Captcha::setManager(null);
        }
    }

    public function testLegacyFormAcceptsOldAndProviderNativeFields(): void
    {
        $previous = $_POST;
        $adapter = new class implements AdapterInterface {
            public $tokens = [];

            public function render(): string
            {
                return '';
            }

            public function getResponseField(): string
            {
                return 'cf-turnstile-response';
            }

            public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response
            {
                if ($token === '') {
                    return new Response(false, ['missing-input-response']);
                }
                $this->tokens[] = $token;
                return new Response(true);
            }
        };
        $form = new class {
            use FomHasRecaptchaTrait;
            public $errors = [];

            public function validateCaptcha(): void
            {
                $this->processValidationRecaptcha();
            }

            public function addError($message): void
            {
                $this->errors[] = $message;
            }
        };

        try {
            OmniCaptcha::setManager(new CaptchaManager(['provider' => 'turnstile'], $adapter));
            $_POST = ['recaptchaResponse' => 'legacy'];
            $form->validateCaptcha();
            $_POST = ['recaptchaResponse' => 'old', 'cf-turnstile-response' => 'native'];
            $form->validateCaptcha();
            $_POST = [];
            $form->validateCaptcha();
            self::assertSame(['legacy', 'native'], $adapter->tokens);
            self::assertCount(1, $form->errors);

            $client = $this->createMock(ReCaptcha::class);
            $client->expects(self::once())->method('verify')->with('old-token', null)
                ->willReturn(new \ReCaptcha\Response(true));
            $manager = new CaptchaManager(['provider' => 'recaptcha', 'providers' => [
                'recaptcha' => ['secret_key' => 'secret'],
            ]]);
            $manager->setClient($client);
            OmniCaptcha::setManager($manager);
            $_POST = ['recaptchaResponse' => 'old-token'];
            $form->validateCaptcha();
            self::assertCount(1, $form->errors);
        } finally {
            $_POST = $previous;
            OmniCaptcha::setManager(null);
        }
    }

    public function testUnifiedManagerAcceptsLegacyGoogleConfiguration(): void
    {
        $previousPost = $_POST;
        $config = new Config();
        $config->setSecretKey('secret');
        OmniCaptcha::setConfig($config);
        $manager = OmniCaptcha::getManager();
        self::assertInstanceOf(CaptchaManager::class, $manager);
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
            OmniCaptcha::setConfig(null);
            OmniCaptcha::setManager(null);
        }
    }
}
