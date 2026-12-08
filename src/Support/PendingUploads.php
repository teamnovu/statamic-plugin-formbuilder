<?php

namespace Teamnovu\Formbuilder\Support;

use Illuminate\Http\UploadedFile;
use Statamic\Facades\AssetContainer;

/**
 * Request state shared between the formbuilder's SubmitForm and InputFileUpload.
 *
 * From Statamic 6.44 on, SubmitForm strips every uploaded file from the submitted data
 * before fields are processed. Teamnovu\Formbuilder\Forms2\SubmitForm stores the files
 * here, and InputFileUpload::process() picks them up. It also records which files were
 * stored, so they can be removed again when the submission is rejected.
 *
 * Bound as a scoped singleton. Before 6.44 nothing is set, and process() stores the files
 * in the submitted data.
 */
class PendingUploads
{
    /** @var array<string, UploadedFile|array<int, UploadedFile>> */
    private array $files = [];

    private bool $honeypotFilled = false;

    /** @var array<string, mixed> */
    private array $previous = [];

    /** @var array<string, array{container: string, paths: array<int, string>}> */
    private array $stored = [];

    /** @var array<int, array{container: string, paths: array<int, string>}> */
    private array $replaced = [];

    /**
     * @param  array<string, UploadedFile|array<int, UploadedFile>>  $files
     * @param  array<string, mixed>  $previous  Values a resumed partial submission already holds.
     */
    public function set(array $files, bool $honeypotFilled, array $previous = []): void
    {
        $this->clear();

        $this->files = $files;
        $this->honeypotFilled = $honeypotFilled;
        $this->previous = $previous;
    }

    /**
     * @return UploadedFile|array<int, UploadedFile>|null
     */
    public function files(?string $handle): UploadedFile|array|null
    {
        return $handle === null ? null : $this->files[$handle] ?? null;
    }

    public function honeypotFilled(): bool
    {
        return $this->honeypotFilled;
    }

    public function previous(?string $handle): mixed
    {
        return $handle === null ? null : $this->previous[$handle] ?? null;
    }

    /**
     * @param  array<int, string>  $paths
     */
    public function recordStored(string $handle, string $container, array $paths): void
    {
        $this->stored[$handle] = ['container' => $container, 'paths' => $paths];

        $previous = $this->previous($handle);

        if (filled($previous)) {
            $this->replaced[] = ['container' => $container, 'paths' => array_values(array_filter((array) $previous, is_string(...)))];
        }
    }

    /**
     * @return array<int, string>
     */
    public function storedHandles(): array
    {
        return array_keys($this->stored);
    }

    // The submission was rejected: remove the files stored for it during this request.
    public function deleteStoredFiles(): void
    {
        foreach ($this->stored as $upload) {
            $this->delete($upload);
        }

        $this->stored = [];
    }

    // The submission was saved: remove files that new uploads replaced on a resumed submission.
    public function deleteReplacedFiles(): void
    {
        foreach ($this->replaced as $upload) {
            $this->delete($upload);
        }

        $this->replaced = [];
    }

    public function clear(): void
    {
        $this->files = [];
        $this->honeypotFilled = false;
        $this->previous = [];
        $this->stored = [];
        $this->replaced = [];
    }

    /**
     * @param  array{container: string, paths: array<int, string>}  $upload
     */
    private function delete(array $upload): void
    {
        $container = AssetContainer::find($upload['container']);

        foreach ($upload['paths'] as $path) {
            $container?->asset($path)?->delete();
        }
    }
}
