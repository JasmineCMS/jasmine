<?php

namespace Jasmine\Jasmine\Bread\Fields;

class ColorField extends AbstractField
{
    protected string $component = 'input-field';

    /**
     * @param array{
     *     format?: 'hex', // TODO
     *     presetColors?: string[],
     * } $options
     */
    public function setOptions(array $options): static {
        return parent::setOptions($options);
    }

    protected function buildOptions(): array {
        return [
            'type' => 'color',
            ...parent::buildOptions(),
        ];
    }

    protected function valueJsonSchema(): array {
        return ['type' => 'string', 'pattern' => '^#[0-9a-fA-F]{6}$'];
    }
}
