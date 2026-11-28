<?php

namespace App\Http\Middleware;

use App\Enums\RequestStatus;
use App\Models\StaffRequest;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                'can' => fn () => $request->user() ? collect([
                    'view-roster', 'manage-roster', 'manage-master-data', 'decide-requests', 'submit-requests',
                ])->mapWithKeys(fn ($ability) => [$ability => Gate::allows($ability)])->all() : [],
            ],
            'openRequests' => fn () => $request->user()?->can('decide-requests')
                ? StaffRequest::where('status', RequestStatus::Open)->count()
                : null,
            // false: only the admin signs in, people get no login fields / invitations
            'staffLogin' => (bool) config('dialyse.staff_login'),
            // weekday colours for early / late shifts (Mo/Mi/Fr blue/red, Di/Do/Sa green/yellow)
            'shiftDayColors' => \App\Support\ShiftColors::forFrontend(),
            'flash' => fn () => ['success' => $request->session()->get('success')],
            'locale' => app()->getLocale(),
            'translations' => fn () => $this->translations(app()->getLocale()),
        ]);
    }

    /**
     * Flat key => string map from lang/{locale}.json, shared with React's t() helper.
     *
     * @return array<string, string>
     */
    protected function translations(string $locale): array
    {
        $load = function () use ($locale): array {
            $path = lang_path("$locale.json");

            return is_file($path) ? json_decode(file_get_contents($path), true) : [];
        };

        // Cache in production only, so edits to lang/*.json show up immediately in development.
        return app()->isProduction()
            ? cache()->rememberForever("translations.$locale", $load)
            : $load();
    }
}
