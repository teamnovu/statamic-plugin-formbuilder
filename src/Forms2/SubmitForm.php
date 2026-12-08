<?php

namespace Teamnovu\Formbuilder\Forms2;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Statamic\Exceptions\SilentFormFailureException;
use Statamic\Facades\Site;
use Statamic\Fields\Field;
use Statamic\Forms\SubmissionResult;
use Statamic\Forms\SubmitForm as StatamicSubmitForm;
use Statamic\Support\Arr;
use Teamnovu\Formbuilder\Fieldtypes\InputFileUpload;
use Teamnovu\Formbuilder\Support\PendingUploads;

/**
 * Statamic 6.44+ only. Statamic's SubmitForm passes uploaded files only to its own
 * upload fieldtypes and strips them from the data of every other field, so
 * input_file_upload fields would neither be validated nor receive their files.
 *
 * This subclass validates those fields with their files, as Statamic did before 6.44,
 * hands the files to InputFileUpload::process() through PendingUploads, and removes
 * stored files again when the submission is rejected.
 */
class SubmitForm extends StatamicSubmitForm
{
    private const UPLOAD_PLACEHOLDER = 'uploaded';

    public function submit(array $data, array $files = []): SubmissionResult
    {
        $pending = app(PendingUploads::class);
        $fields = $this->uploadFields();

        $pending->set(
            files: $fields->keys()
                ->filter(fn (string $handle): bool => isset($files[$handle]))
                ->mapWithKeys(fn (string $handle): array => [$handle => $files[$handle]])
                ->all(),
            // The same check Statamic uses to reject the submission.
            honeypotFilled: (bool) Arr::get($data, (string) $this->form->honeypot()),
            previous: $this->previousUploads($fields),
        );

        try {
            $result = parent::submit($data, $files);

            $pending->deleteReplacedFiles();

            return $result;
        } catch (ValidationException|SilentFormFailureException $e) {
            // Statamic rejects submissions with these, before saving them, and removes its
            // own uploads then too. Other exceptions may come after the submission was
            // saved, e.g. from a SubmissionSaved listener, so its files are kept.
            $this->discardStoredUploads($pending);

            throw $e;
        } finally {
            $pending->clear();
        }
    }

    public function validate(array $data, array $files = [], ?array $only = null): void
    {
        $errors = [];

        try {
            // Statamic validates without the files of input_file_upload fields. Rules of other
            // fields that refer to them (required_without:cv) see placeholders instead.
            parent::validate(array_merge($data, $this->uploadPlaceholders($files)), $files, $only);
        } catch (ValidationException $e) {
            $errors = $e->errors();
        }

        // Its results for the input_file_upload fields themselves are replaced by
        // uploadErrors(), which validates them with their files.
        $uploadHandles = $this->uploadFields(currentPage: false)->keys()->all();

        $errors = collect($errors)
            ->reject(fn (array $messages, int|string $attribute): bool => $this->belongsToField((string) $attribute, $uploadHandles))
            ->all();

        $errors = array_merge($errors, $this->uploadErrors($data, $files, $only));

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Validates the input_file_upload fields of the current page with Statamic's field
     * validator and their files. Rules are parsed as usual, and rules referring to other
     * fields see the same data as in Statamic's validation.
     *
     * @return array<string, array<int, string>>
     */
    private function uploadErrors(array $data, array $files, ?array $only): array
    {
        $values = $this->uploadFields()
            // A resumed partial submission keeps its files when a page is sent again without new ones.
            ->reject(fn (Field $field, string $handle): bool => ! $this->hasFiles($handle, $files) && filled($this->submission?->get($handle)))
            // Live validation (Precognition) usually doesn't send files; Statamic skips its own upload fields then too.
            ->reject(fn (Field $field, string $handle): bool => request()->isPrecognitive() && ! $this->hasFiles($handle, $files))
            ->map(fn (Field $field, string $handle): mixed => $this->uploadedFiles($handle, $files) ?? Arr::get($data, $handle));

        if ($values->isEmpty()) {
            return [];
        }

        // As Statamic validates: with the files of its own upload fields on the current page.
        $statamicFiles = $this->fields()
            ->filter(fn (Field $field, string $handle): bool => $this->isStatamicUploadField($field) && isset($files[$handle]))
            ->map(fn (Field $field, string $handle): array => Arr::wrap($files[$handle]));

        $validator = $this->form->blueprint()->fields()
            ->addValues(array_merge($this->withoutFiles($data), $statamicFiles->all(), $this->uploadPlaceholders($files), $values->all()))
            ->validator()
            ->validator();

        $validator->setRules(
            collect($validator->getRulesWithoutPlaceholders())
                ->filter(fn (array $rules, string $attribute): bool => $this->belongsToField($attribute, $values->keys()->all()))
                ->when($only, fn (Collection $rules) => $rules->filter(fn (array $rules, string $attribute): bool => $this->matchesAny($attribute, $only)))
                ->all()
        );

        return $this->withLocale($this->siteLocale(), fn () => $validator->fails() ? $validator->errors()->toArray() : []);
    }

    /**
     * The value of every input_file_upload field for rules of other fields, keyed by handle:
     * a placeholder if the field has files, uploaded now or kept by a resumed submission,
     * otherwise null, as nothing else the request sends for the field is stored.
     *
     * Validation can't see the files themselves: Statamic removes uploaded files from the
     * data it validates, and InputFileUpload::preProcessValidatable() drops stored paths
     * of multi-file fields.
     *
     * @return array<string, string|null>
     */
    private function uploadPlaceholders(array $files): array
    {
        $currentPage = $this->uploadFields()->keys();

        return $this->uploadFields(currentPage: false)
            ->map(fn (Field $field, string $handle): ?string => ($currentPage->contains($handle) && $this->hasFiles($handle, $files)) || filled($this->submission?->get($handle))
                ? self::UPLOAD_PLACEHOLDER
                : null)
            ->all();
    }

    /**
     * The input_file_upload fields of the current page, or of all pages, including fields
     * of a site's own subclass of it, keyed by handle.
     *
     * @return Collection<string, Field>
     */
    private function uploadFields(bool $currentPage = true): Collection
    {
        return $this->fields($currentPage)->filter(fn (Field $field): bool => $this->isUploadField($field));
    }

    /**
     * @return Collection<string, Field>
     */
    private function fields(bool $currentPage = true): Collection
    {
        $blueprint = $this->form->blueprint();

        return $currentPage && $this->page
            ? collect($blueprint->tabs()->get($this->page)?->fields()->all() ?? [])
            : $blueprint->fields()->all();
    }

    private function isUploadField(Field $field): bool
    {
        return $field->fieldtype() instanceof InputFileUpload;
    }

    // The fieldtypes Statamic's SubmitForm passes files to.
    private function isStatamicUploadField(Field $field): bool
    {
        return in_array($field->fieldtype()->handle(), ['assets', 'files', 'form_upload'], true);
    }

    /**
     * The uploads a resumed partial submission already holds, keyed by handle.
     *
     * @param  Collection<string, Field>  $fields
     * @return array<string, mixed>
     */
    private function previousUploads(Collection $fields): array
    {
        if (! $this->submission) {
            return [];
        }

        return $fields->keys()
            ->mapWithKeys(fn (string $handle): array => [$handle => $this->submission->get($handle)])
            ->filter(fn (mixed $value): bool => filled($value))
            ->all();
    }

    private function discardStoredUploads(PendingUploads $pending): void
    {
        $handles = $pending->storedHandles();

        $pending->deleteStoredFiles();

        // Statamic keeps submissions it marks as spam for review. As it does for its own
        // uploads, the submission forgets the files that were just removed.
        if (! $this->retainedSpam || ! $this->submission || $handles === []) {
            return;
        }

        foreach ($handles as $handle) {
            $previous = $pending->previous($handle);

            $previous === null
                ? $this->submission->remove($handle)
                : $this->submission->set($handle, $previous);
        }

        $this->submission->saveQuietly();
    }

    /**
     * @return UploadedFile|array<int, UploadedFile>|null
     */
    private function uploadedFiles(string $handle, array $files): UploadedFile|array|null
    {
        // When Statamic validates during submit(), it passes only the files of its own
        // upload fields; ours were stored in PendingUploads by submit().
        return $files[$handle] ?? app(PendingUploads::class)->files($handle);
    }

    private function hasFiles(string $handle, array $files): bool
    {
        return $this->containsFiles($this->uploadedFiles($handle, $files));
    }

    private function containsFiles(mixed $value): bool
    {
        if ($value instanceof UploadedFile) {
            return true;
        }

        return is_array($value) && collect($value)->contains(fn ($item) => $this->containsFiles($item));
    }

    // Same as Statamic's SubmitForm::withoutFiles(), which is private.
    private function withoutFiles(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value) && $value !== []) {
                $value = $this->withoutFiles($value);
            }

            if ($value instanceof UploadedFile || $value === [] && $data[$key] !== []) {
                unset($data[$key]);
            } else {
                $data[$key] = $value;
            }
        }

        return $data;
    }

    /**
     * Whether a validation attribute ("cv", "cv.0") belongs to one of the fields.
     *
     * @param  array<int, string>  $handles
     */
    private function belongsToField(string $attribute, array $handles): bool
    {
        foreach ($handles as $handle) {
            if ($attribute === $handle || str_starts_with($attribute, $handle.'.')) {
                return true;
            }
        }

        return false;
    }

    // Same matching as Statamic's SubmitForm::shouldValidate(), which is private.
    private function matchesAny(string $attribute, array $only): bool
    {
        foreach ($only as $pattern) {
            $regex = '/^'.str_replace('\*', '[^.]+', preg_quote($pattern, '/')).'($|\..*)/';

            if (preg_match($regex, $attribute)) {
                return true;
            }
        }

        return false;
    }

    // Statamic validates in the language of the site the form was submitted from.
    private function siteLocale(): ?string
    {
        $previousUrl = ($referrer = request()->header('referer'))
            ? url()->to($referrer)
            : session()->previousUrl();

        return $previousUrl ? Site::findByUrl($previousUrl)?->lang() : null;
    }
}
