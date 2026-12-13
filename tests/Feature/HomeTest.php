<?php

use App\Models\User;

test('guests see the home page with login and register links', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(__('Your CV, in Europass style, on your own link.'))
        ->assertSee(route('login'))
        ->assertSee(route('register'))
        ->assertDontSee('data-test="home-dashboard-link"', false);
});

test('authenticated users see a dashboard link on the home page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertSee('data-test="home-dashboard-link"', false)
        ->assertDontSee('data-test="home-register-link"', false);
});

test('the app navigation links back to the home page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(__('Home'))
        ->assertSee(route('home'));
});
