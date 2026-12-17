<?php

namespace ByTIC\OmniCaptcha\Adapters\GoogleRecaptcha;

use ByTIC\OmniCaptcha\Adapters\AdapterInterface;
use ByTIC\OmniCaptcha\Adapters\Google\GoogleWidget;
use ByTIC\OmniCaptcha\Response;
use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestMethod;
use ReCaptcha\RequestMethod\Post;

class RecaptchaAdapter implements AdapterInterface
{
    private $client;
    private $secret;
    private $transport;
    private $siteKey;
    private $action;
    private $minimumScore;
    private $clientFactory;

    public function __construct(?string $secret, ?string $action = null, ?float $minimumScore = null, ?RequestMethod $transport = null, ?string $siteKey = null, ?ReCaptcha $client = null, ?callable $clientFactory = null)
    {
        $this->secret = $secret;
        $this->transport = $transport;
        $this->client = $client;
        $this->clientFactory = $clientFactory;
        $this->siteKey = $siteKey;
        $this->action = $action;
        $this->minimumScore = $minimumScore;
    }

    public function render(): string
    {
        return GoogleWidget::render($this->siteKey, $this->action, false);
    }

    public function getResponseField(): string
    {
        return 'g-recaptcha-response';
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
                $this->client = new ReCaptcha($this->secret, $this->transport ?? new Post());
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
