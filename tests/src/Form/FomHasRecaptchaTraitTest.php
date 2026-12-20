<?php

namespace ByTIC\OmniCaptcha\Tests\Form;

use ByTIC\OmniCaptcha\Tests\Fixtures\Forms\ContactForm;
use ByTIC\OmniCaptcha\Tests\AbstractTest;
use ByTIC\OmniCaptcha\Forms\Elements\OmniCaptcha;
use ByTIC\OmniCaptcha\Forms\FomHasRecaptchaTrait;
use ByTIC\OmniCaptcha\Adapters\AdapterInterface;
use ByTIC\OmniCaptcha\Captcha;
use ByTIC\OmniCaptcha\CaptchaManager;
use ByTIC\OmniCaptcha\Response;
use ReCaptcha\ReCaptcha;
use Symfony\Component\HttpFoundation\Request;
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
        $form = new class extends \Nip\Form\AbstractForm {
            use FomHasRecaptchaTrait;

            public function init()
            {
                parent::init();
                $this->initRecaptcha();
            }
        };
        $render = $form->render();
        self::assertStringContainsString('id="recaptchaResponse"', $render);
    }

    public function testCaptchaElementRendersOnlyProviderMarkup(): void
    {
        foreach (['recaptcha', 'enterprise', 'turnstile'] as $provider) {
            $manager = new CaptchaManager([
                'provider' => $provider,
                'providers' => [$provider => ['site_key' => 'site', 'mode' => 'checkbox']],
            ]);
            Captcha::setManager($manager);
            $form = new ContactForm();
            $form->initializeIfNotInitialized();
            $element = $form->getElement('omniCaptcha');
            self::assertInstanceOf(OmniCaptcha::class, $element);
            $element->setValue('<script>untrusted()</script>');
            $html = $form->render();
            self::assertStringNotContainsString('recaptchaResponse', $html);
            self::assertSame(1, substr_count($html, $manager->render()));
            self::assertStringNotContainsString('untrusted', $html);
        }
    }

    public function testFormValidatesWidgetOnceAndReportsFieldErrors(): void
    {
        $previous = $_POST;
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('getResponseField')->willReturn('cf-turnstile-response');
        $adapter->expects(self::exactly(4))->method('verify')->willReturnCallback(
            static fn (string $token) => new Response($token === 'valid')
        );
        Captcha::setManager(new CaptchaManager(['provider' => 'turnstile'], $adapter));

        try {
            $_POST = ['name' => 'Test', 'cf-turnstile-response' => 'valid'];
            $form = new ContactForm();
            self::assertTrue($form->validate());
            unset($_POST['cf-turnstile-response']);
            self::assertFalse($form->validate());
            self::assertArrayHasKey('omniCaptcha', $form->getErrorsByField());

            foreach ([[], ['cf-turnstile-response' => 'invalid', 'omniCaptcha' => 'valid']] as $fields) {
                $_POST = ['name' => 'Test'] + $fields;
                $form = new ContactForm();
                self::assertFalse($form->validate());
                self::assertSame([OmniCaptcha::ERROR_MESSAGE], $form->getErrorsByField()['omniCaptcha']);
            }
        } finally {
            $_POST = $previous;
            Captcha::setManager(null);
        }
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
        try {
            foreach (['recaptcha' => 'g-recaptcha-response', 'enterprise' => 'g-recaptcha-response', 'turnstile' => 'cf-turnstile-response'] as $provider => $field) {
                $adapter->field = $field;
                Captcha::setManager(new CaptchaManager([
                    'provider' => $provider,
                    'providers' => [$provider => ['site_key' => 'site', 'mode' => 'checkbox']],
                ], $adapter));
                $form = new ContactForm();
                $form->initializeIfNotInitialized();
                $element = $form->getElement(OmniCaptcha::NAME);
                self::assertStringContainsString('site', $element->renderElement());
                $element->validate(Request::create('/', 'POST', [$field => 'valid']));
                self::assertSame('valid', $adapter->token);
                self::assertFalse($element->isError());

                foreach ([
                    [['omniCaptcha' => 'valid'], false],
                    [[$field => 'invalid', 'omniCaptcha' => 'valid'], true],
                    [[], true],
                ] as [$request, $expectedError]) {
                    $element->bindRequest($request);
                    $element->validate();
                    self::assertSame($expectedError, $element->isError());
                }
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
            Captcha::setManager(new CaptchaManager(['provider' => 'turnstile'], $adapter));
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
            Captcha::setManager($manager);
            $_POST = ['recaptchaResponse' => 'old-token'];
            $form->validateCaptcha();
            self::assertCount(1, $form->errors);
        } finally {
            $_POST = $previous;
            Captcha::setManager(null);
        }
    }

    public function testLegacyFormUsesTheUnifiedCaptchaManager(): void
    {
        $previousPost = $_POST;
        $manager = new CaptchaManager(['provider' => 'recaptcha', 'providers' => [
            'recaptcha' => ['secret_key' => 'secret'],
        ]]);
        Captcha::setManager($manager);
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
            Captcha::setManager(null);
        }
    }
}
