<?php

namespace ByTIC\OmniCaptcha\Adapters;

use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestMethod;
use ReCaptcha\RequestMethod\Post;
use ByTIC\OmniCaptcha\Response;

class SiteVerifyAdapter
{
    private $client;
    private $secret;
    private $transport;
    private $turnstile;
    private $action;
    private $minimumScore;
    private $clientFactory;

    public function __construct(?string $secret, bool $turnstile = false, ?string $action = null, ?float $minimumScore = null, ?RequestMethod $transport = null, ?ReCaptcha $client = null, ?callable $clientFactory = null)
    {
        $this->secret = $secret;
        $this->transport = $transport;
        $this->turnstile = $turnstile;
        $this->client = $client;
        $this->clientFactory = $clientFactory;
        $this->action = $action;
        $this->minimumScore = $minimumScore;
    }

    public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response
    {
        if ($token === '') {
            return new Response(false, ['missing-input-response']);
        }
        if ($this->client === null) {
            if ($this->secret === null || $this->secret === '') {
                throw new \RuntimeException('Missing CAPTCHA configuration: secret_key');
            }
            if (!class_exists(ReCaptcha::class)) {
                throw new \RuntimeException('CAPTCHA verification requires google/recaptcha; install it with composer require google/recaptcha.');
            }
            if ($this->clientFactory !== null) {
                $this->client = ($this->clientFactory)();
            } else {
                $transport = $this->transport ?? ($this->turnstile
                    ? new Post('https://challenges.cloudflare.com/turnstile/v0/siteverify')
                    : new Post());
                $this->client = new ReCaptcha($this->secret, $transport);
            }
        }
        $result = $this->client->verify($token, $remoteIp);
        $errors = $result->getErrorCodes();
        $score = $result->getScore();
        if ($result->isSuccess() && $this->minimumScore !== null) {
            if ($result->getAction() !== $this->action) {
                $errors[] = 'action-mismatch';
            }
            if ($score === null || !is_finite($score) || $score < $this->minimumScore || $score > 1) {
                $errors[] = 'score-threshold-not-met';
            }
        }
        return new Response(
            $result->isSuccess() && !$errors,
            $errors,
            $result->getHostname() ?? '',
            $result->getChallengeTs() ?? '',
            $result->getApkPackageName() ?? '',
            $score,
            $result->getAction() ?? ''
        );
    }
}
