<?php

namespace ByTIC\OmniCaptcha\Adapters;

use ReCaptcha\ReCaptcha;
use ReCaptcha\RequestMethod;
use ReCaptcha\RequestMethod\Post;
use ReCaptcha\Response;

class SiteVerifyAdapter implements AdapterInterface
{
    private $client;
    private $action;
    private $minimumScore;

    public function __construct(string $secret, bool $turnstile = false, ?string $action = null, ?float $minimumScore = null, ?RequestMethod $transport = null)
    {
        $this->client = new ReCaptcha($secret, $transport ?? ($turnstile
            ? new Post('https://challenges.cloudflare.com/turnstile/v0/siteverify')
            : new Post()));
        $this->action = $action;
        $this->minimumScore = $minimumScore;
    }

    public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response
    {
        $result = $this->client->verify($token, $remoteIp);
        if (!$result->isSuccess() || $this->minimumScore === null) {
            return $result;
        }

        $errors = [];
        if ($result->getAction() !== $this->action) {
            $errors[] = 'action-mismatch';
        }
        $score = $result->getScore();
        if ($score === null || !is_finite($score) || $score < $this->minimumScore || $score > 1) {
            $errors[] = 'score-threshold-not-met';
        }
        return $errors ? new Response(false, $errors, $result->getHostname(), $result->getChallengeTs(), '', $score, $result->getAction()) : $result;
    }
}
