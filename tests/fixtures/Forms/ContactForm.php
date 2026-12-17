<?php

namespace ByTIC\OmniCaptcha\Tests\Fixtures\Forms;

use ByTIC\OmniCaptcha\Forms\FomHasRecaptchaTrait;

/**
 * Class ContactForm
 * @package ByTIC\OmniCaptcha\Fixtures\Forms
 */
class ContactForm extends \Nip\Form\AbstractForm
{
    use FomHasRecaptchaTrait;

    public function init()
    {
        parent::init();

        $this->setAttrib('id', 'contact-form');

        $this->addInput('name', 'name', true);

        $this->addButton('send', 'send');

        $this->initRecaptcha();
    }
}
