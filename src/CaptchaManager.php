<?php

namespace ByTIC\OmniCaptcha;

use ByTIC\OmniCaptcha\Adapters\AdapterInterface;
use ByTIC\OmniCaptcha\Adapters\CloudflareTurnstile\TurnstileAdapter;
use ByTIC\OmniCaptcha\Adapters\GoogleEnterprise\EnterpriseAdapter;
use ByTIC\OmniCaptcha\Adapters\GoogleRecaptcha\RecaptchaAdapter;
use ByTIC\OmniCaptcha\Config\Config;
use ByTIC\OmniCaptcha\Config\Traits\HasParamsTrait;
use ByTIC\OmniCaptcha\Manager\Traits\HasClientTrait;
use ByTIC\OmniCaptcha\Utility\PackageConfig;
use InvalidArgumentException;
use Nip\Container\Container;
use ReCaptcha\ReCaptcha;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Request;

class CaptchaManager
{
    use HasParamsTrait;
    use HasClientTrait;

    private $provider;
    private $options;
    private $adapter;
    private $customAdapter = false;

    public function __construct(array $config = [], ?AdapterInterface $adapter = null)
    {
        $this->provider = $config['provider'] ?? 'recaptcha';
        if (!in_array($this->provider, ['recaptcha', 'enterprise', 'turnstile'], true)) {
            throw new InvalidArgumentException('Unknown CAPTCHA provider: ' . $this->provider);
        }
        $this->options = $config['providers'][$this->provider] ?? [];
        $this->setEnabled($config['enabled'] ?? true);
        $this->setSiteKey($this->options['site_key'] ?? null);
        $this->setSecretKey($this->options['secret_key'] ?? null);
        $this->adapter = $adapter;
        $this->customAdapter = $adapter !== null;
        if ($this->provider !== 'turnstile') {
            $mode = $this->options['mode'] ?? ($this->provider === 'enterprise' ? 'score' : 'checkbox');
            $this->options['mode'] = $mode;
            if (!in_array($mode, ['checkbox', 'score'], true)) {
                throw new InvalidArgumentException('CAPTCHA mode must be checkbox or score.');
            }
            if ($mode === 'score') {
                $action = $this->options['action'] ?? null;
                $score = $this->options['minimum_score'] ?? null;
                if (!is_string($action) || !preg_match('/^[a-zA-Z0-9_\/]+$/D', $action)) {
                    throw new InvalidArgumentException('A valid expected action is required for score-based CAPTCHA.');
                }
                if (!is_numeric($score) || !is_finite((float) $score) || (float) $score < 0 || (float) $score > 1) {
                    throw new InvalidArgumentException('A minimum score between 0 and 1 is required for score-based CAPTCHA.');
                }
            }
        }
    }

    public static function fromEnvironment(): self
    {
        return new self(self::resolveConfig());
    }

    public static function resolveConfig(): array
    {
        $defaults = PackageConfig::defaults();
        if (self::hasFrameworkConfig()) {
            $config = config();
            if ($config->has(OmniRecaptchaProvider::NAME)) {
                $overrides = $config->get(OmniRecaptchaProvider::NAME);
                if (is_object($overrides) && method_exists($overrides, 'toArray')) {
                    $overrides = $overrides->toArray();
                }
                if (!is_array($overrides)) {
                    throw new InvalidArgumentException('CAPTCHA configuration must be an array.');
                }
                return array_replace_recursive($defaults, $overrides);
            }
            if (!isset($_ENV['CAPTCHA_PROVIDER']) && getenv('CAPTCHA_PROVIDER') === false && Config::canInitFromConfig()) {
                $legacyConfig = Config::autoInit();
                return [
                    'provider' => 'recaptcha',
                    'enabled' => $legacyConfig->isEnabled(),
                    'providers' => [
                        'recaptcha' => [
                            'site_key' => $legacyConfig->getSiteKey(),
                            'secret_key' => $legacyConfig->getSecretKey(),
                        ],
                    ],
                ];
            }
        }
        return $defaults;
    }

    public static function isConfigured(): bool
    {
        if (isset($_ENV['CAPTCHA_PROVIDER']) || getenv('CAPTCHA_PROVIDER') !== false) {
            return true;
        }
        return (self::hasFrameworkConfig() && config()->has(OmniRecaptchaProvider::NAME))
            || Config::canInitFromConfig();
    }

    private static function hasFrameworkConfig(): bool
    {
        if (!function_exists('config')) {
            return false;
        }
        $container = function_exists('app') ? app() : Container::getInstance();
        return $container && $container->has('config');
    }

    public function verify($response, ?string $remoteIp = null, ?string $userAgent = null): Response
    {
        return $this->getAdapter()->verify(is_string($response) ? $response : '', $remoteIp, $userAgent);
    }

    public function setSiteKey(?string $siteKey)
    {
        $this->siteKey = $siteKey;
        $this->options['site_key'] = $siteKey;
        $this->adapter = null;
        $this->customAdapter = false;
    }

    public function setSecretKey(?string $secretKey)
    {
        $this->secretKey = $secretKey;
        $this->options['secret_key'] = $secretKey;
        $this->adapter = null;
        $this->customAdapter = false;
    }

    public function setClient(?ReCaptcha $client): void
    {
        $this->client = $client;
        if (!$this->customAdapter) {
            $this->adapter = null;
        }
    }

    public function verifyRequest(array|Request|ServerRequestInterface $request, ?string $remoteIp = null, ?string $userAgent = null): Response
    {
        [$data, $remoteIp, $userAgent] = $this->extractRequestData($request, $remoteIp, $userAgent);
        return $this->verify($data[$this->getResponseField()] ?? null, $remoteIp, $userAgent);
    }

    protected function extractRequestData(array|Request|ServerRequestInterface $request, ?string $remoteIp, ?string $userAgent): array
    {
        if ($request instanceof Request) {
            $remoteIp = $remoteIp ?? $request->getClientIp();
            $userAgent = $userAgent ?? $request->headers->get('User-Agent');
            $data = $request->request->all();
            $contentType = explode(';', $request->headers->get('Content-Type', ''))[0];
            if ($request->getFormat(trim($contentType)) === 'json' && $request->getContent() !== '') {
                $data = $request->toArray();
            }
        } elseif ($request instanceof ServerRequestInterface) {
            $remoteIp ??= $request->getServerParams()['REMOTE_ADDR'] ?? null;
            $userAgent ??= $request->getHeaderLine('User-Agent') ?: null;
            $body = $request->getParsedBody();
            $data = (array) $body;
            if ($body === null && strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0])) === 'application/json') {
                $content = (string) $request->getBody();
                if ($content !== '') {
                    $data = (array) json_decode($content, true, 512, JSON_THROW_ON_ERROR);
                }
            }
        } else {
            $data = $request;
        }
        return [$data, $remoteIp, $userAgent];
    }

    public function getResponseField(): string
    {
        return $this->getAdapter()->getResponseField();
    }

    public function render(): string
    {
        return $this->getAdapter()->render();
    }

    private function getAdapter(): AdapterInterface
    {
        if ($this->adapter !== null) {
            return $this->adapter;
        }
        $scoreMode = $this->provider !== 'turnstile' && ($this->options['mode'] ?? 'checkbox') === 'score';
        $action = $scoreMode ? $this->options['action'] : null;
        $score = $scoreMode ? (float) $this->options['minimum_score'] : null;
        if ($this->provider === 'enterprise') {
            return $this->adapter = new EnterpriseAdapter($this->options['project_id'] ?? null, $this->getSiteKey(), $action, $score);
        }
        if ($this->provider === 'turnstile') {
            return $this->adapter = new TurnstileAdapter($this->getSecretKey(), null, $this->getSiteKey());
        }
        return $this->adapter = new RecaptchaAdapter($this->getSecretKey(), $action, $score, null, $this->getSiteKey(), $this->client, function () {
            return $this->getClient();
        });
    }
}
