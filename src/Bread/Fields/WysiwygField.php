<?php

namespace Jasmine\Jasmine\Bread\Fields;

class WysiwygField extends AbstractField
{
    protected string $component = 'wysiwyg-field';

    protected function valueJsonSchema(): array {
        return ['type' => 'string', 'contentMediaType' => 'text/html', 'description' => 'HTML.'];
    }
}
