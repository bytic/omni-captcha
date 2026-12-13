<?php

namespace ByTIC\OmniCaptcha\Adapters;

use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestMethod;
use ReCaptcha\RequestMethod\Post;
use ByTIC\OmniCaptcha\Response;

class SiteVerifyAdapter implements AdapterInterface
{
    private $client;
    private $action;
    private $minimumScore;

    public function __construct(string $secret, bool $turnstile = false, ?string $action = null, ?float $minimumScore = null, ?RequestMethod $transport = null, ?ReCaptcha $client = null)
    {
        $this->client = $client ?? new ReCaptcha($secret, $transport ?? ($turnstile
            ? new Post('https://challenges.cloudflare.com/turnstile/v0/siteverify')
            : new Post()));
        $this->action = $action;
        $this->minimumScore = $minimumScore;
    }

    public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response
    {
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
