<?php

namespace Jasmine\Jasmine\Bread\Fields;

class SelectField extends AbstractField
{
    protected string $component = 'select-field';

    /**
     * @param array{
     *     options?: array<string, string>,
     *     multiple?: bool,
     *     readonly?: bool,
     * } $options
     */
    public function setOptions(array $options): static {
        return parent::setOptions($options);
    }

    protected function valueJsonSchema(): array {
        $options = $this->options['options'] ?? [];
        $values = array_map(strval(...), array_keys($options));
        $labels = implode(', ', array_map(fn($v, $l) => "$v = $l", $values, $options));
        $one = ['enum' => $values, ...($labels !== '' ? ['description' => "Options: $labels."] : [])];

        return !empty($this->options['multiple']) ? ['type' => 'array', 'items' => $one] : $one;
    }
}
