<?php

namespace ByTIC\GoogleRecaptcha\Tests;

use ByTIC\OmniCaptcha\Adapters\AdapterInterface;
use ByTIC\OmniCaptcha\Adapters\CloudflareTurnstile\TurnstileAdapter;
use ByTIC\OmniCaptcha\Adapters\GoogleEnterprise\EnterpriseAdapter;
use ByTIC\OmniCaptcha\Adapters\GoogleRecaptcha\RecaptchaAdapter;
use ByTIC\OmniCaptcha\CaptchaManager;
use ByTIC\OmniCaptcha\Captcha;
use ByTIC\GoogleRecaptcha\RecaptchaManager;
use ByTIC\GoogleRecaptcha\GoogleRecaptchaProvider;
use ByTIC\GoogleRecaptcha\Utility\GoogleRecaptcha;
use Google\Cloud\RecaptchaEnterprise\V1\Assessment;
use Google\Cloud\RecaptchaEnterprise\V1\CreateAssessmentRequest;
use Google\Cloud\RecaptchaEnterprise\V1\RiskAnalysis;
use Google\Cloud\RecaptchaEnterprise\V1\TokenProperties;
use Nip\Config\Config;
use Nip\Container\Container;
use PHPUnit\Framework\TestCase;
use ReCaptcha\RequestMethod;
use ReCaptcha\RequestParameters;
use ByTIC\OmniCaptcha\Response;
use Symfony\Component\HttpFoundation\Request;

class OmniCaptchaTest extends TestCase
{
    public function testRecaptchaAdapterReusesLegacyClient(): void
    {
        $transport = new class implements RequestMethod {
            public $parameters;

            public function submit(RequestParameters $params)
            {
                $this->parameters = $params->toArray();
                return json_encode(['success' => true, 'hostname' => 'other.example']);
            }
        };
        $manager = new CaptchaManager(['providers' => ['recaptcha' => ['secret_key' => 'secret']]]);
        $client = new \ReCaptcha\ReCaptcha('secret', $transport);
        $manager->setClient($client);
        self::assertTrue($manager->verify('first-token')->isSuccess());
        $manager->getClient()->setExpectedHostname('expected.example');
        self::assertSame(['hostname-mismatch'], $manager->verify('second-token')->getErrorCodes());
        self::assertSame('second-token', $transport->parameters['response']);

        $replacement = new \ReCaptcha\ReCaptcha('replacement-secret', $transport);
        $replacement->setExpectedHostname('replacement.example');
        $manager->setClient($replacement);
        self::assertSame(['hostname-mismatch'], $manager->verify('third-token')->getErrorCodes());
        self::assertSame('replacement-secret', $transport->parameters['secret']);

        $injected = new CaptchaManager([]);
        $injected->setClient($replacement);
        self::assertSame(['hostname-mismatch'], $injected->verify('injected-token')->getErrorCodes());

        $manager->setSecretKey('changed-secret');
        self::assertSame($replacement, $manager->getClient());
        self::assertSame(['hostname-mismatch'], $manager->verify('after-secret-change')->getErrorCodes());
    }

    public function testLegacyClientInitializationPreservesInjectedAdapter(): void
    {
        $adapter = new class implements AdapterInterface {
            public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response
            {
                return new Response(true, [], 'injected.example');
            }
        };
        $manager = new CaptchaManager(['providers' => ['recaptcha' => ['secret_key' => 'secret']]], $adapter);
        $manager->getClient()->setExpectedHostname('expected.example');
        self::assertSame('injected.example', $manager->verify('token')->getHostname());
        $manager->setClient(new \ReCaptcha\ReCaptcha('replacement-secret'));
        self::assertSame('injected.example', $manager->verify('token')->getHostname());
    }

    public function testProviderSpecificRequestFieldsAndWidget(): void
    {
        $adapter = new class implements AdapterInterface {
            public $token;

            public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response
            {
                $this->token = $token;
                return new Response(true);
            }
        };
        foreach (['recaptcha' => 'g-recaptcha-response', 'enterprise' => 'g-recaptcha-response', 'turnstile' => 'cf-turnstile-response'] as $provider => $field) {
            $manager = new CaptchaManager([
                'provider' => $provider,
                'providers' => [$provider => ['site_key' => 'site"<key', 'mode' => 'checkbox']],
            ], $adapter);
            self::assertTrue($manager->verifyRequest([$field => 'the-token'])->isSuccess());
            self::assertSame('the-token', $adapter->token);
            self::assertFalse($manager->verifyRequest([$field => ['bad']])->isSuccess());
            self::assertStringContainsString('site&quot;&lt;key', $manager->render());
            self::assertStringContainsString($provider === 'turnstile' ? 'cf-turnstile' : 'g-recaptcha', $manager->render());
        }
    }

    public function testFrameworkConfigAndEnvironmentFallback(): void
    {
        $previous = Container::getInstance();
        $container = new Container();
        Container::setInstance($container);
        \Nip\Container\Utility\Container::container(true);
        try {
            $container->set('config', new Config(['omni-captcha' => [
                'provider' => 'turnstile',
                'providers' => ['turnstile' => ['site_key' => 'from-config']],
            ]]));
            self::assertTrue(CaptchaManager::isConfigured());
            self::assertStringContainsString('from-config', CaptchaManager::fromEnvironment()->render());
        } finally {
            Container::setInstance($previous);
            \Nip\Container\Utility\Container::container(true);
        }
    }

    public function testSymfonyRequestUsesSelectedProviderAndRequestContext(): void
    {
        $adapter = new class implements AdapterInterface {
            public $calls = [];

            public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response
            {
                $this->calls[] = [$token, $remoteIp, $userAgent];
                return new class(true) extends Response {};
            }
        };
        foreach (['recaptcha' => 'g-recaptcha-response', 'enterprise' => 'g-recaptcha-response', 'turnstile' => 'cf-turnstile-response'] as $provider => $field) {
            $manager = new CaptchaManager(['provider' => $provider, 'providers' => [$provider => ['mode' => 'checkbox']]], $adapter);
            $request = Request::create('/', 'POST', [$field => 'form-token'], [], [], [
                'REMOTE_ADDR' => '192.0.2.1',
                'HTTP_USER_AGENT' => 'example-agent',
                'HTTP_X_FORWARDED_FOR' => '203.0.113.1',
            ]);
            $result = $manager->verifyRequest($request);
            self::assertInstanceOf(Response::class, $result);
            self::assertTrue($result->isSuccess());
            self::assertSame(['form-token', '192.0.2.1', 'example-agent'], end($adapter->calls));

            $json = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json; charset=UTF-8'], json_encode([$field => 'json-token']));
            self::assertTrue($manager->verifyRequest($json)->isSuccess());
            self::assertSame('json-token', end($adapter->calls)[0]);
            self::assertSame(['missing-input-response'], $manager->verifyRequest(Request::create('/', 'POST', [$field => ['bad']]))->getErrorCodes());
            self::assertSame(['missing-input-response'], $manager->verifyRequest(Request::create('/', 'POST'))->getErrorCodes());
        }
    }

    public function testSymfonyRequestRejectsMalformedJson(): void
    {
        $manager = new CaptchaManager(['provider' => 'turnstile']);
        $request = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{');
        $this->expectException(\Symfony\Component\HttpFoundation\Exception\JsonException::class);
        $manager->verifyRequest($request);
    }

    public function testScoreConfigurationIsRequired(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CaptchaManager(['provider' => 'enterprise', 'providers' => ['enterprise' => [
            'mode' => 'score', 'action' => 'login',
        ]]]);
    }

    public function testEnterpriseDefaultsToScoreForRenderingAndVerification(): void
    {
        $manager = new CaptchaManager(['provider' => 'enterprise', 'providers' => ['enterprise' => [
            'site_key' => 'site', 'project_id' => 'project', 'action' => 'login', 'minimum_score' => 0.5,
        ]]]);
        self::assertStringContainsString('enterprise.js?render=site', $manager->render());
        self::assertStringContainsString('grecaptcha.enterprise.execute("site",{action:"login"})', $manager->render());
        self::assertStringNotContainsString('class="g-recaptcha"', $manager->render());

        $method = new \ReflectionMethod($manager, 'getAdapter');
        $method->setAccessible(true);
        $adapter = $method->invoke($manager);
        $properties = (new TokenProperties())->setValid(true)->setAction('other');
        $risk = (new RiskAnalysis())->setScore(0.1);
        $assessment = (new Assessment())->setTokenProperties($properties)->setRiskAnalysis($risk);
        $assess = new \ReflectionProperty($adapter, 'assess');
        $assess->setAccessible(true);
        $assess->setValue($adapter, function (CreateAssessmentRequest $request) use ($assessment) {
            self::assertSame('login', $request->getAssessment()->getEvent()->getExpectedAction());
            return $assessment;
        });
        self::assertSame(['action-mismatch', 'score-threshold-not-met'], $manager->verify('token')->getErrorCodes());
        $properties->setAction('login');
        $risk->setScore(0.9);
        self::assertTrue($manager->verify('fresh-token')->isSuccess());
    }

    public function testEnterpriseDefaultRequiresScoreConfiguration(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CaptchaManager(['provider' => 'enterprise']);
    }

    public function testLegacyFacadeUsesConfiguredProvider(): void
    {
        $previous = Container::getInstance();
        $container = new Container();
        Container::setInstance($container);
        \Nip\Container\Utility\Container::container(true);
        $container->set('config', new Config(['omni-captcha' => [
            'provider' => 'turnstile',
            'providers' => ['turnstile' => ['site_key' => 'site', 'secret_key' => 'secret']],
        ]]));
        Captcha::setManager(null);
        GoogleRecaptcha::setConfig(null);
        GoogleRecaptcha::setManager(null);
        try {
            $manager = GoogleRecaptcha::getManager();
            self::assertInstanceOf(RecaptchaManager::class, $manager);
            self::assertInstanceOf(CaptchaManager::class, $manager);
            $manager->setSiteKey('changed');
            self::assertStringContainsString('changed', $manager->render());
            self::assertFalse($manager->verify('')->isSuccess());
        } finally {
            Captcha::setManager(null);
            GoogleRecaptcha::setManager(null);
            Container::setInstance($previous);
            \Nip\Container\Utility\Container::container(true);
        }
    }

    public function testServiceProviderRegistersCaptchaManagers(): void
    {
        $previous = Container::getInstance();
        $container = new Container();
        Container::setInstance($container);
        \Nip\Container\Utility\Container::container(true);
        $container->set('config', new Config(['omni-captcha' => [
            'provider' => 'turnstile',
            'providers' => ['turnstile' => ['site_key' => 'site', 'secret_key' => 'secret']],
        ]]));
        Captcha::setManager(null);
        GoogleRecaptcha::setConfig(null);
        GoogleRecaptcha::setManager(null);
        try {
            $provider = new GoogleRecaptchaProvider();
            $provider->setContainer($container);
            $provider->register();
            self::assertInstanceOf(CaptchaManager::class, $container->get('captcha'));
            self::assertSame($container->get('captcha'), $container->get('recaptcha'));
        } finally {
            Captcha::setManager(null);
            GoogleRecaptcha::setManager(null);
            Container::setInstance($previous);
            \Nip\Container\Utility\Container::container(true);
        }
    }

    public function testScoreWidgetUsesConfiguredAction(): void
    {
        foreach (['recaptcha', 'enterprise'] as $provider) {
            $manager = new CaptchaManager(['provider' => $provider, 'providers' => [$provider => [
                'site_key' => 'site-key', 'mode' => 'score', 'action' => 'login', 'minimum_score' => 0.5,
            ]]]);
            $markup = $manager->render();
            self::assertStringContainsString($provider === 'enterprise' ? 'grecaptcha.enterprise.execute' : 'grecaptcha.execute', $markup);
            self::assertStringContainsString('action:"login"', $markup);
            self::assertStringContainsString('form.requestSubmit(submitter || undefined);submitting=false;', $markup);
        }
    }

    public function testSiteVerifyScoreChecksAndTransport(): void
    {
        $transport = new class implements RequestMethod {
            public $data;
            public $result;

            public function submit(RequestParameters $params)
            {
                $this->data = $params->toArray();
                return json_encode($this->result);
            }
        };
        $adapter = new RecaptchaAdapter('secret', 'login', 0.5, $transport);
        $transport->result = ['success' => true, 'action' => 'login', 'score' => 0.8];
        $response = $adapter->verify('token', '192.0.2.1');
        self::assertInstanceOf(Response::class, $response);
        self::assertTrue($response->isSuccess());
        self::assertSame('login', $response->getAction());
        self::assertSame(0.8, $response->getScore());
        self::assertSame('192.0.2.1', $transport->data['remoteip']);
        foreach ([
            ['success' => true, 'action' => 'other', 'score' => 0.8],
            ['success' => true, 'action' => 'login', 'score' => 0.2],
            ['success' => true, 'action' => 'login'],
            ['success' => false, 'error-codes' => ['timeout-or-duplicate']],
        ] as $result) {
            $transport->result = $result;
            self::assertFalse($adapter->verify('token')->isSuccess());
        }

        $turnstile = new TurnstileAdapter('turnstile-secret', $transport);
        $transport->result = ['success' => true, 'hostname' => 'example.com', 'action' => 'contact'];
        $result = $turnstile->verify('turnstile-token', '192.0.2.2');
        self::assertInstanceOf(Response::class, $result);
        self::assertTrue($result->isSuccess());
        self::assertSame('example.com', $result->getHostname());
        self::assertSame('contact', $result->getAction());
        self::assertSame('turnstile-secret', $transport->data['secret']);
        self::assertSame('turnstile-token', $transport->data['response']);
        $transport->result = ['success' => false, 'error-codes' => ['timeout-or-duplicate']];
        self::assertSame(['timeout-or-duplicate'], $turnstile->verify('token')->getErrorCodes());
    }

    public function testEnterpriseAssessmentUsesExpectedActionAndRejectsBadResults(): void
    {
        $properties = (new TokenProperties())->setValid(true)->setAction('login')->setHostname('example.com');
        $risk = (new RiskAnalysis())->setScore(0.8);
        $assessment = (new Assessment())->setTokenProperties($properties)->setRiskAnalysis($risk);
        $assess = function (CreateAssessmentRequest $request) use ($assessment) {
            self::assertSame('projects/project', $request->getParent());
            self::assertSame('login', $request->getAssessment()->getEvent()->getExpectedAction());
            self::assertSame('192.0.2.1', $request->getAssessment()->getEvent()->getUserIpAddress());
            return $assessment;
        };
        $adapter = new EnterpriseAdapter('project', 'site', 'login', 0.5, $assess);
        $response = $adapter->verify('token', '192.0.2.1');
        self::assertInstanceOf(Response::class, $response);
        self::assertTrue($response->isSuccess());
        self::assertSame('login', $response->getAction());
        self::assertSame('example.com', $response->getHostname());
        $properties->setAction('other');
        self::assertFalse($adapter->verify('token', '192.0.2.1')->isSuccess());
        $properties->setAction('login');
        $risk->setScore(0.1);
        self::assertFalse($adapter->verify('token', '192.0.2.1')->isSuccess());
        $properties->setValid(false);
        self::assertFalse($adapter->verify('token', '192.0.2.1')->isSuccess());
        self::assertFalse($adapter->verify('')->isSuccess());
    }
}
