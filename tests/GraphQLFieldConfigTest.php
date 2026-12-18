<?php

namespace Teamnovu\Formbuilder\Tests;

use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\Attributes\WithConfig;
use Rebing\GraphQL\Support\Facades\GraphQL;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Form;

// Runs on Statamic before and after 6.44: the GraphQL field config is the frontend's
// contract and must not change when a site moves to Forms 2.
#[WithConfig('statamic.graphql.resources.forms', true, defer: false)]
class GraphQLFieldConfigTest extends TestCase
{
    private const LABEL = [['handle' => 'default', 'value' => 'Label']];

    public function test_field_types_and_config_are_exposed_unchanged(): void
    {
        $config = [
            'upload' => [
                'label' => self::LABEL,
                'max_files' => 2,
                'max_filesize' => 2048,
                'allowed_mimes' => ['.pdf', 'image/png'],
                'container' => 'assets',
                'folder' => 'applications',
            ],
            'choice' => [
                'label' => self::LABEL,
                'placeholder' => [['handle' => 'default', 'value' => 'Bitte wählen']],
                'multiple' => true,
                'options' => [['key' => 'a', 'value' => [['handle' => 'default', 'value' => 'A']]]],
                'floating_label' => false,
            ],
            'name' => [
                'label' => self::LABEL,
                'hide_label' => true,
                'character_limit' => 80,
                'floating_label' => false,
            ],
        ];
        $types = ['upload' => 'input_file_upload', 'choice' => 'input_select', 'name' => 'input_text'];

        Blueprint::setFallback('forms.contract', fn () => Blueprint::makeFromFields(
            collect($config)->map(fn (array $fieldConfig, string $handle) => [
                'type' => $types[$handle],
                'display' => ucfirst($handle),
                'validate' => ['required'],
                ...$fieldConfig,
            ])->all()
        ));
        config(['statamic.forms.forms' => Storage::fake('forms')->path('')]);
        Form::make('contract')->save();

        $result = GraphQL::query('{ form(handle: "contract") { fields { handle type display config } } }');
        $this->assertArrayNotHasKey('errors', $result, json_encode($result['errors'] ?? []));
        $fields = array_column($result['data']['form']['fields'], null, 'handle');

        foreach ($config as $handle => $expected) {
            $this->assertSame($types[$handle], $fields[$handle]['type']);
            $this->assertSame(ucfirst($handle), $fields[$handle]['display']);
            $this->assertEquals($expected, $fields[$handle]['config'], "Config of [{$handle}] changed.");
        }
    }
}
