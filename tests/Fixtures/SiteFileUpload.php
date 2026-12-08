<?php

namespace Teamnovu\Formbuilder\Tests\Fixtures;

use Teamnovu\Formbuilder\Fieldtypes\InputFileUpload;

// An upload fieldtype a site derives from the formbuilder's.
class SiteFileUpload extends InputFileUpload
{
    protected static $handle = 'site_file_upload';
}
