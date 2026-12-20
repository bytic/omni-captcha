# Omni CAPTCHA

Provider-independent CAPTCHA verification and form rendering for Google reCAPTCHA, Google Cloud reCAPTCHA Enterprise, and Cloudflare Turnstile. Requires PHP 8.2 or newer.

```bash
composer require bytic/omni-captcha
```

Install the SDK for the provider you use:

```bash
# Google reCAPTCHA
composer require google/recaptcha

# Google Cloud reCAPTCHA Enterprise
composer require google/cloud-recaptcha-enterprise

# Cloudflare Turnstile
composer require guzzlehttp/guzzle
```

The Turnstile adapter verifies tokens directly with Cloudflare using Guzzle; it does not require a Google SDK. Rendering widgets does not require the provider SDK.

## Configuration

Select `recaptcha`, `enterprise`, or `turnstile` with `CAPTCHA_PROVIDER`. The defaults are in [config/omni-captcha.php](config/omni-captcha.php). Copy that file to your application's configuration directory as `omni-captcha.php`, or configure these environment variables:

| Provider | Required settings |
| --- | --- |
| `recaptcha` | `GOOGLE_RECAPTCHA_SITE_KEY`, `GOOGLE_RECAPTCHA_SECRET_KEY` |
| `enterprise` | `GOOGLE_RECAPTCHA_SITE_KEY`, `GOOGLE_CLOUD_PROJECT`, Google Application Default Credentials |
| `turnstile` | `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` |

For Google providers, `GOOGLE_RECAPTCHA_MODE` is `checkbox` or `score` (defaults to `checkbox` for reCAPTCHA and `score` for Enterprise). Score-based keys also require `GOOGLE_RECAPTCHA_ACTION` and `GOOGLE_RECAPTCHA_MINIMUM_SCORE` (a number from 0 to 1). The expected action must match the action for the protected form. Checkbox keys do not use these settings.

`CAPTCHA_ENABLED` controls `isEnabled()` and defaults to true (falling back to `GOOGLE_RECAPTCHA_ENABLED` when present). It does not bypass verification; the application must explicitly decide whether to require a CAPTCHA.

For Enterprise, grant the application identity permission to create assessments, enable the reCAPTCHA Enterprise API, and configure [Application Default Credentials](https://cloud.google.com/docs/authentication/application-default-credentials). Do not expose credentials or secret keys to the browser.

`ByTIC\OmniCaptcha\Utility\Captcha` is the static facade and manager registry. The original `ByTIC\OmniCaptcha\Captcha` facade shares the same manager. Applications using the Nip container can register `ByTIC\OmniCaptcha\OmniRecaptchaProvider` and resolve the same manager as `captcha` or the legacy `recaptcha` service. The application configuration repository may override the `omni-captcha` configuration array. Explicit construction is also available:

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
use ByTIC\OmniCaptcha\Utility\Captcha;

// Inside the form:
echo Captcha::render();

// In the form handler, where $request is a Symfony HttpFoundation Request:
$result = Captcha::verifyRequest($request);
if (!$result->isSuccess()) {
    // Reject the submission; $result->getErrorCodes() provides diagnostic codes.
}
```

Use the same calls with any configured provider. `verifyRequest()` accepts a Symfony request, a PSR-7 server request (including Nip’s `PsrRequest`), or an array such as `$_POST`. It reads the selected provider's standard field and rejects missing or non-string tokens. For Symfony requests, the client IP and user agent are taken from the request; configure Symfony trusted proxies before relying on forwarded headers. PSR-7 requests use the parsed body, falling back to raw JSON for `application/json` when the parsed body is null. Client details come from `REMOTE_ADDR` and `User-Agent`. Malformed raw JSON raises an exception. Array callers may supply a trusted IP and user agent as the second and third arguments. `verify($token, $remoteIp, $userAgent)` is available when the application obtains the token itself.

Both methods return an extensible `ByTIC\OmniCaptcha\Response`, independent of the provider, with `isSuccess()`, `getErrorCodes()`, `getHostname()`, `getAction()`, `getScore()`, and `toArray()`. The response also preserves `getChallengeTs()` and `getApkPackageName()` for existing integrations. Provider-specific values may be empty or null when unavailable. Custom adapters implement `Adapters\AdapterInterface` and may return a subclass of this response.

The manager delegates widget rendering, response-field selection, and verification to the configured adapter.

Provider implementations live under `Adapters/GoogleRecaptcha`, `Adapters/GoogleEnterprise`, and `Adapters/CloudflareTurnstile`; shared Google rendering code lives under `Adapters/Google`.

For ByTIC (Nip) forms, use `ByTIC\OmniCaptcha\Forms\FormHasCaptchaTrait`. Call `$this->initOmniCaptcha()` in `init()` to register the widget as `omniCaptcha` for every provider. The form renderer includes it automatically.

ByTIC renders and validates the element automatically. Call `$form->validate()` as usual. If you override `processValidation()`, call `parent::processValidation()` so ByTIC validates the elements. Failed verification adds an error under `omniCaptcha`.

Score-based widgets obtain a fresh token when the form is submitted. They require JavaScript, `requestSubmit`, and one CAPTCHA widget per form. On a client-side error the form is not submitted and a `captcha-error` event is dispatched on the form. If using a content security policy, permit the relevant provider scripts and the inline initialization script. Custom JavaScript/AJAX submissions must obtain and submit a fresh token themselves.

Invalid tokens, action mismatches, and scores below the configured threshold fail verification. Configuration errors and Enterprise API exceptions are surfaced to the caller. Transport failures produce failed responses or exceptions; they do not count as successful validation.

## Existing integrations

The PHP namespace has changed from `ByTIC\GoogleRecaptcha` to `ByTIC\OmniCaptcha`; update application imports when upgrading. Existing `recaptcha` configuration and `GOOGLE_RECAPTCHA_*` settings continue to initialize the unified manager with the Google reCAPTCHA adapter when no Omni CAPTCHA provider is configured. Setting `CAPTCHA_PROVIDER` or registering an `omni-captcha` configuration selects the configured adapter through the same manager. To switch widgets without changing provider-specific application code, replace existing widget markup with `Captcha::render()` and use `verifyRequest()` for form submissions.

`RecaptchaManager` has been consolidated into the single `CaptchaManager`; update imports and type hints accordingly. Both legacy reCAPTCHA configuration and provider-specific configuration initialize this same manager, which always returns the generic `ByTIC\OmniCaptcha\Response`. Migrate any code that type-hints `ReCaptcha\Response`.

Replace uses of `ByTIC\OmniCaptcha\Utility\OmniCaptcha` with the `Captcha` facade.

Existing forms using `FomHasRecaptchaTrait`, `initRecaptcha()`, and `processValidationRecaptcha()` continue to accept the legacy `recaptchaResponse` field as well as the configured provider's native field. New forms can use `FormHasCaptchaTrait` instead.

For reCAPTCHA, the manager reuses `getClient()` / `setClient()` and preserves configured hostname checks. Changing the secret does not replace an initialized client; use `setClient()` with a replacement client and reapply its verification checks when rotating credentials.

The Composer package is now `bytic/omni-captcha`; update the application's dependency name when upgrading.
