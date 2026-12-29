<?php

use App\Models\Catalog\Category;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->actingAs($this->user);
});

test('index lists categories', function () {
    Category::factory()->count(3)->create();

    $this->get(route('categories.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('categories/index')
            ->has('categories.data', 3)
        );
});

test('guests cannot access categories', function () {
    Auth::logout();

    $this->get(route('categories.index'))->assertRedirect(route('login'));
});

test('create page renders', function () {
    $this->get(route('categories.create'))->assertOk();
});

test('store creates a category', function () {
    $this->post(route('categories.store'), [
        'name' => 'Bebidas',
        'description' => 'Refrescos y jugos',
        'is_active' => true,
    ])->assertRedirect(route('categories.index'));

    $this->assertDatabaseHas('categories', [
        'name' => 'Bebidas',
        'description' => 'Refrescos y jugos',
    ]);
});

test('store validates required fields', function () {
    $this->post(route('categories.store'), [])
        ->assertSessionHasErrors(['name']);
});

test('edit page renders', function () {
    $category = Category::factory()->create();

    $this->get(route('categories.edit', $category))->assertOk();
});

test('update modifies a category', function () {
    $category = Category::factory()->create();

    $this->put(route('categories.update', $category), [
        'name' => 'Bebidas Actualizadas',
        'description' => 'Nueva descripcion',
        'is_active' => false,
    ])->assertRedirect(route('categories.index'));

    $this->assertDatabaseHas('categories', [
        'id' => $category->id,
        'name' => 'Bebidas Actualizadas',
    ]);
});

test('destroy deletes a category', function () {
    $category = Category::factory()->create();

    $this->delete(route('categories.destroy', $category))
        ->assertRedirect(route('categories.index'));

    $this->assertModelMissing($category);
});
