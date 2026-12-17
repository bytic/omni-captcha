<?php

namespace ByTIC\OmniCaptcha\Adapters\Google;

use RuntimeException;

class GoogleWidget
{
    public static function render(?string $siteKey, ?string $action, bool $enterprise): string
    {
        if ($siteKey === null || $siteKey === '') {
            throw new RuntimeException('Missing CAPTCHA configuration: site_key');
        }
        $escaped = htmlspecialchars($siteKey, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $script = 'https://www.google.com/recaptcha/' . ($enterprise ? 'enterprise.js' : 'api.js');
        if ($action === null) {
            return '<div class="g-recaptcha" data-sitekey="' . $escaped . '"></div>'
                . '<script src="' . $script . '" async defer></script>';
        }
        $key = json_encode($siteKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $action = json_encode($action, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $api = $enterprise ? 'grecaptcha.enterprise' : 'grecaptcha';
        return '<span><input type="hidden" name="g-recaptcha-response">'
            . '<script src="' . $script . '?render=' . rawurlencode($siteKey) . '"></script>'
            . '<script>(function(){const widget=document.currentScript.parentElement,form=widget.closest("form"),input=widget.querySelector("input");'
            . 'if(!form)throw new Error("CAPTCHA must be inside a form");let submitting=false,pending=false;'
            . 'form.addEventListener("submit",function(event){if(submitting){submitting=false;return;}'
            . 'event.preventDefault();if(pending)return;pending=true;const submitter=event.submitter;input.value="";'
            . 'try{' . $api . '.ready(function(){' . $api . '.execute(' . $key . ',{action:' . $action . '})'
            . '.then(function(token){input.value=token;pending=false;submitting=true;form.requestSubmit(submitter || undefined);submitting=false;})'
            . '.catch(function(error){pending=false;submitting=false;form.dispatchEvent(new CustomEvent("captcha-error",{detail:error}));});});}'
            . 'catch(error){pending=false;form.dispatchEvent(new CustomEvent("captcha-error",{detail:error}));}});})();</script></span>';
    }
}
