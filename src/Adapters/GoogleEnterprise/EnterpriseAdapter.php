<?php

namespace ByTIC\OmniCaptcha\Adapters\GoogleEnterprise;

use ByTIC\OmniCaptcha\Adapters\AdapterInterface;
use ByTIC\OmniCaptcha\Adapters\Google\GoogleWidget;
use Google\Cloud\RecaptchaEnterprise\V1\Assessment;
use Google\Cloud\RecaptchaEnterprise\V1\Client\RecaptchaEnterpriseServiceClient;
use Google\Cloud\RecaptchaEnterprise\V1\CreateAssessmentRequest;
use Google\Cloud\RecaptchaEnterprise\V1\Event;
use ByTIC\OmniCaptcha\Response;

class EnterpriseAdapter implements AdapterInterface
{
    private $project;
    private $siteKey;
    private $action;
    private $minimumScore;
    private $assess;
    private $client;

    public function __construct(?string $project, ?string $siteKey, ?string $action, ?float $minimumScore, ?callable $assess = null)
    {
        $this->project = $project;
        $this->siteKey = $siteKey;
        $this->action = $action;
        $this->minimumScore = $minimumScore;
        $this->assess = $assess;
    }

    public function render(): string
    {
        return GoogleWidget::render($this->siteKey, $this->action, true);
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
        if ($this->project === null || $this->project === '') {
            throw new \RuntimeException('Missing CAPTCHA configuration: project_id');
        }
        if ($this->siteKey === null || $this->siteKey === '') {
            throw new \RuntimeException('Missing CAPTCHA configuration: site_key');
        }
        if (!class_exists(RecaptchaEnterpriseServiceClient::class)) {
            throw new \RuntimeException('Enterprise verification requires google/cloud-recaptcha-enterprise; install it with composer require google/cloud-recaptcha-enterprise.');
        }
        $event = (new Event())->setToken($token)->setSiteKey($this->siteKey);
        if ($this->action !== null) {
            $event->setExpectedAction($this->action);
        }
        if ($remoteIp !== null) {
            $event->setUserIpAddress($remoteIp);
        }
        if ($userAgent !== null) {
            $event->setUserAgent($userAgent);
        }
        $request = (new CreateAssessmentRequest())
            ->setParent(RecaptchaEnterpriseServiceClient::projectName($this->project))
            ->setAssessment((new Assessment())->setEvent($event));
        if ($this->assess !== null) {
            $assessment = ($this->assess)($request);
        } else {
            if ($this->client === null) {
                $this->client = new RecaptchaEnterpriseServiceClient();
            }
            $assessment = $this->client->createAssessment($request);
        }
        $properties = $assessment->getTokenProperties();
        if ($properties === null || !$properties->getValid()) {
            return new Response(false, ['invalid-input-response']);
        }
        $action = $properties->getAction();
        $risk = $assessment->getRiskAnalysis();
        $score = $risk === null ? null : $risk->getScore();
        $errors = [];
        if ($this->action !== null && $action !== $this->action) {
            $errors[] = 'action-mismatch';
        }
        if ($this->minimumScore !== null && ($score === null || !is_finite($score) || $score < $this->minimumScore || $score > 1)) {
            $errors[] = 'score-threshold-not-met';
        }
        return new Response(!$errors, $errors, $properties->getHostname(), '', '', $score, $action);
    }
}
