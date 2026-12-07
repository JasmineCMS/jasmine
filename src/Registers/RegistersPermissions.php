<?php

namespace Jasmine\Jasmine\Registers;

use Jasmine\Jasmine\Bread\BreadableContext;

trait RegistersPermissions
{
    /** @var array<string, string> */
    private array $permissions = [];

    /** @var array<string, true> the permissions that may also be granted for a single locale */
    private array $localizedPermissions = [];

    /**
     * @param bool $localized whether it may also be granted for one content locale at a time, as `$key:he`;
     *                        `$key` itself then grants it in every locale
     */
    public function registerPermission(string $key, bool $localized = false): void {
        $this->permissions[$key] = $key;

        if ($localized) $this->localizedPermissions[$key] = true;
        else unset($this->localizedPermissions[$key]);
    }

    /** @return array<string, string> */
    public function getPermissions(): array {
        return $this->permissions;
    }

    public function isLocalizedPermission(string $key): bool {
        return isset($this->localizedPermissions[$key]);
    }

    /** @return list<string> every grant there is: each permission, and each localized one in each content locale */
    public function getGrantablePermissions(): array {
        $res = [];
        foreach ($this->permissions as $key) {
            $res[] = $key;
            if ($this->isLocalizedPermission($key)) foreach (BreadableContext::contentLocales() as $l) $res[] = "$key:$l";
        }

        return $res;
    }
}
