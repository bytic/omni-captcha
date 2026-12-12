<?php

namespace ByTIC\GoogleRecaptcha\Tests;

use ByTIC\OmniCaptcha\Adapters\AdapterInterface;
use ByTIC\OmniCaptcha\Adapters\EnterpriseAdapter;
use ByTIC\OmniCaptcha\Adapters\SiteVerifyAdapter;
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
use ReCaptcha\Response;

class OmniCaptchaTest extends TestCase
{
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

    public function testScoreConfigurationIsRequired(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CaptchaManager(['provider' => 'enterprise', 'providers' => ['enterprise' => [
            'mode' => 'score', 'action' => 'login',
        ]]]);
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
        $adapter = new SiteVerifyAdapter('secret', true, 'login', 0.5, $transport);
        $transport->result = ['success' => true, 'action' => 'login', 'score' => 0.8];
        self::assertTrue($adapter->verify('token', '192.0.2.1')->isSuccess());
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
        self::assertTrue($adapter->verify('token', '192.0.2.1')->isSuccess());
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
