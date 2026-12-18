<?php

namespace Teamnovu\Formbuilder\Tests;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Form;
use Statamic\Facades\FormConnector;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Facades\User;
use Teamnovu\Formbuilder\Jobs\SendFormEmail;

class EmailConnectorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresForms2();

        config(['statamic.forms.forms' => Storage::fake('forms')->path('')]);

        Blueprint::setFallback('forms.contact', fn () => Blueprint::makeFromFields([
            'name' => ['type' => 'input_text', 'display' => 'Name'],
            'email' => ['type' => 'input_email', 'display' => 'Email'],
        ]));
    }

    public function test_saving_keeps_the_translatable_subject_mail_text_and_disabled_markdown(): void
    {
        $site = Site::default()->handle();
        $connector = FormConnector::find('email')->forForm(Form::make('contact'));

        $saved = $connector->process([[
            'id' => 'abc12345',
            'to' => ['field:email'],
            'subject' => [['handle' => $site, 'value' => 'Hallo {{ name }}']],
            'mail_text' => [['handle' => $site, 'value' => $this->bard('Danke {{ name }}')]],
            'html' => 'formbuilder::emails/user-submission',
            'markdown' => false,
        ]])[0];

        $this->assertSame([['handle' => $site, 'value' => 'Hallo {{ name }}']], $saved['subject']);
        $this->assertSame([['handle' => $site, 'value' => '<p>Danke {{ name }}</p>']], $saved['mail_text']);
        $this->assertFalse($saved['markdown']);
        $this->assertSame(['field:email'], $saved['to']);
    }

    public function test_the_connector_renders_the_formbuilder_component_with_statamics_props(): void
    {
        $this->actingAs(User::make()->id('admin')->email('admin@example.test')->makeSuper());

        $component = FormConnector::find('email')->forForm(Form::make('contact'))->render()->toArray();

        $this->assertSame('formbuilder-email-connector', $component['name']);
        $this->assertSame(cp_route('forms.connect.email.preview', 'contact'), $component['props']['previewUrl']);
        $this->assertArrayHasKey('blueprint', $component['props']);
    }

    public function test_an_enabled_markdown_toggle_is_saved_as_true(): void
    {
        $connector = FormConnector::find('email')->forForm(Form::make('contact'));

        $saved = $connector->process([['to' => ['a@example.test'], 'markdown' => true]])[0];

        $this->assertTrue($saved['markdown']);
    }

    public function test_a_plain_subject_is_shown_for_every_site(): void
    {
        $connector = FormConnector::find('email')->forForm(Form::make('contact'));

        $values = $connector->preProcess([['id' => 'abc12345', 'to' => 'a@example.test', 'subject' => 'Neue Anfrage']])[0];

        $this->assertSame(
            Site::all()->map(fn ($site) => ['handle' => $site->handle(), 'value' => 'Neue Anfrage'])->values()->all(),
            $values['subject']
        );
    }

    public function test_untrusted_users_keep_existing_antlers_in_mail_text_but_cannot_add_new_antlers(): void
    {
        $site = Site::default()->handle();
        $form = tap(Form::make('contact')->connections(['email' => [[
            'id' => 'abc12345',
            'to' => 'a@example.test',
            'mail_text' => [['handle' => $site, 'value' => '<p>Danke {{ name }}</p>']],
        ]]]))->save();

        $this->actingAs(User::make()->id('editor')->email('editor@example.test'));

        $connector = FormConnector::find('email')->forForm(Form::find('contact'));
        $connection = fn (string $text) => [[
            'id' => 'abc12345',
            'to' => ['a@example.test'],
            'mail_text' => [['handle' => $site, 'value' => $this->bard($text)]],
        ]];

        $this->assertFalse(Validator::make($connection('Danke {{ name }}'), $connector->rules())->fails());

        $validator = Validator::make($connection('Danke {{ config:app.key }}'), $connector->rules());
        $this->assertTrue($validator->fails());
        $this->assertSame(['0.mail_text'], $validator->errors()->keys());
    }

    public function test_untrusted_users_can_save_hand_written_mail_text_whose_html_changes_in_the_editor(): void
    {
        $site = Site::default()->handle();
        // Converting the editor's document back to HTML doesn't reproduce this markup exactly.
        $stored = [['handle' => $site, 'value' => "<p>Hallo {{ name }}<br/>Danke</p>\n<p><a href=\"https://example.com\" target=\"_blank\">{{ link }}</a></p>"]];
        tap(Form::make('contact')->connections(['email' => [['id' => 'abc12345', 'to' => 'a@example.test', 'mail_text' => $stored]]]))->save();

        $this->actingAs(User::make()->id('editor')->email('editor@example.test'));

        $connector = FormConnector::find('email')->forForm(Form::find('contact'));
        $submitted = $connector->blueprint()->field('mail_text')->setValue($stored)->preProcess()->value();
        $validate = fn (array $mailText) => Validator::make([['id' => 'abc12345', 'to' => ['a@example.test'], 'mail_text' => $mailText]], $connector->rules());

        $this->assertFalse($validate($submitted)->fails());

        foreach (['{{{ name }}', 'Hallo {{ name', '{{ name }} {env:APP_KEY}'] as $text) {
            $this->assertTrue($validate([['handle' => $site, 'value' => $this->bard($text)]])->fails(), $text);
        }
    }

    public function test_untrusted_users_can_save_mail_text_with_quoted_template_tags(): void
    {
        $site = Site::default()->handle();
        $stored = [['handle' => $site, 'value' => '<p>{{ if name == "Ada" }}Hello Ada{{ /if }}</p>']];
        tap(Form::make('contact')->connections(['email' => [['id' => 'abc12345', 'to' => 'a@example.test', 'mail_text' => $stored]]]))->save();

        $this->actingAs(User::make()->id('editor')->email('editor@example.test'));

        $connector = FormConnector::find('email')->forForm(Form::find('contact'));
        // Converting the editor's document back to HTML writes the quotes as &quot;.
        $submitted = $connector->blueprint()->field('mail_text')->setValue($stored)->preProcess()->value();
        $validate = fn (array $mailText) => Validator::make([['id' => 'abc12345', 'to' => ['a@example.test'], 'mail_text' => $mailText]], $connector->rules());

        $this->assertFalse($validate($submitted)->fails());
        $this->assertTrue($validate([['handle' => $site, 'value' => $this->bard('{{ if name == "Bob" }}Hello Bob{{ /if }}')]])->fails());
    }

    public function test_untrusted_users_cannot_evaluate_template_tags_the_stored_text_does_not(): void
    {
        $site = Site::default()->handle();
        $stored = [['handle' => $site, 'value' => '<p>Write @{{ name }}. {{ noparse }}{{ notes }}{{ /noparse }} {{ if internal }}{{ notes }}{{ /if }}</p>']];
        tap(Form::make('contact')->connections(['email' => [['id' => 'abc12345', 'to' => 'a@example.test', 'mail_text' => $stored]]]))->save();

        $this->actingAs(User::make()->id('editor')->email('editor@example.test'));

        $connector = FormConnector::find('email')->forForm(Form::find('contact'));
        $submitted = $connector->blueprint()->field('mail_text')->setValue($stored)->preProcess()->value();
        $validate = fn (string $text) => Validator::make([['id' => 'abc12345', 'to' => ['a@example.test'], 'mail_text' => [['handle' => $site, 'value' => $this->bard($text)]]]], $connector->rules());

        $this->assertFalse(Validator::make([['id' => 'abc12345', 'to' => ['a@example.test'], 'mail_text' => $submitted]], $connector->rules())->fails());
        $this->assertFalse($validate('Please write @{{ name }}! {{ noparse }}{{ notes }}{{ /noparse }} Notes: {{ if internal }}{{ notes }}{{ /if }}')->fails());
        $this->assertFalse($validate('No template tags')->fails());

        // Each of these evaluates {{ name }} or {{ notes }} where the stored text doesn't.
        foreach ([
            'Write {{ name }}. {{ noparse }}{{ notes }}{{ /noparse }} {{ if internal }}{{ notes }}{{ /if }}',
            'Write @{{ name }}. {{ notes }} {{ if internal }}{{ notes }}{{ /if }}',
            'Write @{{ name }}. {{ noparse }}{{ notes }}{{ /noparse }} {{ notes }}',
            'Write @{{ name }}. {{ noparse }}{{ /noparse }}{{ notes }} {{ if internal }}{{ notes }}{{ /if }}',
        ] as $text) {
            $this->assertTrue($validate($text)->fails(), $text);
        }
    }

    public function test_only_formbuilder_email_views_may_be_namespaced(): void
    {
        $connector = FormConnector::find('email')->forForm(Form::make('contact'));
        $errors = fn (string $view) => Validator::make([['to' => ['a@example.test'], 'html' => $view]], $connector->rules())->errors()->keys();

        $this->assertSame([], $errors('formbuilder::emails/user-submission'));
        $this->assertSame([], $errors('formbuilder::emails.submission'));
        $this->assertSame(['0.html'], $errors('formbuilder::emails/missing'));
        $this->assertSame(['0.html'], $errors('statamic::forms.automagic-email'));
        $this->assertSame(['0.html'], $errors('formbuilder::emails/../emails/submission'));
    }

    public function test_the_preview_resolves_translatable_values(): void
    {
        $site = Site::default()->handle();
        Form::make('contact')->save();

        $this->actingAs(User::make()->id('admin')->email('admin@example.test')->makeSuper());

        $response = $this->postJson(cp_route('forms.connect.email.preview', 'contact'), [
            'to' => ['a@example.test'],
            'subject' => [['handle' => $site, 'value' => 'Betreff Vorschau']],
            'mail_text' => [['handle' => $site, 'value' => $this->bard('Vorschau Text')]],
            'html' => 'formbuilder::emails/user-submission',
        ]);

        $response->assertOk();
        $this->assertSame('Betreff Vorschau', $response->json('subject'));
        $this->assertSame('html', $response->json('format'));
        $this->assertStringContainsString('Vorschau Text', $response->json('body'));
    }

    public function test_the_preview_uses_the_language_of_the_latest_submission(): void
    {
        config(['statamic.editions.pro' => true, 'statamic.system.multisite' => true]);
        Site::setSites([
            'en' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
            'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
        ]);
        $submissions = storage_path('framework/testing/formbuilder-preview-'.uniqid());
        Stache::store('form-submissions')->directory($submissions);

        $form = tap(Form::make('contact'))->save();
        // The submission's site is stored as _site, which the addon sets to the submitted site.
        $form->makeSubmission()->site('fr')->data(['name' => 'Ada', 'email' => 'ada@example.test'])->save();

        $this->actingAs(User::make()->id('admin')->email('admin@example.test')->makeSuper());

        $response = $this->postJson(cp_route('forms.connect.email.preview', 'contact'), [
            'to' => ['a@example.test'],
            'subject' => [['handle' => 'en', 'value' => 'Hello'], ['handle' => 'fr', 'value' => 'Bonjour']],
            'html' => 'formbuilder::emails/user-submission',
        ]);

        File::deleteDirectory($submissions);

        $response->assertOk();
        $this->assertFalse($response->json('sample'));
        $this->assertSame('Bonjour', $response->json('subject'));
    }

    public function test_the_send_job_resolves_connection_configs(): void
    {
        $site = Site::default();
        $form = tap(Form::make('contact'))->save();
        $submission = $form->makeSubmission()->site($site)->data(['name' => 'Ada', 'email' => 'ada@example.test']);

        (new SendFormEmail($submission, $site, [
            'id' => 'abc12345',
            'to' => 'field:email',
            'subject' => [['handle' => $site->handle(), 'value' => 'Hallo {{ name }}']],
            'mail_text' => [['handle' => $site->handle(), 'value' => '<p>Danke {{ name }}</p>']],
            'html' => 'formbuilder::emails/user-submission',
            'conditions' => [['field' => 'name', 'operator' => 'equals', 'value' => 'Ada']],
        ]))->handle();

        $message = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

        $this->assertSame('Hallo Ada', $message->getSubject());
        $this->assertSame('ada@example.test', $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('Danke Ada', $message->getHtmlBody());
    }

    private function bard(string $text): array
    {
        return [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]];
    }
}
