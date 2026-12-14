<?php

namespace ByTIC\OmniCaptcha;

use JsonSerializable;

class Response implements JsonSerializable
{
    private $success;
    private $errorCodes;
    private $hostname;
    private $challengeTs;
    private $apkPackageName;
    private $score;
    private $action;

    public function __construct(
        bool $success,
        array $errorCodes = [],
        string $hostname = '',
        string $challengeTs = '',
        string $apkPackageName = '',
        ?float $score = null,
        string $action = ''
    ) {
        $this->success = $success;
        $this->errorCodes = $errorCodes;
        $this->hostname = $hostname;
        $this->challengeTs = $challengeTs;
        $this->apkPackageName = $apkPackageName;
        $this->score = $score;
        $this->action = $action;
    }

    public function isSuccess(): bool
    {
        return $this->success;
    }

    public function getErrorCodes(): array
    {
        return $this->errorCodes;
    }

    public function getHostname(): string
    {
        return $this->hostname;
    }

    public function getChallengeTs(): string
    {
        return $this->challengeTs;
    }

    public function getApkPackageName(): string
    {
        return $this->apkPackageName;
    }

    public function getScore(): ?float
    {
        return $this->score;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function toArray(): array
    {
        return [
            'success' => $this->isSuccess(),
            'error-codes' => $this->getErrorCodes(),
            'hostname' => $this->getHostname(),
            'challenge_ts' => $this->getChallengeTs(),
            'apk_package_name' => $this->getApkPackageName(),
            'score' => $this->getScore(),
            'action' => $this->getAction(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
