<?php

namespace Jasmine\Jasmine\Bread;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Jasmine\Jasmine\Facades\Jasmine;
use Jasmine\Jasmine\Models\JasminePage;
use Jasmine\Jasmine\Models\JasmineUser;

final readonly class BreadableContext
{
    /** @param class-string<BreadableInterface&Model> $class */
    public function __construct(public string $key, public string $class) {}

    public function newQuery(): Builder {
        return ($this->class)::jasmineQuery();
    }

    /** @param array{0: array<string, mixed>, 1?: array<string, mixed>}|null $create */
    public function find(string|int $id, ?array $create = null): Model&BreadableInterface {
        /** @var Model&BreadableInterface $model */
        $q = $this->newQuery();
        if (!$create) $model = $q->findOrFail($id);
        else $model = $q->firstOrCreate(...$create);

        return $model;
    }

    public function newInstance(): Model&BreadableInterface {
        /** @var Model&BreadableInterface $model */
        $model = new ($this->class)();

        return $model;
    }

    public function permission(string $action): string {
        $type = is_a($this->class, JasminePage::class, true) ? 'pages' : 'models';

        return "$type.$this->key.$action";
    }

    /** Is its content kept per locale, so that each of its permissions may also be granted per locale? */
    public function isLocalized(): bool {
        return self::localized($this->class);
    }

    /** @param class-string $class */
    public static function localized(string $class): bool {
        return method_exists($class, 'setLocale');
    }

    /** The content locales there are: the registered ones, or else the app's. */
    public static function contentLocales(): array {
        return Jasmine::getLocales() ?: [app()->getLocale()];
    }

    /**
     * May the user do this here? A breadable that is not localized ignores the locale; one that is
     * checks that locale, or with none, whether they may do it in any locale at all.
     */
    public function allows(JasmineUser $user, string $action, ?string $locale = null): bool {
        $permission = $this->permission($action);

        return $this->isLocalized() ? $user->jCanIn($permission, $locale) : $user->jCan($permission);
    }

    /** @return list<string> the content locales the user may do this in, none when it is not localized */
    public function allowedLocales(JasmineUser $user, string $action): array {
        if (!$this->isLocalized()) return [];

        return array_values(array_filter(self::contentLocales(), fn(string $l) => $this->allows($user, $action, $l)));
    }

    /**
     * The content locale a request works in: the one it asked for, or else the first the user may
     * do this in. None when the breadable is not localized.
     */
    public function resolveLocale(JasmineUser $user, string $action, ?string $requested): ?string {
        if (!$this->isLocalized()) return null;

        return $requested ?? $this->allowedLocales($user, $action)[0] ?? self::contentLocales()[0];
    }
}
