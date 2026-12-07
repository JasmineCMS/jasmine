<?php

namespace Jasmine\Jasmine\Bread;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Jasmine\Jasmine\Bread\Manifest\Action;
use Jasmine\Jasmine\Bread\Manifest\ManifestFaker;
use Jasmine\Jasmine\Cards\Card;
use Spatie\EloquentSortable\SortableTrait;

trait Breadable
{
    use SortableTrait;

    public function buildSortQuery() {
        $q = static::query();

        if ($this->sortable['group_by'] ?? null) {
            $q->where($this->sortable['group_by'], $this->{$this->sortable['group_by']});
        }

        return $q;
    }

    public static function getBreadableKey(): string {
        return once(fn(): string => Str::of(class_basename(static::class))->plural()->kebab()->lower()->toString());
    }

    public static function getPluralName(): string {
        return once(fn(): string => Str::plural(Str::headline(class_basename(static::class))));
    }

    public static function getSingularName(): string {
        return once(fn(): string => Str::singular(Str::headline(class_basename(static::class))));
    }

    public static function getMenuIcon(): string {
        return 'bi-files';
    }

    public function getTitle(): string {
        return (string)$this->getKey();
    }

    public function getPublicUrl(): ?string {
        return null;
    }

    /** @return Builder<static> */
    public static function jasmineQuery(): Builder {
        return static::query();
    }

    /**
     * Cards shown above the browse table. Their renderers, props and actions get the
     * request and a {@see BrowseContext} holding the page's filtered query.
     *
     * @return array<string, Card>
     */
    public static function browseWidgets(): array {
        return [];
    }

    /**
     * The page sizes the browse table offers, in the order shown; the first is the default.
     *
     * @return non-empty-list<positive-int>
     */
    public static function browsePerPageOptions(): array {
        return [10, 25, 50, 100];
    }

    /** @return list<string> */
    public static function browseableTimestamps(): array {
        $model = new static;
        if (!$model->usesTimestamps()) return [];

        return array_values(array_filter([$model->getUpdatedAtColumn(), $model->getCreatedAtColumn()]));
    }

    public function browseActions(): array {
        $context = new BreadableContext($this::getBreadableKey(), $this::class);

        // the row's links stay in the content locale browsed
        $locale = $context->isLocalized() && is_string($l = request()->input('_locale')) ? ['_locale' => $l] : [];

        return [
            'view'   => $this->getPublicUrl() ? Action::for(name: 'view', icon: 'bi-link',
                url: $this->getPublicUrl(),
                target: '_blank',
                permission: $context->permission('view'),
            ) : null,
            'edit'   => Action::for(name: 'edit', icon: 'bi-pencil',
                url: route('jasmine.bread.edit', [
                    'breadable'   => $this::getBreadableKey(),
                    'breadableId' => $this->getKey(),
                    ...$locale,
                ]),
                permission: $context->permission('edit'),
            ),
            'clone'  => Action::for(name: 'clone', icon: 'bi-copy',
                url: route('jasmine.bread.clone', [
                    'breadable'   => $this::getBreadableKey(),
                    'breadableId' => $this->getKey(),
                    ...$locale,
                ]),
                permission: $context->permission('read'),
            ),
            'delete' => Action::for(name: 'delete', icon: 'bi-trash3',
                url: route('jasmine.bread.delete', [
                    'breadable'   => $this::getBreadableKey(),
                    'breadableId' => $this->getKey(),
                    ...$locale,
                ]),
                permission: $context->permission('delete'),
                confirm: ['are_you_sure_you_want_to_delete' => ['i' => $this->getTitle()]],
                method: 'DELETE',
            ),
        ];
    }

    public static function fake(bool $all = false, array $override = []): array {
        return ManifestFaker::fake(static::class, $all, $override);
    }
}
