<?php

namespace Teamnovu\Formbuilder\Forms2;

use Facades\Statamic\Fields\FieldtypeRepository;
use Statamic\Forms\Fields\FormFieldtypeRepository as StatamicFormFieldtypeRepository;

/**
 * Statamic 6.44+ only. Wraps the formbuilder fieldtypes, and fieldtypes a site derives
 * from them, in WrappedFieldtype instead of Statamic's Fallback. Other fieldtypes are
 * resolved by Statamic as before.
 */
class FormFieldtypeRepository extends StatamicFormFieldtypeRepository
{
    /** @var array<string, WrappedFieldtype> */
    private array $wrapped = [];

    public function find(string $handle)
    {
        $class = FieldtypeRepository::classes()->get($handle);

        if (! $class || ! $this->isFormbuilderFieldtype($class) || $this->classes()->has($handle)) {
            return parent::find($handle);
        }

        return clone ($this->wrapped[$handle] ??= (new WrappedFieldtype)->wrapping(app($class)));
    }

    private function isFormbuilderFieldtype(string $class): bool
    {
        foreach ([$class, ...class_parents($class)] as $type) {
            if (str_starts_with($type, 'Teamnovu\\Formbuilder\\Fieldtypes\\')) {
                return true;
            }
        }

        return false;
    }
}
