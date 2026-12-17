<?php

namespace ByTIC\OmniCaptcha\Tests;

use ByTIC\OmniCaptcha\Adapters\AdapterInterface;
use ByTIC\OmniCaptcha\Adapters\CloudflareTurnstile\TurnstileAdapter;
use ByTIC\OmniCaptcha\Adapters\GoogleEnterprise\EnterpriseAdapter;
use ByTIC\OmniCaptcha\Adapters\GoogleRecaptcha\RecaptchaAdapter;
use ByTIC\OmniCaptcha\CaptchaManager;
use ByTIC\OmniCaptcha\Captcha as LegacyCaptcha;
use ByTIC\OmniCaptcha\Utility\Captcha;
use ByTIC\OmniCaptcha\OmniRecaptchaProvider;
use ByTIC\OmniCaptcha\Utility\PackageConfig;
use Google\Cloud\RecaptchaEnterprise\V1\Assessment;
use Google\Cloud\RecaptchaEnterprise\V1\CreateAssessmentRequest;
use Google\Cloud\RecaptchaEnterprise\V1\RiskAnalysis;
use Google\Cloud\RecaptchaEnterprise\V1\TokenProperties;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as HttpResponse;
use GuzzleHttp\Psr7\ServerRequest;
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
            public function render(): string
            {
                return 'injected widget';
            }

            public function getResponseField(): string
            {
                return 'g-recaptcha-response';
            }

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
            public $field;

            public function render(): string
            {
                return 'adapter-rendered';
            }

            public function getResponseField(): string
            {
                return $this->field;
            }

            public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response
            {
                $this->token = $token;
                return new Response($token !== '');
            }
        };
        foreach (['recaptcha' => 'g-recaptcha-response', 'enterprise' => 'g-recaptcha-response', 'turnstile' => 'cf-turnstile-response'] as $provider => $field) {
            $adapter->field = $field;
            $manager = new CaptchaManager([
                'provider' => $provider,
                'providers' => [$provider => ['site_key' => 'site"<key', 'mode' => 'checkbox']],
            ], $adapter);
            self::assertTrue($manager->verifyRequest([$field => 'the-token'])->isSuccess());
            self::assertSame('the-token', $adapter->token);
            self::assertFalse($manager->verifyRequest([$field => ['bad']])->isSuccess());
            self::assertSame('adapter-rendered', $manager->render());
            $actual = new CaptchaManager([
                'provider' => $provider,
                'providers' => [$provider => ['site_key' => 'site"<key', 'mode' => 'checkbox']],
            ]);
            self::assertSame($field, $actual->getResponseField());
            self::assertStringContainsString('site&quot;&lt;key', $actual->render());
            self::assertStringContainsString($provider === 'turnstile' ? 'cf-turnstile' : 'g-recaptcha', $actual->render());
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
            self::assertSame('turnstile', PackageConfig::provider());
            self::assertSame('from-config', PackageConfig::providerOptions()['site_key']);
            self::assertSame('fallback', PackageConfig::value('missing', 'fallback'));
            self::assertTrue(CaptchaManager::isConfigured());
            self::assertStringContainsString('from-config', CaptchaManager::fromEnvironment()->render());
        } finally {
            Container::setInstance($previous);
            \Nip\Container\Utility\Container::container(true);
        }
    }

    public function testRequestUsesSelectedProviderAndRequestContext(): void
    {
        $adapter = new class implements AdapterInterface {
            public $calls = [];
            public $field;

            public function render(): string
            {
                return '';
            }

            public function getResponseField(): string
            {
                return $this->field;
            }

            public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response
            {
                $this->calls[] = [$token, $remoteIp, $userAgent];
                return $token === ''
                    ? new Response(false, ['missing-input-response'])
                    : new class(true) extends Response {};
            }
        };
        foreach (['recaptcha' => 'g-recaptcha-response', 'enterprise' => 'g-recaptcha-response', 'turnstile' => 'cf-turnstile-response'] as $provider => $field) {
            $adapter->field = $field;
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

            $psr = new ServerRequest('POST', '/', ['User-Agent' => 'psr-agent'], null, '1.1', ['REMOTE_ADDR' => '192.0.2.2']);
            self::assertTrue($manager->verifyRequest($psr->withParsedBody([$field => 'psr-token']))->isSuccess());
            self::assertSame(['psr-token', '192.0.2.2', 'psr-agent'], end($adapter->calls));

            $psrJson = new ServerRequest('POST', '/', ['Content-Type' => 'application/json'], json_encode([$field => 'json-token']));
            self::assertTrue($manager->verifyRequest($psrJson, '192.0.2.3', 'override')->isSuccess());
            self::assertSame(['json-token', '192.0.2.3', 'override'], end($adapter->calls));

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

    public function testManagerDelegatesRenderingAndVerificationToInjectedAdapter(): void
    {
        $adapter = new class implements AdapterInterface {
            public $result;
            public $arguments;

            public function __construct()
            {
                $this->result = new Response(true);
            }

            public function render(): string
            {
                return 'custom widget';
            }

            public function getResponseField(): string
            {
                return 'custom-response';
            }

            public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response
            {
                $this->arguments = [$token, $remoteIp, $userAgent];
                return $this->result;
            }
        };
        $manager = new CaptchaManager(['provider' => 'turnstile'], $adapter);
        self::assertSame('custom widget', $manager->render());
        self::assertSame($adapter->result, $manager->verifyRequest(['custom-response' => 'token'], '192.0.2.1', 'agent'));
        self::assertSame(['token', '192.0.2.1', 'agent'], $adapter->arguments);
        self::assertSame($adapter->result, $manager->verify(null));
        self::assertSame(['', null, null], $adapter->arguments);
    }

    public function testWidgetRenderingDoesNotRequireServerCredentials(): void
    {
        foreach (['recaptcha', 'enterprise', 'turnstile'] as $provider) {
            $manager = new CaptchaManager(['provider' => $provider, 'providers' => [$provider => ['site_key' => 'site', 'mode' => 'checkbox']]]);
            self::assertStringContainsString('site', $manager->render());
            try {
                $manager->verify('token');
                self::fail('Verification without server credentials should fail.');
            } catch (\RuntimeException $exception) {
                self::assertStringContainsString('Missing CAPTCHA configuration:', $exception->getMessage());
            }
        }
    }

    /**
     * @runInSeparateProcess
     */
    public function testProviderSdksAreOptionalUntilVerification(): void
    {
        class_exists(RecaptchaAdapter::class);
        class_exists(TurnstileAdapter::class);
        class_exists(EnterpriseAdapter::class);
        class_exists(CaptchaManager::class);
        class_exists(\ByTIC\OmniCaptcha\Adapters\Google\GoogleWidget::class);
        self::assertFalse(class_exists(\ReCaptcha\ReCaptcha::class, false));
        self::assertFalse(class_exists(\Google\Cloud\RecaptchaEnterprise\V1\Client\RecaptchaEnterpriseServiceClient::class, false));

        $loaders = spl_autoload_functions();
        foreach ($loaders as $loader) {
            spl_autoload_unregister($loader);
        }
        try {
            $cases = [
                new RecaptchaAdapter('secret', null, null, null, 'site'),
                new TurnstileAdapter('secret', null, 'site'),
                new EnterpriseAdapter('project', 'site', null, null),
            ];
            $errors = [];
            $widgets = [];
            foreach ($cases as $adapter) {
                $widgets[] = $adapter->render();
                try {
                    $adapter->verify('token');
                    $errors[] = '';
                } catch (\RuntimeException $exception) {
                    $errors[] = $exception->getMessage();
                }
            }
            try {
                (new CaptchaManager())->getClient();
                $errors[] = '';
            } catch (\RuntimeException $exception) {
                $errors[] = $exception->getMessage();
            }
        } finally {
            foreach ($loaders as $loader) {
                spl_autoload_register($loader);
            }
        }
        foreach ($widgets as $widget) {
            self::assertStringContainsString('site', $widget);
        }
        self::assertStringContainsString('google/recaptcha', $errors[0]);
        self::assertStringContainsString('guzzlehttp/guzzle', $errors[1]);
        self::assertStringContainsString('google/cloud-recaptcha-enterprise', $errors[2]);
        self::assertStringContainsString('google/recaptcha', $errors[3]);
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

    public function testFacadeNamespacesShareTheManager(): void
    {
        $manager = new CaptchaManager(['provider' => 'turnstile']);
        LegacyCaptcha::setManager($manager);
        try {
            self::assertSame($manager, Captcha::getManager());
            self::assertSame('cf-turnstile-response', Captcha::getResponseField());
            Captcha::setManager(new CaptchaManager());
            self::assertSame(Captcha::getManager(), LegacyCaptcha::getManager());
            self::assertSame('g-recaptcha-response', LegacyCaptcha::getResponseField());
        } finally {
            Captcha::setManager(null);
        }
    }

    public function testCaptchaFacadeUsesConfiguredProvider(): void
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
        try {
            $manager = Captcha::getManager();
            self::assertInstanceOf(CaptchaManager::class, $manager);
            self::assertSame(Captcha::getManager(), $manager);
            $manager->setSiteKey('changed');
            self::assertStringContainsString('changed', $manager->render());
            self::assertFalse($manager->verify('')->isSuccess());
        } finally {
            Captcha::setManager(null);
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
        try {
            $provider = new OmniRecaptchaProvider();
            $provider->setContainer($container);
            $provider->register();
            self::assertSame(Captcha::getManager(), $container->get('captcha'));
            self::assertSame($container->get('captcha'), $container->get('recaptcha'));
        } finally {
            Captcha::setManager(null);
            Container::setInstance($previous);
            \Nip\Container\Utility\Container::container(true);
        }
    }

    public function testLegacyRecaptchaConfigUsesUnifiedManager(): void
    {
        $previous = Container::getInstance();
        $container = new Container();
        Container::setInstance($container);
        \Nip\Container\Utility\Container::container(true);
        $container->set('config', new Config(['recaptcha' => [
            'enabled' => true,
            'site_key' => 'legacy-site',
            'secret_key' => 'legacy-secret',
        ]]));
        Captcha::setManager(null);

        try {
            $manager = Captcha::getManager();
            self::assertInstanceOf(CaptchaManager::class, $manager);
            self::assertSame('legacy-site', $manager->getSiteKey());
            self::assertSame('legacy-secret', $manager->getSecretKey());
            self::assertTrue($manager->isEnabled());
        } finally {
            Captcha::setManager(null);
            Container::setInstance($previous);
            \Nip\Container\Utility\Container::container(true);
        }
    }

    public function testExplicitProviderTakesPrecedenceOverLegacyConfig(): void
    {
        $previous = Container::getInstance();
        $previousProvider = $_ENV['CAPTCHA_PROVIDER'] ?? null;
        $container = new Container();
        Container::setInstance($container);
        \Nip\Container\Utility\Container::container(true);
        $container->set('config', new Config(['recaptcha' => [
            'enabled' => true,
            'site_key' => 'legacy-site',
            'secret_key' => 'legacy-secret',
        ]]));
        $_ENV['CAPTCHA_PROVIDER'] = 'turnstile';
        Captcha::setManager(null);

        try {
            self::assertSame('cf-turnstile-response', Captcha::getManager()->getResponseField());
        } finally {
            if ($previousProvider === null) {
                unset($_ENV['CAPTCHA_PROVIDER']);
            } else {
                $_ENV['CAPTCHA_PROVIDER'] = $previousProvider;
            }
            Captcha::setManager(null);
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

    }

    public function testTurnstilePostsToCloudflareAndMapsResponse(): void
    {
        $history = [];
        $handler = new MockHandler([
            new HttpResponse(200, [], '{"success":true,"hostname":"example.com","action":"contact","challenge_ts":"2026-01-01T00:00:00Z"}'),
            new HttpResponse(200, [], '{"success":false,"error-codes":["timeout-or-duplicate"]}'),
        ]);
        $stack = HandlerStack::create($handler);
        $stack->push(Middleware::history($history));
        $adapter = new TurnstileAdapter('secret', new Client(['handler' => $stack]), 'site');
        $result = $adapter->verify('token', '192.0.2.2');
        self::assertTrue($result->isSuccess());
        self::assertSame('example.com', $result->getHostname());
        self::assertSame('contact', $result->getAction());
        self::assertSame('2026-01-01T00:00:00Z', $result->getChallengeTs());
        self::assertSame('POST', $history[0]['request']->getMethod());
        self::assertSame('https://challenges.cloudflare.com/turnstile/v0/siteverify', (string) $history[0]['request']->getUri());
        self::assertSame(['secret' => 'secret', 'response' => 'token', 'remoteip' => '192.0.2.2'], json_decode((string) $history[0]['request']->getBody(), true));
        self::assertSame(['timeout-or-duplicate'], $adapter->verify('token')->getErrorCodes());
        self::assertSame(['secret' => 'secret', 'response' => 'token'], json_decode((string) $history[1]['request']->getBody(), true));
        self::assertFalse($adapter->verify('')->isSuccess());
    }

    /**
     * @runInSeparateProcess
     */
    public function testTurnstileVerificationDoesNotLoadGoogleSdk(): void
    {
        self::assertFalse(class_exists(\ReCaptcha\ReCaptcha::class, false));
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([
            new HttpResponse(200, [], '{"success":true}'),
        ]))]);
        self::assertTrue((new TurnstileAdapter('secret', $client))->verify('token')->isSuccess());
        self::assertFalse(class_exists(\ReCaptcha\ReCaptcha::class, false));
    }

    public function testTurnstileRejectsMalformedAndUnsuccessfulResponses(): void
    {
        foreach ([
            new HttpResponse(200, [], 'invalid json'),
            new HttpResponse(200, [], '{"success":"true"}'),
            new HttpResponse(200, [], '{"success":true,"error-codes":["error"]}'),
            new HttpResponse(200, [], '{"success":false,"error-codes":"error"}'),
            new HttpResponse(503, [], '{"success":true}'),
        ] as $httpResponse) {
            $adapter = new TurnstileAdapter('secret', new Client(['handler' => HandlerStack::create(new MockHandler([$httpResponse]))]));
            try {
                $adapter->verify('token');
                self::fail('Invalid response should throw.');
            } catch (\RuntimeException | \GuzzleHttp\Exception\GuzzleException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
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
