<?php

namespace Teamnovu\Formbuilder\Tests;

use Statamic\Facades\User;
use Teamnovu\Formbuilder\Fieldtypes\TranslatableBard;

class TranslatableBardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::make()
            ->id('translatable-bard-test-user')
            ->email('editor@example.com')
            ->data(['preferences' => ['locale' => 'de']])
            ->makeSuper());
    }

    public function test_editor_buttons_default_to_bold_italic_and_link(): void
    {
        $meta = app(TranslatableBard::class)->preload();

        $this->assertSame(['bold', 'italic', 'anchor'], $meta['bardConfig']['buttons']);
    }

    public function test_editor_buttons_come_from_config(): void
    {
        config(['formbuilder.translatable_bard_buttons' => ['bold', 'unorderedlist']]);

        $meta = app(TranslatableBard::class)->preload();

        $this->assertSame(['bold', 'unorderedlist'], $meta['bardConfig']['buttons']);
    }
}
