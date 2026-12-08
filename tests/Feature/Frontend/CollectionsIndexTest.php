<?php

use App\Enums\Role;
use App\Enums\Visibility;
use App\Models\Album;
use App\Support\SiteSettings;

it('lists the top-level collections the visitor may see, and nothing else', function () {
    $parent = Album::factory()->visibility(Visibility::Public)->create();
    Album::factory()->collection()->visibility(Visibility::Public)->create(['title' => 'Travel']);
    Album::factory()->collection()->visibility(Visibility::Private)->create(['title' => 'Private shelf']);
    Album::factory()->collection()->visibility(Visibility::Public)->create(['title' => 'Nested shelf', 'parent_id' => $parent->id]);
    Album::factory()->visibility(Visibility::Public)->create(['title' => 'Plain album']);

    $this->get(route('collections.index'))
        ->assertOk()
        ->assertSee('Travel')
        ->assertDontSee('Private shelf')
        ->assertDontSee('Nested shelf')
        ->assertDontSee('Plain album');
});

it('pages through the collections and has an empty state', function () {
    $this->get(route('collections.index'))->assertOk()->assertSee('There are no collections here yet.');

    Album::factory()->count(25)->collection()->visibility(Visibility::Public)->create();

    expect($this->get(route('collections.index'))->viewData('collections'))->toHaveCount(24);
    expect($this->get(route('collections.index', ['page' => 2]))->viewData('collections'))->toHaveCount(1);
});

it('is not found while collections are turned off', function () {
    Album::factory()->collection()->visibility(Visibility::Public)->create();
    applySiteSettings([SiteSettings::COLLECTIONS => false]);

    $this->get(route('collections.index'))->assertNotFound();
});

it('sends guests home while public albums are turned off, but not signed-in members', function () {
    Album::factory()->collection()->visibility(Visibility::Public)->create(['title' => 'Travel']);
    applySiteSettings([SiteSettings::PUBLIC_ALBUMS => false]);

    $this->get(route('collections.index'))->assertRedirect(route('home'));
    $this->actingAs(userWithRole(Role::User))->get(route('collections.index'))->assertOk()->assertSee('Travel');
});
