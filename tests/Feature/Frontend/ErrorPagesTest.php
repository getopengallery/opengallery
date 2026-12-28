<?php

use App\Enums\Role;
use App\Filament\Resources\Users\UserResource;
use Illuminate\Support\Facades\Route;

it('shows other refusals in the site\'s look with a way back', function () {
    $this->actingAs(userWithRole(Role::Moderator))
        ->get(UserResource::getUrl())
        ->assertForbidden()
        ->assertSee("You don't have access to this page")
        ->assertSee(route('home'));
});

it('renders error pages from the theme', function () {
    useFixtureThemes('contact-sheet');

    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('contact-sheet not found');
});

it('shows a plain not-found page with a way back', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('This page does not exist')
        ->assertSee(route('home'));
});

it('shows a page-expired notice on a stale form', function () {
    Route::get('/expired-test', fn () => abort(419));

    $this->get('/expired-test')
        ->assertStatus(419)
        ->assertSee('This page has expired');
});

it('renders the server error and maintenance pages without the database', function () {
    expect(view('errors.500')->render())->toContain('Something went wrong on our side')->toContain(url('/'))
        ->and(view('errors.503')->render())->toContain('We will be back soon')->toContain(url('/'));
});

it('lets the server error and maintenance pages follow the site\'s light or dark choice', function () {
    expect(view('errors.500')->render())->toContain('filament:theme:mode')
        ->and(view('errors.503')->render())->toContain('filament:theme:mode');
});

it('lets the Scrapbook not-found page follow the site\'s light or dark choice', function () {
    useTheme('scrapbook');

    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('filament:theme:mode', false);
});
