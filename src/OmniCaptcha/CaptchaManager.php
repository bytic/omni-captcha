<?php

namespace ByTIC\OmniCaptcha;

use ByTIC\GoogleRecaptcha\RecaptchaManager;
use ByTIC\OmniCaptcha\Adapters\AdapterInterface;
use ByTIC\OmniCaptcha\Adapters\CloudflareTurnstile\TurnstileAdapter;
use ByTIC\OmniCaptcha\Adapters\GoogleEnterprise\EnterpriseAdapter;
use ByTIC\OmniCaptcha\Adapters\GoogleRecaptcha\RecaptchaAdapter;
use InvalidArgumentException;
use Nip\Container\Container;
use ReCaptcha\ReCaptcha;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;

class CaptchaManager extends RecaptchaManager
{
    private $provider;
    private $options;
    private $adapter;
    private $customAdapter = false;

    public function __construct(array $config, ?AdapterInterface $adapter = null)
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
        $defaults = require dirname(__DIR__, 2) . '/config/omni-captcha.php';
        if (self::hasFrameworkConfig()) {
            $config = config();
            if ($config->has('omni-captcha')) {
                $overrides = $config->get('omni-captcha');
                if (is_object($overrides) && method_exists($overrides, 'toArray')) {
                    $overrides = $overrides->toArray();
                }
                if (!is_array($overrides)) {
                    throw new InvalidArgumentException('CAPTCHA configuration must be an array.');
                }
                return new self(array_replace_recursive($defaults, $overrides));
            }
        }
        return new self($defaults);
    }

    public static function isConfigured(): bool
    {
        if (isset($_ENV['CAPTCHA_PROVIDER']) || getenv('CAPTCHA_PROVIDER') !== false) {
            return true;
        }
        return self::hasFrameworkConfig() && config()->has('omni-captcha');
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
        if (!is_string($response) || $response === '') {
            return new Response(false, ['missing-input-response']);
        }
        return $this->getAdapter()->verify($response, $remoteIp, $userAgent);
    }

    public function setSiteKey(?string $siteKey)
    {
        parent::setSiteKey($siteKey);
        $this->options['site_key'] = $siteKey;
        $this->adapter = null;
        $this->customAdapter = false;
    }

    public function setSecretKey(?string $secretKey)
    {
        parent::setSecretKey($secretKey);
        $this->options['secret_key'] = $secretKey;
        $this->adapter = null;
        $this->customAdapter = false;
    }

    public function setClient(?ReCaptcha $client): void
    {
        parent::setClient($client);
        if (!$this->customAdapter) {
            $this->adapter = null;
        }
    }

    public function verifyRequest(array|Request $request, ?string $remoteIp = null, ?string $userAgent = null): Response
    {
        $field = $this->provider === 'turnstile' ? 'cf-turnstile-response' : 'g-recaptcha-response';
        if ($request instanceof Request) {
            $remoteIp = $remoteIp ?? $request->getClientIp();
            $userAgent = $userAgent ?? $request->headers->get('User-Agent');
            $data = $request->request->all();
            $contentType = explode(';', $request->headers->get('Content-Type', ''))[0];
            if ($request->getFormat(trim($contentType)) === 'json' && $request->getContent() !== '') {
                $data = $request->toArray();
            }
        } else {
            $data = $request;
        }
        return $this->verify($data[$field] ?? null, $remoteIp, $userAgent);
    }

    public function render(): string
    {
        $siteKey = $this->requireOption('site_key');
        $escaped = htmlspecialchars($siteKey, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($this->provider === 'turnstile') {
            return '<div class="cf-turnstile" data-sitekey="' . $escaped . '"></div>'
                . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
        }
        $enterprise = $this->provider === 'enterprise';
        $script = 'https://www.google.com/recaptcha/' . ($enterprise ? 'enterprise.js' : 'api.js');
        if (($this->options['mode'] ?? 'checkbox') === 'checkbox') {
            return '<div class="g-recaptcha" data-sitekey="' . $escaped . '"></div>'
                . '<script src="' . $script . '" async defer></script>';
        }
        $key = json_encode($siteKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $action = json_encode($this->options['action'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $api = $enterprise ? 'grecaptcha.enterprise' : 'grecaptcha';
        return '<span><input type="hidden" name="g-recaptcha-response">'
            . '<script src="' . $script . '?render=' . rawurlencode($siteKey) . '"></script>'
            . '<script>(function(){const widget=document.currentScript.parentElement,form=widget.closest("form"),input=widget.querySelector("input");'
            . 'if(!form)throw new Error("CAPTCHA must be inside a form");let submitting=false,pending=false;'
            . 'form.addEventListener("submit",function(event){if(submitting){submitting=false;return;}'
            . 'event.preventDefault();if(pending)return;pending=true;const submitter=event.submitter;input.value="";'
            . 'try{' . $api . '.ready(function(){' . $api . '.execute(' . $key . ',{action:' . $action . '})'
            . '.then(function(token){input.value=token;pending=false;submitting=true;form.requestSubmit(submitter || undefined);submitting=false;})'
            . '.catch(function(error){pending=false;submitting=false;form.dispatchEvent(new CustomEvent("captcha-error",{detail:error}));});});}'
            . 'catch(error){pending=false;form.dispatchEvent(new CustomEvent("captcha-error",{detail:error}));}});})();</script></span>';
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
            return $this->adapter = new EnterpriseAdapter($this->requireOption('project_id'), $this->requireOption('site_key'), $action, $score);
        }
        if ($this->provider === 'turnstile') {
            return $this->adapter = new TurnstileAdapter($this->requireOption('secret_key'));
        }
        $secret = $this->client === null ? $this->requireOption('secret_key') : ($this->getSecretKey() ?? '');
        return $this->adapter = new RecaptchaAdapter($secret, $action, $score, null, $this->getClient());
    }

    private function requireOption(string $name): string
    {
        $value = $this->options[$name] ?? null;
        if (!is_string($value) || $value === '') {
            throw new RuntimeException('Missing CAPTCHA configuration: ' . $name);
        }
        return $value;
    }
}
