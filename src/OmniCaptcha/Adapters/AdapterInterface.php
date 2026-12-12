<?php

namespace ByTIC\OmniCaptcha\Adapters;

use ByTIC\OmniCaptcha\Response;

interface AdapterInterface
{
    public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response;
}
