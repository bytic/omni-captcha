<?php

namespace ByTIC\OmniCaptcha\Adapters;

use ReCaptcha\Response;

interface AdapterInterface
{
    public function verify(string $token, ?string $remoteIp = null, ?string $userAgent = null): Response;
}
