<?php

namespace Teamnovu\Formbuilder\Tests;

use Facades\Statamic\Fields\FieldtypeRepository;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Statamic\Facades\Form;
use Statamic\GraphQL\TypeRegistrar as StatamicTypeRegistrar;
use Statamic\Http\Controllers\CP\Forms\FormsController as StatamicFormsController;
use Teamnovu\Formbuilder\Fieldtypes\InputText;
use Teamnovu\Formbuilder\GraphQL\TypeRegistrar;
use Teamnovu\Formbuilder\Http\Controllers\CP\FormsController;
use Teamnovu\Formbuilder\Jobs\SendFormEmail;

class AddonRegistrationTest extends TestCase
{
    public function test_it_registers_the_formbuilder_integrations(): void
    {
        $this->assertInstanceOf(TypeRegistrar::class, app(StatamicTypeRegistrar::class));
        $this->assertSame(SendFormEmail::class, config('statamic.forms.send_email_job'));
        $this->assertSame(InputText::class, FieldtypeRepository::classes()->get('input_text'));
        $this->assertTrue(view()->exists('formbuilder::emails.submission'));
    }

    public function test_it_registers_the_legacy_form_integrations(): void
    {
        $this->requiresLegacyForms();

        $this->assertInstanceOf(FormsController::class, app(StatamicFormsController::class));
        $this->assertTrue(Route::has('statamic.cp.forms.email-preview'));
    }

    public function test_it_registers_the_forms_2_integrations(): void
    {
        $this->requiresForms2();

        $this->assertNotInstanceOf(FormsController::class, app(StatamicFormsController::class));
        $this->assertFalse(Route::has('statamic.cp.forms.email-preview'));
        $this->assertInstanceOf(\Teamnovu\Formbuilder\Forms2\SubmitForm::class, app(\Statamic\Forms\SubmitForm::class));
        $this->assertInstanceOf(\Teamnovu\Formbuilder\Forms2\EmailConnector::class, \Statamic\Facades\FormConnector::find('email'));
        $this->assertSame('email', \Teamnovu\Formbuilder\Forms2\EmailConnector::handle());
        $this->assertTrue(Route::has('statamic.cp.forms.connect.email.preview'));
        $this->assertSame(
            \Teamnovu\Formbuilder\Forms2\Http\EmailConnectionPreviewController::class,
            Route::getRoutes()->getByName('statamic.cp.forms.connect.email.preview')->getControllerClass()
        );
    }

    public function test_it_registers_the_publish_example_form_command(): void
    {
        $commands = \Illuminate\Support\Facades\Artisan::all();

        $this->assertArrayHasKey('formbuilder:publish-example-form', $commands);
    }

    public function test_it_registers_publishable_config_views_and_blueprints(): void
    {
        $config = \Illuminate\Support\ServiceProvider::pathsToPublish(null, 'formbuilder-config');
        $views = \Illuminate\Support\ServiceProvider::pathsToPublish(null, 'formbuilder-views');
        $blueprints = \Illuminate\Support\ServiceProvider::pathsToPublish(null, 'formbuilder-blueprints');

        $this->assertArrayHasKey(
            realpath(__DIR__.'/../config/formbuilder.php'),
            collect($config)->mapWithKeys(fn ($to, $from) => [realpath($from) => $to])->all()
        );
        $this->assertSame(config_path('formbuilder.php'), $config[array_key_first($config)]);

        $this->assertArrayHasKey(
            realpath(__DIR__.'/../resources/views'),
            collect($views)->mapWithKeys(fn ($to, $from) => [realpath($from) => $to])->all()
        );
        $this->assertSame(resource_path('views/vendor/formbuilder'), $views[array_key_first($views)]);

        $this->assertArrayHasKey(
            realpath(__DIR__.'/../resources/blueprints/globals/form_builder.yaml'),
            collect($blueprints)->mapWithKeys(fn ($to, $from) => [realpath($from) => $to])->all()
        );
        $this->assertSame(
            resource_path('blueprints/globals/form_builder.yaml'),
            $blueprints[array_key_first($blueprints)]
        );
    }

    public function test_it_loads_namespaced_translations(): void
    {
        app()->setLocale('en');

        $this->assertSame('Form Input Text', __('formbuilder::form.title.text'));
    }

    public function test_it_loads_german_translations_for_swiss_locale(): void
    {
        app()->setLocale('de_CH');

        $this->assertSame(
            'Empfänger-Adresse(n), kommagetrennt. Für dynamische Werte Antlers verwenden, z. B. {{ email }}.',
            __('formbuilder::form.email_config.to_instruction')
        );
    }

    public function test_it_extends_statamics_email_blueprint_without_replacing_it(): void
    {
        $this->requiresLegacyForms();

        $controller = app(StatamicFormsController::class);
        $method = new ReflectionMethod($controller, 'editFormBlueprint');
        $blueprint = $method->invoke($controller, Form::make('contact'));
        $emailFields = collect($blueprint->field('email')->config()['fields'])->keyBy('handle');

        $this->assertSame('translatable_input', $emailFields['subject']['field']['type']);
        $this->assertSame('translatable_bard', $emailFields['mail_text']['field']['type']);
        $this->assertSame('html', $emailFields['mail_preview']['field']['type']);
        $this->assertTrue($emailFields['markdown']['field']['default'] ?? false);
        $this->assertSame(
            __('formbuilder::form.email_config.to_instruction'),
            $emailFields['to']['field']['instructions']
        );
        $this->assertSame(
            __('formbuilder::form.email_config.from_instruction'),
            $emailFields['from']['field']['instructions']
        );
        $this->assertSame(
            __('formbuilder::form.email_config.html_instruction'),
            $emailFields['html']['field']['instructions']
        );
    }

    public function test_it_extends_statamics_email_connector_blueprint(): void
    {
        $this->requiresForms2();

        $connector = \Statamic\Facades\FormConnector::find('email')->setForm(Form::make('contact'));
        $fields = collect($connector->blueprint()->contents()['tabs']['main']['sections'][0]['fields'])->keyBy('handle');

        $this->assertSame('translatable_input', $fields['subject']['field']['type']);
        $this->assertArrayNotHasKey('options', $fields['subject']['field']);
        $this->assertSame('translatable_bard', $fields['mail_text']['field']['type']);
        $this->assertArrayNotHasKey('body', $fields);
        $this->assertArrayNotHasKey('mail_preview', $fields);
        $this->assertTrue($fields['markdown']['field']['default'] ?? false);
        $this->assertSame('form_fields', $fields['to']['field']['type']);
        $this->assertSame(
            __('formbuilder::form.email_config.html_instruction'),
            $fields['html']['field']['instructions']
        );
        $this->assertSame(
            ['to', 'cc', 'bcc', 'from', 'reply_to', 'subject', 'mail_text', 'html'],
            $fields->keys()->take(8)->all()
        );
    }
}
