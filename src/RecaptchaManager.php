<?php

namespace ByTIC\GoogleRecaptcha;

use ByTIC\GoogleRecaptcha\Config\Traits\HasParamsTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * Class RecaptchaManager
 * @package ByTIC\GoogleRecaptcha
 */
class RecaptchaManager
{
    use HasParamsTrait;
    use Manager\Traits\HasConfigTrait;
    use Manager\Traits\HasClientTrait;

    /**
     * @param $response
     * @return \ReCaptcha\Response
     */
    public function verify($response)
    {
        return $this->getClient()->verify($response);
    }

    public function getResponseField(): string
    {
        return 'g-recaptcha-response';
    }

    public function verifyRequest(array|Request $request, ?string $remoteIp = null, ?string $userAgent = null)
    {
        [$data, $remoteIp] = $this->extractRequestData($request, $remoteIp, $userAgent);
        $token = $data[$this->getResponseField()] ?? null;
        return $this->getClient()->verify(is_string($token) ? $token : '', $remoteIp);
    }

    protected function extractRequestData(array|Request $request, ?string $remoteIp, ?string $userAgent): array
    {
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
        return [$data, $remoteIp, $userAgent];
    }
}