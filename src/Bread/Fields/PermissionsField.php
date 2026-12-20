<?php

namespace Jasmine\Jasmine\Bread\Fields;

use Illuminate\Support\Str;
use Jasmine\Jasmine\Bread\BreadableContext;
use Jasmine\Jasmine\Facades\Jasmine;

/**
 * The permissions a user is granted. Those of models and pages make a matrix: a row for each
 * (`models.articles`), a column for each standard action (`edit`), and the actions an app adds to
 * one (`models.contracts.renew`) at the end of its row. Every other permission is listed in a
 * section named by its first segment (`tasks.queues.order` under "Tasks"). A localized permission
 * may also be granted per content locale. Its value is the flat list of grants (`models.articles.edit:he`).
 */
class PermissionsField extends AbstractField
{
    /** The actions the matrix has a column for, in order; any other action of a row is an extra. */
    public const array STANDARD_ACTIONS = ['browse', 'read', 'edit', 'add', 'delete', 'export'];

    protected string $component = 'permissions-field';

    public function getDefault(): array {
        return [];
    }

    protected function buildOptions(): array {
        $breadables = Jasmine::getBreadables();
        $pages = Jasmine::getPages();

        /** @var array<string, array{group: string, key: string, label: string, actions: list<string>, extra: list<string>, localized: list<string>}> $rows */
        $rows = [];

        /** @var array<string, array{key: string, label: string, items: list<array{permission: string, label: string, localized: bool}>}> $sections */
        $sections = [];

        foreach (Jasmine::getPermissions() as $permission) {
            $localized = Jasmine::isLocalizedPermission($permission);

            // a model's or page's own: models.<key>.<action>
            if (preg_match('/^(models|pages)\.([^.]+)\.([^.]+)$/', $permission, $m)) {
                [, $group, $thing, $action] = $m;
                $key = "$group.$thing";

                $rows[$key] ??= [
                    'group'     => $group,
                    'key'       => $key,
                    'label'     => match (true) {
                        $group === 'models' && isset($breadables[$thing]) => Jasmine::label($breadables[$thing]::getPluralName(), $thing),
                        $group === 'pages' && isset($pages[$thing])       => Jasmine::label($pages[$thing]::getPageName(), $thing),
                        default                                           => Str::headline($thing),
                    },
                    'actions'   => [],
                    'extra'     => [],
                    'localized' => [],
                ];

                $rows[$key]['actions'][] = $action;
                if (!in_array($action, self::STANDARD_ACTIONS, true)) $rows[$key]['extra'][] = $action;
                if ($localized) $rows[$key]['localized'][] = $action;

                continue;
            }

            // anything else, by its first segment: tasks.queues.order is "Queues · Order" under "Tasks"
            $parts = explode('.', $permission);
            $section = count($parts) > 1 ? array_shift($parts) : '';

            $sections[$section] ??= [
                'key'   => $section,
                'label' => $section === '' ? '' : Str::headline($section),
                'items' => [],
            ];
            $sections[$section]['items'][] = [
                'permission' => $permission,
                'label'      => implode(' · ', array_map(Str::headline(...), $parts)),
                'localized'  => $localized,
            ];
        }

        // the sections without a name of their own come last
        if (isset($sections[''])) {
            $unnamed = $sections[''];
            unset($sections['']);
            $sections[''] = $unnamed;
        }

        return [
            ...parent::buildOptions(),
            'rows'     => array_values($rows),
            'sections' => array_values($sections),
            'actions'  => self::STANDARD_ACTIONS,
            'locales'  => BreadableContext::contentLocales(),
        ];
    }

    /**
     * The grants as they should be kept: a list of distinct permission strings.
     *
     * @return list<string>
     */
    public static function normalize(mixed $value): array {
        if (!is_array($value)) return [];

        return array_values(array_unique(array_filter($value, fn($p) => is_string($p) && $p !== '')));
    }

    protected function valueJsonSchema(): array {
        $grants = [];
        foreach (Jasmine::getPermissions() as $permission) {
            $grants[] = $permission;
            if (Jasmine::isLocalizedPermission($permission)) foreach (BreadableContext::contentLocales() as $locale)
                $grants[] = "$permission:$locale";
        }

        return [
            'type'        => 'array',
            'items'       => ['enum' => $grants],
            'uniqueItems' => true,
            'description' => 'The permissions granted. A grant ending in ":<locale>" applies to that content locale only.',
        ];
    }
}
