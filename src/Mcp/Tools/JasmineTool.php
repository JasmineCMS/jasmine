<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Database\Eloquent\Model;
use Jasmine\Jasmine\Bread\BreadableContext;
use Jasmine\Jasmine\Bread\BreadableInterface;
use Jasmine\Jasmine\Bread\Fields\AbstractField;
use Jasmine\Jasmine\Bread\Manifest\FieldsManifest;
use Jasmine\Jasmine\Facades\Jasmine;
use Jasmine\Jasmine\Http\Controllers\AuthController;
use Jasmine\Jasmine\Mcp\ApiBridge;
use Jasmine\Jasmine\Mcp\McpToggleable;
use Jasmine\Jasmine\Models\JasminePage;
use Jasmine\Jasmine\Models\JasmineUser;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

abstract class JasmineTool extends Tool
{
    protected function user(): JasmineUser {
        /** @var JasmineUser */
        return AuthController::guard()->user();
    }

    /**
     * Call a Jasmine API route. A failure comes back as the tool's error response.
     *
     * @param 'GET'|'POST'|'PUT'|'DELETE' $method
     */
    protected function api(string $method, string $route, array $params = [], array $data = []): array|Response {
        ['status' => $status, 'data' => $body] = ApiBridge::call($method, "jasmine.api.$route", $params, $data);

        if ($status < 400) return is_array($body) ? $body : ['content' => $body];

        $message = is_array($body) ? ($body['message'] ?? '') : '';

        return Response::error(match (true) {
            $status === 422 => $this->validationMessage(is_array($body) ? ($body['errors'] ?? []) : [], $message),
            $status === 403 => 'Not permitted: the user you act as does not have the permission for this, '
                . 'in this content locale.' . ($message && $message !== 'Forbidden' ? " ($message)" : ''),
            $status === 404 => 'Not found.' . ($message ? " ($message)" : ''),
            $status === 429 => 'Too many requests; wait and try again.',
            default         => "Failed ($status)." . ($message ? " $message" : ''),
        });
    }

    /** @param array<string, list<string>> $errors */
    private function validationMessage(array $errors, string $message): string {
        if ($errors === []) return "Invalid input. $message";

        $lines = [];
        foreach ($errors as $key => $messages) {
            // the form posts the fields under "v"
            $field = preg_replace('/^v\./', '', $key);
            foreach ((array)$messages as $m) $lines[] = "- $field: " . preg_replace('/\bv\.(?=\S)/', '', $m);
        }

        return "Nothing was saved; fix these and try again:\n" . implode("\n", $lines);
    }

    /** The `_locale` the API takes, when the agent named one. */
    protected function localeParam(Request $request): array {
        return array_filter(['_locale' => $request->get('locale')], fn($v) => $v !== null && $v !== '');
    }

    /**
     * The `_locale` for a read-then-save: the one asked for, or else the first the user may edit in.
     * Read and save must work in the same locale, and each defaults to its own (read's may differ).
     */
    protected function editLocaleParam(Request $request, BreadableContext $breadable): array {
        if (!$breadable->isLocalized()) return [];

        return ['_locale' => $request->get('locale') ?: $breadable->resolveLocale($this->user(), 'edit', null)];
    }

    protected function breadable(string $key): BreadableContext|Response {
        /** @var class-string<Model&BreadableInterface>|null $class */
        $class = Jasmine::getBreadables()[$key] ?? null;

        if (!$class) return Response::error("There is no breadable \"$key\". The overview tool lists them.");
        if (!self::enabledInMcp($class)) return Response::error("The breadable \"$key\" is not open to agents.");

        return new BreadableContext($key, $class);
    }

    protected function page(string $key): BreadableContext|Response {
        $class = Jasmine::getPage($key);

        if (!$class) return Response::error("There is no page \"$key\". The overview tool lists them.");
        if (!self::enabledInMcp($class)) return Response::error("The page \"$key\" is not open to agents.");

        return new BreadableContext($key, $class);
    }

    /**
     * Whether agents may reach it: anything not {@see McpToggleable} may.
     *
     * @param object|class-string $thing a breadable's or page's class, or a card
     */
    public static function enabledInMcp(object|string $thing): bool {
        if (is_string($thing)) {
            if (!is_subclass_of($thing, McpToggleable::class)) return true;
            $thing = new $thing;
        }

        return !$thing instanceof McpToggleable || $thing->mcpEnabled();
    }

    /** @return array<string, AbstractField> the form's fields by name */
    protected function fields(BreadableContext $breadable, Model&BreadableInterface $model): array {
        $manifest = $breadable->class::fieldsManifest($model);
        if (is_array($manifest)) $manifest = new FieldsManifest($manifest);

        $fields = [];
        foreach ($manifest->getFields() as $field) $fields[$field->getName()] = $field;

        return $fields;
    }

    /**
     * The JSON Schema of the form: one property per field, `required` from the fields' rules.
     *
     * @return array<string, mixed>
     */
    protected function formSchema(BreadableContext $breadable, Model&BreadableInterface $model): array {
        $properties = [];
        $required = [];
        foreach ($this->fields($breadable, $model) as $name => $field) {
            $properties[$name] = $field->toJsonSchema();
            if (in_array('required', $field->getValidation(), true)) $required[] = $name;
        }

        return array_filter([
            'type'       => 'object',
            'properties' => (object)$properties,
            'required'   => $required,
        ], fn($v) => $v !== []);
    }

    /**
     * The whole form to post, as the UI posts it: every field, with the changes over the current
     * values, and the field's default where there is neither. Saving hooks expect the whole form.
     *
     * @param array<string, mixed> $current the form values `read` returned, none for a new record
     * @param array<string, mixed> $changes
     * @return array<string, mixed>|Response
     */
    protected function form(
        BreadableContext $breadable,
        Model&BreadableInterface $model,
        array $current,
        array $changes,
    ): array|Response {
        $fields = $this->fields($breadable, $model);

        if ($unknown = array_diff(array_keys($changes), array_keys($fields))) return Response::error(
            'No such fields: ' . implode(', ', $unknown) . '. The fields are: ' . implode(', ', array_keys($fields)) . '.'
        );

        $values = [];
        foreach ($fields as $name => $field) $values[$name] = match (true) {
            array_key_exists($name, $changes) => $changes[$name],
            array_key_exists($name, $current) => $current[$name],
            $field->isRepeating()             => [],
            default                           => $field->toArray()['default'],
        };

        return $values;
    }

    /** The page's record, or a new one when nobody has opened it yet. */
    protected function pageModel(BreadableContext $page): Model&BreadableInterface {
        /** @var (Model&BreadableInterface)|null $model */
        $model = $page->newQuery()->where('name', $page->key)->first();

        return $model ?? $page->newInstance();
    }

    /** The record, or an error when there is none with this id. */
    protected function record(BreadableContext $breadable, string|int $id): (Model&BreadableInterface)|Response {
        return $breadable->newQuery()->find($id)
            ?? Response::error("There is no {$breadable->class::getSingularName()} with id \"$id\".");
    }

    /**
     * Read a record's or page's edit form through the API: its form values (every field, with its
     * default where it has none yet), the record's other attributes, its title and revisions.
     */
    protected function readForm(
        string $route,
        array $params,
        array $query,
        BreadableContext $breadable,
        Model&BreadableInterface $model,
    ): array|Response {
        $res = $this->api('GET', $route, $params, $query);
        if ($res instanceof Response) return $res;

        $ent = (array)($res['ent'] ?? []);
        $values = $this->form($breadable, $model, $ent, []);
        if ($values instanceof Response) return $values;

        return array_filter([
            'id'              => $res['id'] ?? null,
            'title'           => $res['title'] ?? null,
            'public_url'      => $res['publicUrl'] ?? null,
            'locale'          => $res['locale'] ?? null,
            'values'          => (object)$values,
            // shown, not editable: what the record holds beyond its form
            'other_attributes' => $this->isPage($breadable) || !($other = array_diff_key($ent, $values)) ? null : (object)$other,
            'loaded_revision'  => $res['loadedRev'] ?? null,
            'revisions'        => array_map(fn(array $r) => [
                'rev'    => $r['rev'],
                'locale' => $r['locale'],
                'by'     => $r['user']['name'] ?? null,
            ], $res['revisions'] ?? []),
        ], fn($v) => $v !== null);
    }

    /**
     * What a save did: the fields whose stored value changed, and the fields sent that are not
     * stored as sent (the model does not keep them, or a saving hook changed them).
     *
     * @param array<string, mixed> $before the form values before the save, none for a new record
     * @param array<string, mixed> $after  the form values read back after it
     * @param array<string, mixed> $sent   the fields the agent sent
     */
    protected function saveReport(array $before, array $after, array $sent): array {
        // loosely: the form round-trips numbers as strings and the like
        $changed = array_values(array_filter(array_keys($after), fn($k) => ($before[$k] ?? null) != $after[$k]));
        $notStored = array_values(array_filter(array_keys($sent), fn($k) => ($after[$k] ?? null) != $sent[$k]));

        return array_filter([
            'changed'    => $changed,
            'not_stored' => $notStored,
            'warning'    => $notStored ? 'These fields were sent but are not stored as sent: ' . implode(', ', $notStored)
                . '. The record may not keep them, or a saving hook changed them; read it to see what it holds.' : null,
        ], fn($v) => $v !== null && $v !== []);
    }

    /** The current form values of a record or page, for comparing before and after a save. */
    protected function currentForm(
        string $route,
        array $params,
        array $query,
        BreadableContext $breadable,
        Model&BreadableInterface $model,
    ): array|Response {
        $res = $this->api('GET', $route, $params, $query);
        if ($res instanceof Response) return $res;

        return $this->form($breadable, $model, (array)($res['ent'] ?? []), []);
    }

    protected function isPage(BreadableContext $breadable): bool {
        return is_a($breadable->class, JasminePage::class, true);
    }

    protected function json(mixed $data): Response {
        return Response::json($data);
    }
}
