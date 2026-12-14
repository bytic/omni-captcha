<?php

return [
    'enabled' => getenv(\ByTIC\OmniCaptcha\Config\ConfigEnv::ENABLED, true),
    'site_key' => getenv(\ByTIC\OmniCaptcha\Config\ConfigEnv::SITE_KEY),
    'secret_key' => getenv(\ByTIC\OmniCaptcha\Config\ConfigEnv::SECRET_KEY),
];
