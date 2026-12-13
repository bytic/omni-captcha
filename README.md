# Omni CAPTCHA

Provider-independent CAPTCHA verification and form rendering for Google reCAPTCHA, Google Cloud reCAPTCHA Enterprise, and Cloudflare Turnstile. Requires PHP 8.2 or newer.

```bash
composer require bytic/omni-captcha
```

## Configuration

Select `recaptcha`, `enterprise`, or `turnstile` with `CAPTCHA_PROVIDER`. The defaults are in [config/omni-captcha.php](config/omni-captcha.php). Copy that file to your application's configuration directory as `omni-captcha.php`, or configure these environment variables:

| Provider | Required settings |
| --- | --- |
| `recaptcha` | `GOOGLE_RECAPTCHA_SITE_KEY`, `GOOGLE_RECAPTCHA_SECRET_KEY` |
| `enterprise` | `GOOGLE_RECAPTCHA_SITE_KEY`, `GOOGLE_CLOUD_PROJECT`, Google Application Default Credentials |
| `turnstile` | `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` |

For Google providers, `GOOGLE_RECAPTCHA_MODE` is `checkbox` or `score` (defaults to `checkbox` for reCAPTCHA and `score` for Enterprise). Score-based keys also require `GOOGLE_RECAPTCHA_ACTION` and `GOOGLE_RECAPTCHA_MINIMUM_SCORE` (a number from 0 to 1). The expected action must match the action for the protected form. Checkbox keys do not use these settings.

`CAPTCHA_ENABLED` controls `isEnabled()` and defaults to true (falling back to `GOOGLE_RECAPTCHA_ENABLED` when present). As with the legacy manager, it does not bypass verification; the application must explicitly decide whether to require a CAPTCHA.

For Enterprise, grant the application identity permission to create assessments, enable the reCAPTCHA Enterprise API, and configure [Application Default Credentials](https://cloud.google.com/docs/authentication/application-default-credentials). Do not expose credentials or secret keys to the browser.

Applications using the Nip container can register `ByTIC\GoogleRecaptcha\GoogleRecaptchaProvider` and resolve the manager as `captcha`. The application configuration repository may override the `omni-captcha` configuration array. Explicit construction is also available:

```php
use ByTIC\OmniCaptcha\CaptchaManager;

$manager = new CaptchaManager([
    'provider' => 'turnstile',
    'providers' => [
        'turnstile' => ['site_key' => 'site-key', 'secret_key' => 'secret-key'],
    ],
]);
```

## Usage

Render the widget inside a standard HTML form and verify the Symfony request on the server:

```php
use ByTIC\OmniCaptcha\Captcha;

// Inside the form:
echo Captcha::render();

// In the form handler, where $request is a Symfony HttpFoundation Request:
$result = Captcha::verifyRequest($request);
if (!$result->isSuccess()) {
    // Reject the submission; $result->getErrorCodes() provides diagnostic codes.
}
```

Use the same calls with any configured provider. `verifyRequest()` accepts a Symfony request with form or JSON data, or an array such as `$_POST`; it reads the selected provider's standard field and rejects missing or non-string tokens. For Symfony requests, the client IP and user agent are taken from the request; configure Symfony trusted proxies before relying on forwarded headers. Malformed JSON raises a Symfony exception. Array callers may supply a trusted IP and user agent as the second and third arguments. `verify($token, $remoteIp, $userAgent)` is available when the application obtains the token itself.

Both methods return an extensible `ByTIC\OmniCaptcha\Response`, independent of the provider, with `isSuccess()`, `getErrorCodes()`, `getHostname()`, `getAction()`, `getScore()`, and `toArray()`. The response also preserves `getChallengeTs()` and `getApkPackageName()` for existing integrations. Provider-specific values may be empty or null when unavailable. Custom adapters implement `Adapters\AdapterInterface` and may return a subclass of this response.

Provider implementations live under `Adapters/GoogleRecaptcha`, `Adapters/GoogleEnterprise`, and `Adapters/CloudflareTurnstile`; the site-verification transport is shared.

Score-based widgets obtain a fresh token when the form is submitted. They require JavaScript, `requestSubmit`, and one CAPTCHA widget per form. On a client-side error the form is not submitted and a `captcha-error` event is dispatched on the form. If using a content security policy, permit the relevant provider scripts and the inline initialization script. Custom JavaScript/AJAX submissions must obtain and submit a fresh token themselves.

Invalid tokens, action mismatches, and scores below the configured threshold fail verification. Configuration errors and Enterprise API exceptions are surfaced to the caller. Transport failures produce failed responses or exceptions; they do not count as successful validation.

## Existing integrations

The `ByTIC\GoogleRecaptcha` namespace, `GoogleRecaptcha::getManager()`, and `verify()->isSuccess()` / `getErrorCodes()` remain available. Existing `recaptcha` configuration and `GOOGLE_RECAPTCHA_*` settings continue to initialize the legacy Google manager when no Omni CAPTCHA provider is configured. Setting `CAPTCHA_PROVIDER` or registering an `omni-captcha` configuration selects the new manager for the existing facade as well. To switch widgets without changing provider-specific application code, replace existing widget markup with `Captcha::render()` and use `verifyRequest()` for form submissions.

The legacy manager still returns `ReCaptcha\Response`. The Omni CAPTCHA manager returns its generic response instead, including when accessed through the legacy facade; migrate any code that type-hints the Google response when enabling an Omni CAPTCHA provider.

For reCAPTCHA, the Omni CAPTCHA manager reuses `getClient()` / `setClient()` and preserves configured hostname checks. As with the legacy manager, changing the secret does not replace an initialized client; use `setClient()` with a replacement client and reapply its verification checks when rotating credentials.

The Composer package is now `bytic/omni-captcha`; update the application's dependency name when upgrading.
