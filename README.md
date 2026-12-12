# Omni CAPTCHA

Provider-independent CAPTCHA verification and form rendering for Google reCAPTCHA, Google Cloud reCAPTCHA Enterprise, and Cloudflare Turnstile. Requires PHP 8.0 or newer.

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

Render the widget inside a standard HTML form and verify the submitted request on the server:

```php
use ByTIC\OmniCaptcha\Captcha;

// Inside the form:
echo Captcha::render();

// In the form handler:
$result = Captcha::verifyRequest($_POST, $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null);
if (!$result->isSuccess()) {
    // Reject the submission; $result->getErrorCodes() provides diagnostic codes.
}
```

Use the same calls with any configured provider. `verify($token, $remoteIp, $userAgent)` is available when the application obtains the token itself. `verifyRequest` reads the selected provider's standard form field and rejects missing or non-string tokens. Pass the client IP only when obtained from a trusted source; the package does not trust forwarded headers automatically.

Score-based widgets obtain a fresh token when the form is submitted. They require JavaScript, `requestSubmit`, and one CAPTCHA widget per form. On a client-side error the form is not submitted and a `captcha-error` event is dispatched on the form. If using a content security policy, permit the relevant provider scripts and the inline initialization script. Custom JavaScript/AJAX submissions must obtain and submit a fresh token themselves.

Invalid tokens, action mismatches, and scores below the configured threshold fail verification. Configuration errors and Enterprise API exceptions are surfaced to the caller. Transport failures produce failed responses or exceptions; they do not count as successful validation.

## Existing integrations

The `ByTIC\GoogleRecaptcha` namespace, `GoogleRecaptcha::getManager()`, and `verify()->isSuccess()` / `getErrorCodes()` remain available. Existing `recaptcha` configuration and `GOOGLE_RECAPTCHA_*` settings continue to initialize the legacy Google manager when no Omni CAPTCHA provider is configured. Setting `CAPTCHA_PROVIDER` or registering an `omni-captcha` configuration selects the new manager for the existing facade as well. To switch widgets without changing provider-specific application code, replace existing widget markup with `Captcha::render()` and use `verifyRequest()` for form submissions.

The Composer package is now `bytic/omni-captcha`; update the application's dependency name when upgrading.
