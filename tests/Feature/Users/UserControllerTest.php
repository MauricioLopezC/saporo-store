<?php

use App\Enums\UserRole;
use App\Models\Branches\Branch;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

test('index lists users', function () {
    User::factory()->count(3)->create();

    $this->get(route('users.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('users/index')
            ->has('users.data')
            ->has('roles')
        );
});

test('guests cannot access users', function () {
    Auth::logout();

    $this->get(route('users.index'))->assertRedirect(route('login'));
});

test('create page renders', function () {
    $this->get(route('users.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('users/create')
            ->has('roles')
        );
});

test('store creates a user', function () {
    $this->post(route('users.store'), [
        'name' => 'Nuevo Usuario',
        'email' => 'nuevo@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'role' => UserRole::Employee->value,
    ])->assertRedirect(route('users.index'));

    $this->assertDatabaseHas('users', [
        'name' => 'Nuevo Usuario',
        'email' => 'nuevo@example.com',
        'role' => UserRole::Employee->value,
    ]);
});

test('store validates required fields', function () {
    $this->post(route('users.store'), [])
        ->assertSessionHasErrors(['name', 'email', 'password', 'role']);
});

test('edit page renders', function () {
    $user = User::factory()->create();

    $this->get(route('users.edit', $user))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('users/edit')
            ->has('user')
            ->has('roles')
        );
});

test('update modifies a user', function () {
    $user = User::factory()->create();

    $this->put(route('users.update', $user), [
        'name' => 'Nombre Modificado',
        'email' => 'modificado@example.com',
        'role' => UserRole::Employee->value,
    ])->assertRedirect(route('users.index'));

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'name' => 'Nombre Modificado',
        'role' => UserRole::Employee->value,
    ]);
});

test('destroy deletes another user when admin', function () {
    $otherUser = User::factory()->create();

    $this->delete(route('users.destroy', $otherUser))
        ->assertRedirect(route('users.index'));

    $this->assertDatabaseMissing('users', ['id' => $otherUser->id]);
});

test('destroy prevents self deletion', function () {
    $this->delete(route('users.destroy', $this->admin))
        ->assertForbidden();

    $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
});

test('store and update persist user default branch', function () {
    $branch = Branch::factory()->create(['is_active' => true]);

    $this->post(route('users.store'), [
        'name' => 'Cajero Central',
        'email' => 'cajero@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'role' => UserRole::Employee->value,
        'default_branch_id' => $branch->id,
    ])->assertRedirect(route('users.index'));

    $created = User::where('email', 'cajero@example.com')->firstOrFail();
    expect($created->default_branch_id)->toBe($branch->id);

    $otherBranch = Branch::factory()->create(['is_active' => true]);

    $this->put(route('users.update', $created), [
        'name' => 'Cajero Norte',
        'email' => 'cajero@example.com',
        'role' => UserRole::Employee->value,
        'default_branch_id' => $otherBranch->id,
    ])->assertRedirect(route('users.index'));

    expect($created->fresh()->default_branch_id)->toBe($otherBranch->id);
});
