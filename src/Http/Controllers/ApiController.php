<?php

namespace Jasmine\Jasmine\Http\Controllers;

use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Response;
use Jasmine\Jasmine\Facades\Jasmine;
use Jasmine\Jasmine\Http\Middleware\HandleInertiaRequests;
use Throwable;

class ApiController extends Controller
{
    private static function inertiaDelegate(string $class, string $method, array $params = []) {
        $res = app()->call([app($class), $method], $params);

        if ($res instanceof Response) {
            $rendered = $res->toResponse(\request());

            return response()->json($rendered->getData(true)['props'] ?? []);
        }

        if ($res instanceof RedirectResponse) return response()
            ->json(array_filter(['ok' => true, 'swal' => session()->pull('swal')]));

        return $res;
    }

    public function info(): array {
        // Check permission
        $user = AuthController::guard()->user();
        abort_unless($user->jCan('api.system.info'), 403);

        preg_match(
            '/^(?<commit>\S+)\s+branch\s\'(?<branch>.*)\'\sof\s(?<remote>.*)$/m',
            @file_get_contents(base_path('.git/FETCH_HEAD')) ?: '',
            $git
        );

        return [
            ...HandleInertiaRequests::getInfo(AuthController::guard()->user()),
            'uname' => php_uname(),
            'env'   => app()->environment(),
            'git'   => [
                'remote' => $git['remote'] ?? null,
                'branch' => $git['branch'] ?? null,
                'commit' => $git['commit'] ?? null,
            ],
        ];
    }

    public function dashboard() {
        return self::inertiaDelegate(AppController::class, 'dashboard');
    }

    /**
     * Search.
     *
     * Returns grouped results; each group corresponds to a page set or a
     * breadable the user has read access to. Only groups with matches are returned.
     *
     * @return   array{
     *   groups: array<array{
     *     key: string,
     *     label: string,
     *     icon: string,
     *     items: array<array{title: string, url: string}>
     *   }>
     * }
     */
    #[QueryParameter(name: 'q', description: 'search term, min 2 characters', type: 'string')]
    public function search() {
        return self::inertiaDelegate(AppController::class, 'search');
    }

    public function profileShow() {
        return self::inertiaDelegate(ProfileController::class, 'show');
    }

    public function profileSave() {
        if (in_array(request('_sec'), ['deleteWebauthn', 'createToken', 'password', 'otp'], true)) {
            throw ValidationException::withMessages([
                '_sec' => 'Operation not permitted via API',
            ]);
        }

        return self::inertiaDelegate(ProfileController::class, 'save');
    }

    public function profileWebauthnOptions() {
        return self::inertiaDelegate(ProfileController::class, 'webauthnOptions');
    }

    public function profileWebauthnRegister() {
        throw ValidationException::withMessages([
            'name' => 'Operation not permitted via API',
        ]);
    }

    public function listBreadables() {
        return array_filter(
            array_keys(Jasmine::getBreadables()),
            fn($v) => AuthController::guard()->user()->jCanIn("models.$v.browse")
        );
    }

    public function breadIndex() {
        return self::inertiaDelegate(BreadController::class, 'index');
    }

    public function breadEdit() {
        return self::inertiaDelegate(BreadController::class, 'edit');
    }

    /** Saves, and says which record was saved: the id a new one was given is otherwise lost with the redirect. */
    public function breadSave() {
        $res = app()->call([app(BreadController::class), 'save']);
        if (!$res instanceof RedirectResponse) return $res;

        // the save redirects to the record's edit route, whose parameters hold its id
        try {
            $id = app('router')->getRoutes()->match(Request::create($res->getTargetUrl()))->parameter('breadableId');
        } catch (Throwable) {
            $id = null;
        }

        return response()->json(array_filter(['ok' => true, 'swal' => session()->pull('swal'), 'id' => $id]));
    }

    public function breadFake() {
        return self::inertiaDelegate(BreadController::class, 'fake');
    }

    public function breadReorder() {
        return self::inertiaDelegate(BreadController::class, 'reorder');
    }

    public function breadDelete() {
        return self::inertiaDelegate(BreadController::class, 'delete');
    }

    public function notifications() {
        return self::inertiaDelegate(AppController::class, 'notifications');
    }

    public function readNotification(string $notification) {
        return self::inertiaDelegate(AppController::class, 'readNotification', compact('notification'));
    }

    public function readAllNotifications() {
        return self::inertiaDelegate(AppController::class, 'readAllNotifications');
    }

    public function listPages() {
        return array_filter(
            array_keys(Jasmine::getPages()),
            fn($v) => AuthController::guard()->user()->jCanIn("pages.$v.read")
        );
    }

    public function pageEdit() {
        return self::inertiaDelegate(PageController::class, 'edit');
    }

    public function pageSave() {
        return self::inertiaDelegate(PageController::class, 'save');
    }

    public function pageFake() {
        return self::inertiaDelegate(PageController::class, 'fake');
    }
}
