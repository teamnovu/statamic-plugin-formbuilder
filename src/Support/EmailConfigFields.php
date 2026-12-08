<?php

namespace Teamnovu\Formbuilder\Support;

use function Statamic\trans as __;

/**
 * Adapts Statamic's email settings fields: translatable subject, the translatable
 * mail_text body and formbuilder defaults. Shared by the email grid of the form
 * configure page (before Forms 2) and the email connector (Forms 2).
 */
class EmailConfigFields
{
    /**
     * Statamic before 6.44: the `email` grid on the form configure page.
     *
     * @param  array<int, array{handle: string, field: array}>  $fields
     * @return array<int, array{handle: string, field: array}>
     */
    public static function legacy(array $fields, string $mailPreviewHtml): array
    {
        $fields = array_map(static function (array $field): array {
            $instruction = match ($field['handle']) {
                'to' => 'to_instruction',
                'from' => 'from_instruction',
                'reply_to' => 'reply_to_instruction',
                default => null,
            };

            if ($instruction) {
                $field['field']['instructions'] = __("formbuilder::form.email_config.{$instruction}");
            }

            return $field;
        }, self::customize($fields));

        $fields[] = [
            'handle' => 'mail_preview',
            'field' => [
                'type' => 'html',
                'display' => __('formbuilder::form.email_config.mail_preview_display'),
                'instructions' => __('formbuilder::form.email_config.mail_preview_instruction'),
                'sanitize' => false,
                'html' => $mailPreviewHtml,
            ],
        ];

        return $fields;
    }

    /**
     * Statamic 6.44+: the email connector. Address fields keep Statamic's form field
     * picker, the core preview replaces mail_preview and mail_text replaces body.
     *
     * @param  array<int, array{handle: string, field: array}>  $fields
     * @return array<int, array{handle: string, field: array}>
     */
    public static function forms2(array $fields): array
    {
        $fields = array_filter($fields, static fn (array $field): bool => $field['handle'] !== 'body');

        return self::customize(array_values($fields));
    }

    /**
     * @param  array<int, array{handle: string, field: array}>  $fields
     * @return array<int, array{handle: string, field: array}>
     */
    private static function customize(array $fields): array
    {
        $customized = [];

        foreach ($fields as $field) {
            $handle = $field['handle'];

            if ($handle === 'subject') {
                $field['field'] = [
                    ...array_diff_key($field['field'], array_flip(['markdown', 'options'])),
                    'type' => 'translatable_input',
                    'instructions' => __('formbuilder::form.email_config.subject_instruction'),
                ];
            }

            if ($handle === 'markdown' && config('formbuilder.default_email_markdown', true)) {
                $field['field']['default'] = true;
                $field['field']['instructions'] = __('formbuilder::form.email_config.markdown_instruction');
            }

            if ($handle === 'html') {
                $customized[] = [
                    'handle' => 'mail_text',
                    'field' => [
                        'type' => 'translatable_bard',
                        'display' => __('formbuilder::form.email_config.mail_text_display'),
                        'instructions' => __('formbuilder::form.email_config.mail_text_instruction'),
                    ],
                ];

                $field['field']['instructions'] = __('formbuilder::form.email_config.html_instruction');
            }

            $customized[] = $field;
        }

        return $customized;
    }
}
