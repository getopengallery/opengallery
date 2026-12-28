<?php

namespace Plugins\UiInventory\Http;

use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Number;
use Illuminate\Support\ViewErrorBag;
use Plugins\UiInventory\Fixtures;
use Plugins\UiInventory\Specimens;
use Symfony\Component\HttpFoundation\Response;

/**
 * /_inventory: the real components, section by section, for the theme in ?theme=
 * (see UiInventoryServiceProvider). /_inventory/frame/{name}: one overlay or full
 * page per frame, so dialogs, the lightbox and open menus never overlap.
 */
class InventoryController
{
    /** @var array<string, string> section => heading */
    public const SECTIONS = [
        'tokens' => 'Tokens',
        'base' => 'Base elements',
        'buttons' => 'Buttons and links',
        'forms' => 'Forms',
        'navigation' => 'Navigation',
        'albums' => 'Albums',
        'photos' => 'Photos',
        'feedback' => 'Feedback and people',
    ];

    /** @var list<string> */
    public const FRAMES = [
        'menu', 'account', 'modal', 'crop', 'focus',
        'lightbox', 'lightbox-info', 'lightbox-slideshow', 'lightbox-loading', 'lightbox-error', 'lightbox-full',
        'landing', 'login', 'login-error', 'register', 'forgot-password', 'two-factor',
        'album-password', 'guest-code', 'expired', 'guest-expired', 'forbidden',
        'error-403', 'error-404', 'error-419', 'error-429', 'error-500', 'error-503',
    ];

    public function index(Request $request): Response
    {
        $this->prepare($request);

        return response()->view('ui-inventory::page', [
            'fx' => new Fixtures($request->user()),
            'inv' => new Specimens,
            'sections' => self::SECTIONS,
            'frames' => self::FRAMES,
        ]);
    }

    public function frame(Request $request, string $frame): Response
    {
        abort_unless(in_array($frame, self::FRAMES, true), 404);

        $this->prepare($request);

        $fx = new Fixtures($request->user());
        $inv = new Specimens;
        $album = $fx->album();

        if (str_starts_with($frame, 'error-')) {
            return $inv->asGuest(fn () => response()->view('errors.'.substr($frame, 6)));
        }

        // Full pages as a visitor sees them, rendered from their real views.
        $pages = [
            'landing' => ['landing', []],
            'login' => ['auth.login', []],
            'login-error' => ['auth.login', []],
            'register' => ['auth.register', []],
            'forgot-password' => ['auth.forgot-password', []],
            'two-factor' => ['auth.two-factor-challenge', []],
            'album-password' => ['albums.password', ['album' => $album]],
            'guest-code' => ['albums.guest-code', ['album' => $album, 'token' => 'example', 'email' => 'm•••@example.com', 'failed' => false]],
            'expired' => ['albums.expired', ['album' => $album]],
            'guest-expired' => ['albums.guest-expired', ['album' => $album]],
            'forbidden' => ['albums.forbidden', []],
        ];

        if (isset($pages[$frame])) {
            [$view, $data] = $pages[$frame];

            if ($frame === 'login-error') {
                $this->shareErrors(['email' => [__('auth.failed')]], 'default');
            }

            return $inv->asGuest(fn () => response()->view($view, $data));
        }

        return response()->view('ui-inventory::frame', compact('frame', 'fx', 'inv'));
    }

    /** Language (?locale=) and the error messages the form specimens show. */
    private function prepare(Request $request): void
    {
        $locale = $request->query('locale');

        // SetLocale only knows the user's and the site's language, so the choice is applied here, after it.
        if (is_string($locale) && Locales::isAvailable($locale)) {
            app()->setLocale($locale);
            Number::useLocale($locale);
        }

        $this->shareErrors([
            'email' => [__('validation.email', ['attribute' => __('E-mail')])],
            'title' => [__('validation.required', ['attribute' => __('Title')]), __('validation.max.string', ['attribute' => __('Title'), 'max' => 255])],
        ], 'inventory');
    }

    /** @param array<string, list<string>> $messages */
    private function shareErrors(array $messages, string $bag): void
    {
        $errors = View::shared('errors');
        $errors = $errors instanceof ViewErrorBag ? $errors : new ViewErrorBag;
        $errors->put($bag, new MessageBag($messages));

        View::share('errors', $errors);
    }
}
