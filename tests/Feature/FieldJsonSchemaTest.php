<?php

use Jasmine\Jasmine\Bread\Fields\CodeField;
use Jasmine\Jasmine\Bread\Fields\ColorField;
use Jasmine\Jasmine\Bread\Fields\DateField;
use Jasmine\Jasmine\Bread\Fields\FileField;
use Jasmine\Jasmine\Bread\Fields\GeocodingField;
use Jasmine\Jasmine\Bread\Fields\GroupedField;
use Jasmine\Jasmine\Bread\Fields\ImageField;
use Jasmine\Jasmine\Bread\Fields\InputField;
use Jasmine\Jasmine\Bread\Fields\JsonField;
use Jasmine\Jasmine\Bread\Fields\MultiSelectField;
use Jasmine\Jasmine\Bread\Fields\PermissionsField;
use Jasmine\Jasmine\Bread\Fields\SelectField;
use Jasmine\Jasmine\Bread\Fields\SwitchField;
use Jasmine\Jasmine\Bread\Fields\TextareaField;
use Jasmine\Jasmine\Bread\Fields\VideoField;
use Jasmine\Jasmine\Bread\Fields\WysiwygField;

it('describes each field type\'s value', function () {
    expect(InputField::for('a')->toJsonSchema())->toBe(['type' => 'string'])
        ->and(InputField::for('a')->setOptions(['type' => 'number'])->toJsonSchema())->toBe(['type' => 'number'])
        ->and(InputField::for('a')->setOptions(['type' => 'email'])->toJsonSchema()['format'])->toBe('email')
        ->and(TextareaField::for('a')->toJsonSchema())->toBe(['type' => 'string'])
        ->and(WysiwygField::for('a')->toJsonSchema()['contentMediaType'])->toBe('text/html')
        ->and(CodeField::for('a')->toJsonSchema()['type'])->toBe('string')
        ->and(SwitchField::for('a')->toJsonSchema())->toBe(['type' => 'boolean'])
        ->and(DateField::for('a')->toJsonSchema())->toBe(['type' => 'string', 'format' => 'date'])
        ->and(DateField::for('a')->setOptions(['type' => 'datetime-local'])->toJsonSchema()['description'])->toContain('YYYY-MM-DDTHH:MM')
        ->and(ColorField::for('a')->toJsonSchema()['pattern'])->toBe('^#[0-9a-fA-F]{6}$')
        ->and(JsonField::for('a')->toJsonSchema())->not->toHaveKey('type')
        ->and(FileField::for('a')->toJsonSchema()['type'])->toBe(['string', 'null'])
        ->and(array_keys(ImageField::for('a')->toJsonSchema()['properties']))->toBe(['src', 'alt', 'w', 'h'])
        ->and(VideoField::for('a')->toJsonSchema()['properties']['type']['enum'])->toBe(['youtube', 'vimeo', 'url', null])
        ->and(array_keys(GeocodingField::for('a')->toJsonSchema()['properties']))->toBe(['lat', 'lng', 'address']);
});

it('lists a select\'s values, and a multi-select\'s in single and multiple mode', function () {
    $select = SelectField::for('a')->setOptions(['options' => ['s' => 'Small', 'l' => 'Large']])->toJsonSchema();
    expect($select['enum'])->toBe(['s', 'l'])->and($select['description'])->toContain('s = Small');

    $options = [['value' => 1, 'label' => 'One'], ['value' => 2, 'label' => 'Two']];
    expect(MultiSelectField::for('a')->setOptions(['options' => $options])->toJsonSchema()['enum'])->toBe([1, 2])
        ->and(MultiSelectField::for('a')->setOptions(['options' => $options, 'mode' => 'multiple'])->toJsonSchema())
        ->toMatchArray(['type' => 'array'])
        ->and(MultiSelectField::for('a')->setOptions([
            'groups'  => true,
            'options' => [['label' => 'G', 'options' => $options]],
        ])->toJsonSchema()['enum'])->toBe([1, 2]);
});

it('nests a group\'s fields, and wraps a repeating field in an array', function () {
    $schema = GroupedField::for('slides')->setFields([
        InputField::for('title')->setValidation(['required']),
        ImageField::for('img'),
    ])->setRepeats(5)->toJsonSchema();

    expect($schema['type'])->toBe('array')
        ->and($schema['maxItems'])->toBe(5)
        ->and($schema['items']['type'])->toBe('object')
        ->and((array)$schema['items']['properties'])->toHaveKeys(['title', 'img'])
        ->and(((array)$schema['items']['properties'])['title']['x-validation'])->toBe(['required']);
});

it('carries the label, description and string rules', function () {
    $schema = InputField::for('title')->setLabel('Title')->setDescription('<b>Shown</b> on top')
        ->setValidation(['required', 'max:20', fn() => true])->toJsonSchema();

    expect($schema['description'])->toBe('Title Shown on top')
        ->and($schema['x-validation'])->toBe(['required', 'max:20']);
});

it('lists the grantable permissions, per locale where they may be', function () {
    $items = PermissionsField::for('permissions')->toJsonSchema()['items']['enum'];

    expect($items)->toContain('pages.home.edit');
});
