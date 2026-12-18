# novu Formbuilder

A Statamic 6 addon that turns the native form blueprint editor into a curated,
multilingual form builder.

## Setup

> [!IMPORTANT]
> Publishing `formbuilder-blueprints` is required. Without it, the `form_builder`
> global has no schema and default button/status texts cannot be edited in the CP.

```bash
composer require teamnovu/formbuilder
php artisan vendor:publish --tag=formbuilder-blueprints
php artisan vendor:publish --tag=formbuilder-config   # optional
php artisan vendor:publish --tag=formbuilder-views    # optional
php artisan formbuilder:publish-example-form          # optional showcase form
```

| Tag / Command | Destination |
|-----|-------------|
| `formbuilder-blueprints` | `resources/blueprints/globals/form_builder.yaml` |
| `formbuilder-config` | `config/formbuilder.php` |
| `formbuilder-views` | `resources/views/vendor/formbuilder` |
| `formbuilder-translations` | `lang/vendor/formbuilder` |
| `formbuilder:publish-example-form` | Form + blueprint under configured Statamic paths (Statamic 6.44+: form file only) |

After publishing the blueprints, create a global set with handle `form_builder`
and fill in the default button/status texts.

The example form command reads the project's configured Statamic sites and
writes a template form whose labels, hints, options, and other translatable
values include an entry for each site. Paths come from
`statamic.forms.forms` and `statamic.system.blueprints_path` (not hard-coded).
Re-run with `--force` to overwrite.

For local development, point the consuming Statamic application's Composer path
repository at this checkout.

## Statamic 6.44 and Forms 2

The addon supports Statamic 6 both before and after 6.44, the release that
introduced Forms 2. Stored data and the frontend contract (field types, GraphQL
field config, upload values) are the same on both.

### Upgrading to Statamic 6.44

- Update the addon together with Statamic:
  `composer update statamic/cms teamnovu/formbuilder -W` (or a plain
  `composer update`). `composer update statamic/cms -W` alone keeps the installed
  addon version, and addon versions before 1.5 break emails and uploads on 6.44.
- Commit your forms before upgrading. On 6.44, saving a form in any way (builder,
  logic, connections, configure page, `formbuilder:publish-example-form`) moves
  its fields from `resources/blueprints/forms/{handle}.yaml` into the form file,
  moves its emails from `email:` to `connections.email`, and deletes the
  blueprint. Going back to Statamic 6.43 after that loses those fields and emails.
- Rebuild the route cache if the site uses `route:cache`.

### What changes in the Control Panel

- **Fields** are edited in Statamic's new form builder. The formbuilder
  fieldtypes are listed under "Other"; `restrict_form_fieldtypes` hides
  Statamic's own form fieldtypes there as well.
- **Emails** are configured under **Connect → Email** instead of on the configure
  page. The translatable subject and **E-Mail Text** work as before. Recipients
  use Statamic's field picker: pick a form field or type an address. Statamic's
  own message field is hidden, use **E-Mail Text** instead. A message entered in
  that field while running an addon version before 1.5 on 6.44 is dropped when
  the email is saved again.
- **Template tags**: As with Statamic's own email settings, only users with the
  "configure forms" permission may add `{{ … }}` or `{env:…}` tags to
  **E-Mail Text**. Other editors can change the text around existing tags. The
  subject and the addresses follow Statamic's own rule: other editors can't
  change a value that contains tags.
- **Preview**: Statamic's preview button shows the email for the site of the
  latest submission, or of a sample submission.
- **Templates**: `formbuilder::emails/...` stays a valid template, although
  Statamic 6.44 otherwise only accepts non-namespaced views.

### Uploads (`input_file_upload`)

Uploads are stored and validated as before, and their errors are returned
together with the other field errors. On 6.44 also:

- Files of submissions with a filled honeypot are not stored.
- Files of submissions that are rejected afterwards (a `FormSubmitted` listener
  returns `false` or marks the submission as spam) are deleted again. Statamic
  keeps spam submissions for review, but without the deleted files.
- On multi-page forms (Statamic Forms Pro), files are stored when their page is
  sent. A page sent again without new files keeps its files, and new files
  replace them. Files from forms that are never finished stay in the asset
  container.

Since 1.5, on all Statamic versions, a required upload also fails when the field
is missing from the request. A single-file field rejects a value that isn't an
uploaded file (such as a path sent as text). A multi-file field ignores such
values: they don't count towards `required` or `max_files`, and they are not
stored.
Live validation (Laravel Precognition) skips uploads, because it doesn't send
files.

## Features

- Custom text, email, phone, number, date, range, select, checkbox, radio,
  switch, slider, upload, and display-text fieldtypes.
- Per-site labels, hints, options, and rich text through internal translatable
  fieldtypes.
- An `autocomplete` setting on text, email, textarea, phone, and number inputs
  that tells browsers which stored visitor data (name, email, address, …) to
  offer for the field.
- Locale-aware form submission views in the Control Panel.
- Translatable email subjects and bodies, including an in-CP HTML preview.
- Submission-site capture and locale resolution before Statamic sends email.
- Optional GraphQL resolution for `statamic://` links stored in field config.
- Ships a publishable `form_builder` global blueprint for default UI texts.
- Optional `formbuilder:publish-example-form` showcase covering every fieldtype.

The site still owns its frontend form component and the `form_builder` global
set content.

## Configuration

Publish the config with `--tag=formbuilder-config`, then edit
`config/formbuilder.php`:

```php
return [
    'restrict_form_fieldtypes' => true,
    'extend_email_configuration' => true,
    'capture_submission_site' => true,
    'use_localized_email_job' => true,
    'default_email_markdown' => true,
    'resolve_statamic_links_in_graphql' => true,
    'floating_label' => false,
    'show_help' => true,
    'show_hint' => true,
    'enable_one_click_translation' => false,
    'translatable_bard_buttons' => ['bold', 'italic', 'anchor'],
];
```

`enable_one_click_translation` adds translate buttons to `translatable_input`
fields in the form blueprint editor (labels, placeholders, hints, email
subjects, and similar strings). Each button translates from the default site
into the selected site using DeepL or Google Cloud.

This requires the separate
[`appswithlove/statamic-one-click-content-translation`](https://github.com/appswithlove/statamic-one-click-content-translation)
addon to be installed and configured in the consuming Statamic project. Formbuilder
does not bundle or depend on it; buttons appear only when both the config flag
and the AWL addon are present.

Example in a site config:

```php
'enable_one_click_translation' => true,
```

`restrict_form_fieldtypes` deliberately hides every fieldtype except the addon's
public form inputs from the form blueprint picker. Set it to `false` when a site
needs native or third-party form fieldtypes as well.

Set `floating_label` to `true` to enable floating labels for text, email, textarea,
and select inputs. The toggle is hidden in the Control Panel; the value is still
written into each field's config for the frontend.

Set `show_help` or `show_hint` to `false` when the frontend does not support helper
or hint text. Those fields are then omitted from every input's Control Panel config.

`translatable_bard_buttons` sets the toolbar of the rich-text translatable fields:
email text, display text, and checkbox and radio option texts. It takes Statamic
Bard button names. The Bard editor only loads the extensions its buttons need and
drops other markup once a text is edited in the Control Panel, so a site that keeps
lists in its email texts needs the list buttons:

```php
'translatable_bard_buttons' => ['bold', 'italic', 'anchor', 'unorderedlist', 'orderedlist'],
```

## Localized submissions and email

Send the active Statamic site handle as `_site` in the form request, or as the
`X-Site` header. The addon stores it on the submission and resolves translated
email configuration for that site, falling back to the first configured value.

When `use_localized_email_job` is `true` (the default), the addon replaces
`statamic.forms.send_email_job` at boot with its locale-aware job. You do not
need to change `config/statamic/forms.php`. Set `use_localized_email_job` to
`false` only if you need a different custom email job.

Formbuilder email views (`user-submission`, `submission`) use Laravel's
`mail::message` component, so the addon's email job always renders them with
Statamic's markdown email pipeline, whatever the Markdown toggle says. This
includes copies published to `resources/views/vendor/formbuilder/emails`; to
send a template without markdown, save it under another path, such as
`emails/contact`. For other HTML templates, the send job turns on markdown while
`default_email_markdown` is enabled (the default), unless it is turned off for
the email in the CP. Set `default_email_markdown` to `false` to restore
Statamic's view-only rendering for those templates. Before Statamic 6.44,
Statamic doesn't save a turned-off Markdown toggle, so the toggle can't turn
markdown off while `default_email_markdown` is enabled; set it to `false` there.

The bundled email views can be selected with:

- `vendor/formbuilder/emails/user-submission` (shown in the CP template picker after publishing views)
- `vendor/formbuilder/emails/submission`

The namespaced equivalents `formbuilder::emails/user-submission` and
`formbuilder::emails/submission` also work in YAML, but the CP dropdown lists
the `vendor/formbuilder/…` paths when views are published.

To customize those templates, publish them with `--tag=formbuilder-views`. Edits
live under `resources/views/vendor/formbuilder` and override the addon views.
After upgrading the addon, diff your published copies against the package if you
rely on local overrides.

## Email configuration

Form emails are configured per form in the Statamic Control Panel under
**Configure Form → Email** (Statamic 6.44+: **Connect → Email**). The addon adds
translatable **E-Mail Text** (`mail_text`) and an in-CP preview alongside
Statamic's native fields. On Statamic 6.44+, the YAML examples below live under
`connections:` → `email:` in the form file.

### Variable substitution (Antlers)

Statamic parses **Antlers**, not Handlebars, in `to`, `from`, `reply_to`,
`subject`, and other string config values at send time. Use **double braces**
matching field handles from the form blueprint:

```yaml
to: '{{ email }}, admin@example.com'
subject:
  - handle: de
    value: 'Nachricht von {{ vorname }} {{ nachname }}'
mail_text:
  - handle: de
    value: '<p>Guten Tag {{ vorname }},</p><p>{{ mitteilung }}</p>'
```

Single braces like `{vorname}` are left as literal text in sent emails.

### Sender and recipient addresses

Use a valid RFC 2822 address. Either a bare email or a display name with email:

```yaml
from: 'Example Org <noreply@example.com>'
reply_to: admin@example.com
```

A display name alone (e.g. `from: 'Example Org'`) will fail when the email is sent.

### HTML templates

| Template | Use for |
|----------|---------|
| `vendor/formbuilder/emails/user-submission` | Confirmation to the submitter; body comes from translatable **E-Mail Text** |
| `vendor/formbuilder/emails/submission` | Notification to staff; lists all submitted fields |

Example minimal config:

```yaml
email:
  -
    to: '{{ email }}'
    from: 'Example Org <noreply@example.com>'
    subject:
      - handle: de
        value: 'We received your message'
    mail_text:
      - handle: de
        value: '<p>Thank you, {{ vorname }}.</p>'
    html: vendor/formbuilder/emails/user-submission
```

The bundled templates and their published copies are always rendered with
markdown, so the Markdown toggle has no effect on them.

## Development

Build Control Panel assets inside the addon:

```bash
composer install
pnpm install
pnpm run build
```

```bash
vendor/bin/phpunit
```
