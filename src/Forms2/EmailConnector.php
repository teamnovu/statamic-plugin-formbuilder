<?php

namespace Teamnovu\Formbuilder\Forms2;

use Illuminate\Routing\Router;
use Statamic\Facades\Site;
use Statamic\Fields\Blueprint;
use Statamic\Forms\Connectors\Email;
use Statamic\Forms\Connectors\Rules\EmailConnectionView;
use Statamic\Support\Arr;
use Statamic\Support\VueComponent;
use Teamnovu\Formbuilder\Forms2\Http\EmailConnectionPreviewController;
use Teamnovu\Formbuilder\Forms2\Rules\EmailView;
use Teamnovu\Formbuilder\Forms2\Rules\MailTextTemplateSyntax;
use Teamnovu\Formbuilder\Support\EmailConfigFields;

/**
 * Statamic 6.44+ only. Bound over Statamic's email connector so that email
 * connections get the translatable subject, mail_text and formbuilder defaults.
 * Stored connections keep the same shape as the pre-6.44 `email` config.
 */
class EmailConnector extends Email
{
    protected static $handle = 'email';

    // Statamic's component prints the stored list of subject translations in the
    // summary of a collapsed email. The formbuilder's shows the selected site's subject.
    public function render(): VueComponent
    {
        return VueComponent::render('formbuilder-email-connector', parent::render()->toArray()['props']);
    }

    public function blueprint(): Blueprint
    {
        $blueprint = parent::blueprint();
        $contents = $blueprint->contents();

        foreach ($contents['tabs']['main']['sections'] as &$section) {
            $section['fields'] = EmailConfigFields::forms2($section['fields'] ?? []);
        }

        return $blueprint->setContents($contents);
    }

    protected function preProcessConnection(array $connection): array
    {
        // Subjects saved by Statamic's own connector are plain strings. Use them for
        // every site so the translatable input shows them instead of empty fields.
        if (is_string($subject = $connection['subject'] ?? null) && $subject !== '') {
            $connection['subject'] = Site::all()
                ->map(fn ($site): array => ['handle' => $site->handle(), 'value' => $subject])
                ->values()
                ->all();
        }

        return parent::preProcessConnection($connection);
    }

    protected function processConnection(array $connection): array
    {
        $values = parent::processConnection($connection);

        // Statamic stores a disabled toggle as null, which drops the key. With markdown
        // on by default, a missing key means "on", so a disabled toggle must stay false.
        if (config('formbuilder.default_email_markdown', true) && Arr::get($connection, 'markdown') === false) {
            $values['markdown'] = false;
        }

        return $values;
    }

    protected function connectionRules(): array
    {
        $rules = parent::connectionRules();

        foreach (['html', 'text'] as $handle) {
            $rules[$handle] = array_map(
                fn ($rule) => $rule instanceof EmailConnectionView ? new EmailView : $rule,
                $rules[$handle] ?? []
            );
        }

        return [
            ...$rules,
            'mail_text' => [new MailTextTemplateSyntax($this->form(), $this->blueprint()->field('mail_text'))],
        ];
    }

    public function routes(Router $router): void
    {
        $router->post('preview', EmailConnectionPreviewController::class)->name('preview');
    }
}
