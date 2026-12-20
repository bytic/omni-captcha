<?php

declare(strict_types=1);

namespace ByTIC\OmniCaptcha\Forms\Elements;

use ByTIC\OmniCaptcha\CaptchaManager;
use Nip\Form\AbstractForm;
use Nip\Form\Elements\AbstractElement;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Request;

final class OmniCaptcha extends AbstractElement
{
    public const NAME = 'omniCaptcha';

    public const ERROR_MESSAGE = 'CAPTCHA verification failed. Please try again.';

    private ?array $request = null;
    private bool $validated = false;

    public function __construct(AbstractForm $form, private readonly CaptchaManager $manager)
    {
        parent::__construct($form);
        $this->setType('html');
        $this->setName(self::NAME);
        $this->setLabel('CAPTCHA');
        $this->setRenderLabel(false);
        $this->setRequired(false);
    }

    // The HTML renderer outputs this value verbatim. Never echo a submitted token.
    public function getValue($requester = 'abstract'): string
    {
        return $this->manager->render();
    }

    public function bindRequest(array $request): void
    {
        $field = $this->manager->getResponseField();
        $this->request = array_intersect_key($request, [$field => true, self::NAME => true]);
        $this->validated = false;
        $this->setErrors([]);
    }

    public function validate(array|Request|ServerRequestInterface|null $request = null): void
    {
        if ($this->validated) {
            return;
        }

        if (!self::verifyRequest($this->manager, $request ?? $this->request ?? $_POST)) {
            $this->addError(self::ERROR_MESSAGE);
        }
        $this->validated = true;
    }

    public static function verifyRequest(CaptchaManager $manager, array|Request|ServerRequestInterface $request): bool
    {
        if (is_array($request) && array_key_exists(self::NAME, $request)) {
            $field = $manager->getResponseField();
            if (!array_key_exists($field, $request)) {
                $request[$field] = $request[self::NAME];
            }
        }

        return $manager->verifyRequest($request)->isSuccess();
    }
}
