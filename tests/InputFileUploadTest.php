<?php

namespace Teamnovu\Formbuilder\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Statamic\Events\FormSubmitted;
use Statamic\Events\SubmissionFinalized;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Form;
use Statamic\Facades\Stache;
use Teamnovu\Formbuilder\Tests\Fixtures\SiteFileUpload;

// Runs on Statamic before and after 6.44: uploads must behave the same on both.
class InputFileUploadTest extends TestCase
{
    private string $stacheDirectory;

    private ?array $submitted = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stacheDirectory = storage_path('framework/testing/formbuilder-uploads-'.uniqid());
        Stache::store('asset-containers')->directory($this->stacheDirectory.'/assets');
        Stache::store('form-submissions')->directory($this->stacheDirectory.'/submissions');
        Storage::fake('assets');
        AssetContainer::make('assets')->disk('assets')->save();

        config(['statamic.forms.forms' => Storage::fake('forms')->path('')]);

        Blueprint::setFallback('forms.application', fn () => Blueprint::makeFromFields([
            'name' => ['type' => 'input_text', 'display' => 'Name'],
            'cv' => [
                'type' => 'input_file_upload',
                'display' => 'CV',
                'max_files' => 1,
                'allowed_mimes' => ['.pdf'],
                'folder' => 'applications',
                'validate' => ['required'],
            ],
            'attachments' => [
                'type' => 'input_file_upload',
                'display' => 'Attachments',
                'max_files' => 2,
                'allowed_mimes' => ['.pdf'],
                'folder' => 'applications',
            ],
        ]));

        Form::make('application')->honeypot('winnie')->store(false)->save();

        Event::listen(FormSubmitted::class, function (FormSubmitted $event): void {
            $this->submitted = $event->submission->data()->all();
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->stacheDirectory);

        parent::tearDown();
    }

    public function test_it_stores_uploaded_files_in_the_asset_container(): void
    {
        $response = $this->submit([
            'name' => 'Ada',
            'cv' => $this->pdf('Lebenslauf Ada.pdf'),
            'attachments' => [$this->pdf('one.pdf'), $this->pdf('two.pdf')],
        ]);

        $response->assertOk();
        Storage::disk('assets')->assertExists('applications/lebenslauf-ada.pdf');
        Storage::disk('assets')->assertExists('applications/one.pdf');
        Storage::disk('assets')->assertExists('applications/two.pdf');
        $this->assertSame('applications/lebenslauf-ada.pdf', $this->submitted['cv']);
        $this->assertSame(['applications/one.pdf', 'applications/two.pdf'], $this->submitted['attachments']);
    }

    public function test_a_required_upload_without_a_file_fails_validation(): void
    {
        // Multipart requests send an empty file input as the string "null".
        $response = $this->submit(['name' => 'Ada', 'cv' => 'null']);

        $this->assertValidationErrors($response, ['cv']);
    }

    public function test_a_required_upload_that_is_not_submitted_fails_validation(): void
    {
        $response = $this->submit(['name' => 'Ada']);

        $this->assertValidationErrors($response, ['cv']);
    }

    public function test_a_file_of_a_type_that_is_not_allowed_fails_validation(): void
    {
        $response = $this->submit([
            'name' => 'Ada',
            'cv' => UploadedFile::fake()->create('cv.exe', 10, 'application/octet-stream'),
        ]);

        $this->assertValidationErrors($response, ['cv']);
        $this->assertSame([], Storage::disk('assets')->allFiles('applications'));
    }

    public function test_too_many_files_fail_validation(): void
    {
        $response = $this->submit([
            'name' => 'Ada',
            'cv' => $this->pdf('cv.pdf'),
            'attachments' => [$this->pdf('one.pdf'), $this->pdf('two.pdf'), $this->pdf('three.pdf')],
        ]);

        $this->assertValidationErrors($response, ['attachments']);
        $this->assertSame([], Storage::disk('assets')->allFiles('applications'));
    }

    public function test_upload_errors_are_reported_together_with_other_field_errors(): void
    {
        Blueprint::setFallback('forms.required_fields', fn () => Blueprint::makeFromFields([
            'name' => ['type' => 'input_text', 'display' => 'Name', 'validate' => ['required']],
            'cv' => ['type' => 'input_file_upload', 'display' => 'CV', 'validate' => ['required']],
        ]));
        Form::make('required_fields')->store(false)->save();

        $response = $this->submit([], 'required_fields');

        $this->assertValidationErrors($response, ['name', 'cv']);
    }

    public function test_too_many_files_fail_validation_when_an_empty_file_input_is_sent_too(): void
    {
        $response = $this->submit([
            'name' => 'Ada',
            'cv' => $this->pdf('cv.pdf'),
            'attachments' => [$this->pdf('one.pdf'), $this->pdf('two.pdf'), $this->pdf('three.pdf'), null],
        ]);

        $this->assertValidationErrors($response, ['attachments']);
        $this->assertSame([], Storage::disk('assets')->allFiles('applications'));
    }

    public function test_values_that_are_not_uploads_are_not_stored(): void
    {
        $response = $this->submit([
            'name' => 'Ada',
            'cv' => $this->pdf('cv.pdf'),
            'attachments' => ['private/contracts/nda.pdf'],
        ]);

        $response->assertOk();
        $this->assertEmpty($this->submitted['attachments']);
    }

    public function test_a_required_multi_file_upload_with_only_values_that_are_not_files_fails_validation(): void
    {
        $this->defineForm('documents', [
            'attachments' => ['type' => 'input_file_upload', 'display' => 'Attachments', 'max_files' => 2, 'validate' => ['required']],
        ]);

        $response = $this->submit(['attachments' => ['private/contracts/nda.pdf']], 'documents');

        $this->assertValidationErrors($response, ['attachments']);
    }

    public function test_values_that_are_not_files_dont_count_towards_max_files(): void
    {
        $response = $this->submit([
            'name' => 'Ada',
            'cv' => $this->pdf('cv.pdf'),
            'attachments' => ['private/one.pdf', 'private/two.pdf', $this->pdf('three.pdf')],
        ]);

        $response->assertOk();
        $this->assertSame(['applications/three.pdf'], $this->submitted['attachments']);
    }

    public function test_fieldtypes_derived_from_the_upload_fieldtype_store_their_files(): void
    {
        SiteFileUpload::register();
        $this->defineForm('site_upload', [
            'cv' => ['type' => 'site_file_upload', 'display' => 'CV', 'validate' => ['required']],
        ]);

        $this->assertValidationErrors($this->submit([], 'site_upload'), ['cv']);

        $this->submit(['cv' => $this->pdf('cv.pdf')], 'site_upload')->assertOk();
        Storage::disk('assets')->assertExists('applications/cv.pdf');
        $this->assertSame('applications/cv.pdf', $this->submitted['cv']);
    }

    public function test_rules_of_other_fields_see_the_uploaded_files(): void
    {
        $this->defineForm('cv_or_link', [
            'cv' => ['type' => 'input_file_upload', 'display' => 'CV'],
            'cv_link' => ['type' => 'input_text', 'display' => 'CV link', 'validate' => ['required_without:cv']],
            'cover_letter' => ['type' => 'input_text', 'display' => 'Cover letter', 'validate' => ['required_with:cv']],
        ]);

        $this->assertValidationErrors($this->submit([], 'cv_or_link'), ['cv_link']);
        $this->assertValidationErrors($this->submit(['cv' => $this->pdf('cv.pdf')], 'cv_or_link'), ['cover_letter']);

        $this->submit(['cv' => $this->pdf('cv.pdf'), 'cover_letter' => 'Hello'], 'cv_or_link')->assertOk();
        $this->submit(['cv_link' => 'https://example.com/cv'], 'cv_or_link')->assertOk();
    }

    public function test_rules_of_other_fields_count_only_files_that_are_stored(): void
    {
        $this->defineForm('cv_or_link', [
            'cv' => ['type' => 'input_file_upload', 'display' => 'CV', 'max_files' => 2],
            'cv_link' => ['type' => 'input_text', 'display' => 'CV link', 'validate' => ['required_without:cv']],
        ]);

        // The fieldtype stores only files directly in its value, so a nested one isn't a CV.
        $this->assertValidationErrors($this->submit(['cv' => ['nested' => [$this->pdf('cv.pdf')]]], 'cv_or_link'), ['cv_link']);
        $this->assertSame([], Storage::disk('assets')->allFiles('applications'));
    }

    public function test_rules_of_statamic_upload_fields_see_the_uploaded_files(): void
    {
        $this->requiresForms2();

        $this->defineForm('cv_or_document', [
            'cv' => ['type' => 'input_file_upload', 'display' => 'CV'],
            'document' => ['type' => 'form_upload', 'display' => 'Document', 'validate' => ['required_without:cv']],
            'letter' => ['type' => 'form_upload', 'display' => 'Letter', 'validate' => ['required_with:cv']],
        ]);

        // Statamic accepts forms with its own upload fields only as multipart requests.
        $this->withHeader('Content-Type', 'multipart/form-data');

        $this->assertValidationErrors($this->submit([], 'cv_or_document'), ['document']);
        $this->assertValidationErrors($this->submit(['cv' => $this->pdf('cv.pdf')], 'cv_or_document'), ['letter']);
        $this->submit(['cv' => $this->pdf('cv.pdf'), 'letter' => [$this->pdf('letter.pdf')]], 'cv_or_document')->assertOk();
    }

    public function test_statamic_upload_fields_referring_to_upload_fields_still_reject_foreign_paths(): void
    {
        $this->requiresForms2();

        $this->defineForm('cv_or_document', [
            'cv' => ['type' => 'input_file_upload', 'display' => 'CV'],
            'document' => ['type' => 'form_upload', 'display' => 'Document', 'validate' => ['required_without:cv']],
        ]);

        // A path that wasn't uploaded to the submission could be used to read or delete other files.
        $this->assertValidationErrors($this->submit(['document' => ['secret/other.pdf']], 'cv_or_document'), ['document']);
    }

    public function test_rules_referring_to_upload_fields_also_see_files_of_statamic_upload_fields(): void
    {
        $this->requiresForms2();

        $this->defineForm('any_document', [
            'cv' => ['type' => 'input_file_upload', 'display' => 'CV'],
            'document' => ['type' => 'form_upload', 'display' => 'Document'],
            'note' => ['type' => 'input_text', 'display' => 'Note', 'validate' => ['required_without_all:cv,document']],
        ]);

        // Statamic accepts forms with its own upload fields only as multipart requests.
        $this->withHeader('Content-Type', 'multipart/form-data');

        $this->assertValidationErrors($this->submit([], 'any_document'), ['note']);
        $this->submit(['document' => [$this->pdf('document.pdf')]], 'any_document')->assertOk();
    }

    public function test_class_based_validation_rules_are_applied(): void
    {
        $this->defineForm('virus_check', [
            'cv' => ['type' => 'input_file_upload', 'display' => 'CV', 'validate' => ['new \\Teamnovu\\Formbuilder\\Tests\\Fixtures\\NoVirusFileName']],
        ]);

        $this->assertValidationErrors($this->submit(['cv' => $this->pdf('virus.pdf')], 'virus_check'), ['cv']);

        $this->submit(['cv' => $this->pdf('clean.pdf')], 'virus_check')->assertOk();
        Storage::disk('assets')->assertExists('applications/clean.pdf');
    }

    public function test_upload_rules_can_refer_to_other_fields(): void
    {
        $this->defineForm('conditional', [
            'apply_type' => ['type' => 'input_text', 'display' => 'Type'],
            'cv' => ['type' => 'input_file_upload', 'display' => 'CV', 'validate' => ['required_if:apply_type,with_cv']],
        ]);

        $this->assertValidationErrors($this->submit(['apply_type' => 'with_cv'], 'conditional'), ['cv']);

        $this->submit(['apply_type' => 'without_cv'], 'conditional')->assertOk();
    }

    public function test_a_honeypot_value_that_statamic_ignores_keeps_the_upload(): void
    {
        $response = $this->submit([
            'name' => 'Ada',
            'winnie' => '0',
            'cv' => $this->pdf('cv.pdf'),
        ]);

        $response->assertOk();
        Storage::disk('assets')->assertExists('applications/cv.pdf');
        $this->assertSame('applications/cv.pdf', $this->submitted['cv']);
    }

    public function test_it_does_not_store_files_of_honeypot_submissions(): void
    {
        $response = $this->submit([
            'name' => 'Bot',
            'winnie' => 'gotcha',
            'cv' => $this->pdf('spam.pdf'),
        ]);

        $response->assertOk();
        $this->assertSame([], Storage::disk('assets')->allFiles('applications'));
    }

    public function test_programmatic_submissions_store_uploaded_files(): void
    {
        $this->requiresForms2();

        app(\Statamic\Forms\SubmitForm::class)
            ->form(Form::find('application'))
            ->submit(['name' => 'Ada'], ['cv' => $this->pdf('cv.pdf')]);

        Storage::disk('assets')->assertExists('applications/cv.pdf');
        $this->assertSame('applications/cv.pdf', $this->submitted['cv']);
    }

    public function test_files_of_submissions_rejected_by_a_listener_are_removed(): void
    {
        $this->requiresForms2();

        Event::listen(FormSubmitted::class, fn () => false);

        $this->submit(['name' => 'Ada', 'cv' => $this->pdf('cv.pdf')])->assertOk();

        $this->assertSame([], Storage::disk('assets')->allFiles('applications'));
    }

    public function test_files_stay_when_an_exception_is_thrown_after_the_submission_was_saved(): void
    {
        $this->requiresForms2();

        Event::listen(SubmissionFinalized::class, fn () => throw new RuntimeException('CRM is down'));
        $this->withoutExceptionHandling();

        try {
            $this->submit(['name' => 'Ada', 'cv' => $this->pdf('cv.pdf')]);
            $this->fail('The listener should have thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('CRM is down', $e->getMessage());
        }

        Storage::disk('assets')->assertExists('applications/cv.pdf');
    }

    public function test_files_of_submissions_kept_as_spam_are_removed_and_forgotten(): void
    {
        $this->requiresForms2();

        Form::find('application')->store(true)->save();
        Event::listen(FormSubmitted::class, fn (FormSubmitted $event) => $event->submission->markAsSpam());

        $this->submit(['name' => 'Ada', 'cv' => $this->pdf('cv.pdf')])->assertOk();

        $this->assertSame([], Storage::disk('assets')->allFiles('applications'));
        $submission = Form::find('application')->querySubmissions()->whereStatus('spam')->get()->sole();
        $this->assertTrue($submission->isSpam());
        $this->assertNull($submission->get('cv'));
    }

    public function test_live_validation_skips_uploads_that_were_not_sent(): void
    {
        $this->requiresForms2();

        $response = $this->post(route('statamic.forms.submit', 'application'), ['name' => 'Ada'], [
            'Precognition' => 'true',
            'Precognition-Validate-Only' => 'name,cv',
            'Accept' => 'application/json',
            'Referer' => url('/'),
        ]);

        $response->assertNoContent();
        $response->assertHeader('Precognition-Success', 'true');
    }

    public function test_pages_of_multi_page_forms_keep_their_uploads_when_sent_again(): void
    {
        $this->requiresForms2();

        \Facades\Statamic\Console\Processes\Composer::partialMock()
            ->shouldReceive('isInstalled')
            ->andReturnUsing(fn (string $package): bool => $package === 'statamic/forms-pro');

        Form::make('steps')->store(true)->formFields(['pages' => [
            ['id' => 'one', 'sections' => [['fields' => [
                ['handle' => 'name', 'field' => ['type' => 'input_text', 'display' => 'Name']],
                ['handle' => 'cv', 'field' => ['type' => 'input_file_upload', 'display' => 'CV', 'folder' => 'applications', 'validate' => ['required']]],
            ]]]],
            ['id' => 'two', 'sections' => [['fields' => [
                ['handle' => 'message', 'field' => ['type' => 'input_text', 'display' => 'Message']],
            ]]]],
        ]])->save();
        $partial = fn () => Form::find('steps')->submission(session('form.steps.partial_submission'));

        $this->submit(['_page' => 'one', 'name' => 'Ada', 'cv' => $this->pdf('cv.pdf')], 'steps')->assertOk();
        $this->assertSame('applications/cv.pdf', $partial()->get('cv'));

        // Back to the first page: a typo is fixed, the file is not sent again.
        $this->submit(['_page' => 'one', 'name' => 'Ada L.', 'cv' => 'null'], 'steps')->assertOk();
        $this->assertSame('applications/cv.pdf', $partial()->get('cv'));
        Storage::disk('assets')->assertExists('applications/cv.pdf');

        // A new file replaces the earlier one.
        $this->submit(['_page' => 'one', 'name' => 'Ada L.', 'cv' => $this->pdf('cv-new.pdf')], 'steps')->assertOk();
        $this->assertSame('applications/cv-new.pdf', $partial()->get('cv'));
        Storage::disk('assets')->assertMissing('applications/cv.pdf');

        $this->submit(['_page' => 'two', 'message' => 'Hallo'], 'steps')->assertOk();
        $this->assertSame('applications/cv-new.pdf', $this->submitted['cv']);
        $this->assertSame('Ada L.', $this->submitted['name']);
    }

    public function test_rules_of_other_fields_see_the_files_a_resumed_submission_keeps(): void
    {
        $this->requiresForms2();

        \Facades\Statamic\Console\Processes\Composer::partialMock()
            ->shouldReceive('isInstalled')
            ->andReturnUsing(fn (string $package): bool => $package === 'statamic/forms-pro');

        Form::make('steps')->store(true)->formFields(['pages' => [
            ['id' => 'one', 'sections' => [['fields' => [
                ['handle' => 'cv', 'field' => ['type' => 'input_file_upload', 'display' => 'CV', 'max_files' => 2, 'folder' => 'applications']],
                ['handle' => 'cv_link', 'field' => ['type' => 'input_text', 'display' => 'CV link', 'validate' => ['required_without:cv']]],
            ]]]],
            ['id' => 'two', 'sections' => [['fields' => [
                ['handle' => 'cover_letter', 'field' => ['type' => 'input_text', 'display' => 'Cover letter', 'validate' => ['required_with:cv']]],
            ]]]],
        ]])->save();

        $this->submit(['_page' => 'one', 'cv' => [$this->pdf('cv.pdf')]], 'steps')->assertOk();

        // Back to the first page: the file is not sent again, but the submission keeps it.
        $this->submit(['_page' => 'one', 'cv' => 'null'], 'steps')->assertOk();

        $this->assertValidationErrors($this->submit(['_page' => 'two'], 'steps'), ['cover_letter']);

        $this->submit(['_page' => 'two', 'cover_letter' => 'Hello'], 'steps')->assertOk();
        $this->assertSame(['applications/cv.pdf'], $this->submitted['cv']);
    }

    private function defineForm(string $handle, array $fields): void
    {
        $fields = collect($fields)->map(fn (array $field) => ['folder' => 'applications', ...$field])->all();

        Blueprint::setFallback("forms.{$handle}", fn () => Blueprint::makeFromFields($fields));
        Form::make($handle)->store(false)->save();
    }

    private function submit(array $data, string $form = 'application'): TestResponse
    {
        return $this->post(route('statamic.forms.submit', $form), $data, [
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'application/json',
            'Referer' => url('/'),
        ]);
    }

    private function assertValidationErrors(TestResponse $response, array $fields): void
    {
        $response->assertStatus(400);
        $this->assertEqualsCanonicalizing($fields, array_keys($response->json('error')));
        $this->assertNull($this->submitted);
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->create($name, 10, 'application/pdf');
    }
}
