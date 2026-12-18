<?php

namespace Teamnovu\Formbuilder\Tests\Fixtures;

use Teamnovu\Formbuilder\Fieldtypes\InputRadioButtons;

// A fieldtype a site derives from a formbuilder fieldtype.
class SiteRadioButtons extends InputRadioButtons
{
    protected static $handle = 'site_radio_buttons';
}
