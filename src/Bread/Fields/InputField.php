<?php

namespace Jasmine\Jasmine\Bread\Fields;

class InputField extends AbstractField
{
    protected string $component = 'input-field';

    /**
     * @param array{
     *     type?: 'text' | 'email' | 'number' | 'password' | 'range' | 'tel' | 'time' | 'url',
     *     placeholder?: string,
     *     pattern?: string,
     *     minlength?: int,
     *     maxlength?: int,
     *     min?: int|float,
     *     max?: int|float,
     *     step?: int|float,
     *     readonly?: bool,
     *     disabled?: bool,
     *     autofocus?: bool,
     *     autocomplete?: string,
     *     dir?: 'auto' | 'ltr' | 'rtl',
     * } $options
     */
    public function setOptions(array $options): static {
        return parent::setOptions($options);
    }

    protected function valueJsonSchema(): array {
        return match ($this->options['type'] ?? 'text') {
            'number', 'range' => ['type' => 'number'],
            'email'           => ['type' => 'string', 'format' => 'email'],
            'url'             => ['type' => 'string', 'format' => 'uri'],
            'date'            => ['type' => 'string', 'format' => 'date'],
            'datetime-local'  => ['type' => 'string', 'description' => 'Local date and time, YYYY-MM-DDTHH:MM.'],
            'time'            => ['type' => 'string', 'description' => 'Time, HH:MM.'],
            'color'           => ['type' => 'string', 'pattern' => '^#[0-9a-fA-F]{6}$'],
            default           => ['type' => 'string'],
        };
    }
}
