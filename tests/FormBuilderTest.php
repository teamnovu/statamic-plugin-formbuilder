<?php

namespace Teamnovu\Formbuilder\Tests;

use Facades\Statamic\Forms\Fields\FormFieldtypeRepository;
use Illuminate\Support\Facades\Storage;
use Statamic\Facades\Form;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Statamic\Forms\Fields\FormFieldtype;
use Statamic\Forms\Fieldtypes\Fallback;
use Teamnovu\Formbuilder\Tests\Fixtures\SiteRadioButtons;

class FormBuilderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresForms2();

        config(['statamic.forms.forms' => Storage::fake('forms')->path('')]);

        $this->actingAs(User::make()->id('admin')->email('admin@example.test')->makeSuper());
    }

    public function test_fields_with_options_can_be_saved_in_the_form_builder(): void
    {
        Form::make('contact')->save();

        $this->patchJson(cp_route('forms.builder.update', 'contact'), [
            'pages' => [[
                '_id' => 'page_1',
                'sections' => [[
                    'fields' => [
                        $this->inlineField('choice', 'input_radio_buttons', [
                            'display' => 'Choice',
                            'options' => $this->optionRows(),
                        ]),
                        $this->inlineField('cv', 'input_file_upload', [
                            'display' => 'CV',
                            'max_files' => 3,
                            'allowed_mimes' => ['.pdf'],
                        ]),
                    ],
                ]],
            ]],
        ])->assertOk();

        $fields = Form::find('contact')->blueprint()->fields();

        $this->assertSame(
            $this->optionRows(),
            collect($fields->get('choice')->get('options'))->map(fn (array $row) => collect($row)->only(['key', 'text'])->all())->all()
        );
        $this->assertSame(3, $fields->get('cv')->get('max_files'));
        $this->assertSame(['.pdf'], $fields->get('cv')->get('allowed_mimes'));
    }

    public function test_fields_with_options_can_be_opened_in_the_form_builder(): void
    {
        Form::make('contact')->save();

        $response = $this->postJson(cp_route('forms.builder.fields.edit', 'contact'), [
            'type' => 'input_radio_buttons',
            'values' => ['display' => 'Choice', 'options' => $this->optionRows()],
        ]);

        $response->assertOk();
        $this->assertSame('a', $response->json('values.options.0.key'));
    }

    public function test_fieldtypes_derived_from_formbuilder_fieldtypes_can_be_saved_in_the_form_builder(): void
    {
        SiteRadioButtons::register();
        Form::make('contact')->save();

        $this->patchJson(cp_route('forms.builder.update', 'contact'), [
            'pages' => [[
                '_id' => 'page_1',
                'sections' => [[
                    'fields' => [
                        $this->inlineField('choice', 'site_radio_buttons', [
                            'display' => 'Choice',
                            'options' => $this->optionRows(),
                        ]),
                    ],
                ]],
            ]],
        ])->assertOk();

        $this->assertCount(2, Form::find('contact')->blueprint()->field('choice')->get('options'));
    }

    public function test_each_formbuilder_fieldtype_has_its_own_config_fields(): void
    {
        $this->assertFalse(FormFieldtypeRepository::find('input_text')->configFields()->has('max_files'));
        $this->assertTrue(FormFieldtypeRepository::find('input_file_upload')->configFields()->has('max_files'));
    }

    public function test_config_fields_added_to_statamics_fallback_fieldtype_reach_formbuilder_fieldtypes(): void
    {
        Fallback::appendConfigField('formbuilder_test_extra', ['type' => 'text']);

        try {
            $fieldtype = FormFieldtypeRepository::find('input_text');

            $this->assertTrue($fieldtype->configFields()->has('formbuilder_test_extra'));
            $this->assertSame('fallback', $fieldtype->handle());
        } finally {
            \Closure::bind(static function (): void {
                unset(self::$extraConfigFields[Fallback::class]['formbuilder_test_extra']);
            }, null, FormFieldtype::class)();
        }
    }

    private function inlineField(string $handle, string $fieldtype, array $config): array
    {
        return [
            '_id' => $handle,
            'type' => 'inline',
            'fieldtype' => $fieldtype,
            'handle' => $handle,
            'config' => ['type' => $fieldtype, ...$config],
        ];
    }

    private function optionRows(): array
    {
        $site = Site::default()->handle();

        return [
            ['key' => 'a', 'text' => [['handle' => $site, 'value' => '<p>A</p>']]],
            ['key' => 'b', 'text' => [['handle' => $site, 'value' => '<p>B</p>']]],
        ];
    }
}
