<?php

namespace ByTIC\OmniCaptcha\Adapters\CloudflareTurnstile;

use ByTIC\OmniCaptcha\Adapters\AdapterInterface;
use ByTIC\OmniCaptcha\Response;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use RuntimeException;
use UnexpectedValueException;

class TurnstileAdapter implements AdapterInterface
{
    private $secret;
    private $client;
    private $siteKey;

    public function __construct(?string $secret, ?ClientInterface $client = null, ?string $siteKey = null)
    {
        $this->secret = $secret;
        $this->client = $client;
        $this->siteKey = $siteKey;
    }

    public function render(): string
    {
        if ($this->siteKey === null || $this->siteKey === '') {
            throw new RuntimeException('Missing CAPTCHA configuration: site_key');
        }
        $siteKey = htmlspecialchars($this->siteKey, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<div class="cf-turnstile" data-sitekey="' . $siteKey . '"></div>'
            . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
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
        if ($this->secret === null || $this->secret === '') {
            throw new RuntimeException('Missing CAPTCHA configuration: secret_key');
        }
        if ($this->client === null) {
            if (!class_exists(Client::class)) {
                throw new RuntimeException('Turnstile verification requires guzzlehttp/guzzle; install it with composer require guzzlehttp/guzzle.');
            }
            $this->client = new Client();
        }
        $payload = ['secret' => $this->secret, 'response' => $token];
        if ($remoteIp !== null) {
            $payload['remoteip'] = $remoteIp;
        }
        $httpResponse = $this->client->request('POST', 'https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'json' => $payload,
            'timeout' => 30,
            'connect_timeout' => 10,
        ]);
        if ($httpResponse->getStatusCode() < 200 || $httpResponse->getStatusCode() >= 300) {
            throw new RuntimeException('Turnstile verification returned HTTP ' . $httpResponse->getStatusCode() . '.');
        }
        try {
            $result = json_decode((string) $httpResponse->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new UnexpectedValueException('Turnstile returned invalid JSON.', 0, $exception);
        }
        if (!is_array($result) || !isset($result['success']) || !is_bool($result['success'])) {
            throw new UnexpectedValueException('Turnstile returned an invalid verification response.');
        }
        $errors = $result['error-codes'] ?? [];
        if (!is_array($errors) || count(array_filter($errors, 'is_string')) !== count($errors)) {
            throw new UnexpectedValueException('Turnstile returned invalid error codes.');
        }
        if ($result['success'] && $errors) {
            throw new UnexpectedValueException('Turnstile returned conflicting verification results.');
        }
        if (!$result['success'] && !$errors) {
            $errors = ['unknown-error'];
        }
        return new Response(
            $result['success'],
            array_values($errors),
            is_string($result['hostname'] ?? null) ? $result['hostname'] : '',
            is_string($result['challenge_ts'] ?? null) ? $result['challenge_ts'] : '',
            '',
            null,
            is_string($result['action'] ?? null) ? $result['action'] : ''
        );
    }
}
