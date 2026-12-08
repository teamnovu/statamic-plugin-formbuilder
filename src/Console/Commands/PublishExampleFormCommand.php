<?php

namespace Teamnovu\Formbuilder\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Statamic\Facades\Form;
use Statamic\Facades\YAML;
use Teamnovu\Formbuilder\Support\ExampleFormBlueprint;
use Teamnovu\Formbuilder\Support\Forms2;

class PublishExampleFormCommand extends Command
{
    protected $signature = 'formbuilder:publish-example-form {--force : Overwrite an existing example form}';

    protected $description = 'Publish a site-aware example form blueprint covering every formbuilder fieldtype';

    public function handle(): int
    {
        return Forms2::enabled() ? $this->publishFormFields() : $this->publishBlueprint();
    }

    // Statamic 6.44+: form fields are stored in the form file itself.
    private function publishFormFields(): int
    {
        $formPath = $this->formPath();
        $blueprintPath = $this->blueprintPath();

        // The form may also live in a database, and saving deletes a leftover blueprint.
        if (! $this->option('force') && (Form::find('template') || File::exists($blueprintPath))) {
            $this->error('Example form already exists. Re-run with --force to overwrite.');
            $this->line("  Form:      {$formPath}");
            $this->line("  Blueprint: {$blueprintPath}");

            return self::FAILURE;
        }

        $blueprint = new ExampleFormBlueprint;

        // Saving also deletes the blueprint of an earlier run on Statamic before 6.44.
        Form::make('template')->title('Template')->formFields($blueprint->toArray())->save();

        $this->info('Published example form for sites: '.implode(', ', $blueprint->sites()));
        $this->line("  Form: {$formPath}");

        return self::SUCCESS;
    }

    // Statamic before 6.44: form fields are stored in a form blueprint.
    private function publishBlueprint(): int
    {
        $blueprintPath = $this->blueprintPath();
        $formPath = $this->formPath();

        if (! $this->option('force') && (File::exists($blueprintPath) || File::exists($formPath))) {
            $this->error('Example form already exists. Re-run with --force to overwrite.');
            $this->line("  Blueprint: {$blueprintPath}");
            $this->line("  Form:      {$formPath}");

            return self::FAILURE;
        }

        $blueprint = new ExampleFormBlueprint;

        File::ensureDirectoryExists(dirname($blueprintPath));
        File::ensureDirectoryExists(dirname($formPath));

        File::put($blueprintPath, YAML::dump($blueprint->toArray()));
        File::put($formPath, YAML::dump([
            'title' => 'Template',
        ]));

        $sites = implode(', ', $blueprint->sites());

        $this->info('Published example form blueprint for sites: '.$sites);
        $this->line("  Blueprint: {$blueprintPath}");
        $this->line("  Form:      {$formPath}");

        return self::SUCCESS;
    }

    private function blueprintPath(): string
    {
        return rtrim($this->formsBlueprintDirectory(), '/').'/template.yaml';
    }

    private function formsBlueprintDirectory(): string
    {
        $paths = config('statamic.system.blueprints_path');

        if (is_array($paths) && isset($paths['forms'])) {
            return $paths['forms'];
        }

        $default = is_array($paths) ? $paths['default'] : $paths;

        return rtrim($default, '/').'/forms';
    }

    private function formPath(): string
    {
        return Form::make('template')->path();
    }
}
