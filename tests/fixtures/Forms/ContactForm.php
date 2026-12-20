<?php

namespace ByTIC\OmniCaptcha\Tests\Fixtures\Forms;

use ByTIC\OmniCaptcha\Forms\FormHasCaptchaTrait;

/**
 * Class ContactForm
 * @package ByTIC\OmniCaptcha\Fixtures\Forms
 */
class ContactForm extends \Nip\Form\AbstractForm
{
    use FormHasCaptchaTrait;

    public function init()
    {
        parent::init();

        $this->setMethod('post');
        $this->setAttrib('id', 'contact-form');

        $this->addInput('name', 'name', true);

        $this->addButton('send', 'send');

        $this->initOmniCaptcha();
    }
}
