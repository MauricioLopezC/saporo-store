<?php

use App\Models\Branches\Branch;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->actingAs($this->user);
});

test('index lists branches', function () {
    Branch::factory()->count(3)->create();

    $this->get(route('branches.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('branches/index')
            ->has('branches.data', 3)
        );
});

test('guests cannot access branches', function () {
    Auth::logout();

    $this->get(route('branches.index'))->assertRedirect(route('login'));
});

test('create page renders', function () {
    $this->get(route('branches.create'))->assertOk();
});

test('store creates a branch', function () {
    $this->post(route('branches.store'), [
        'name' => 'Sucursal Norte',
        'address' => 'Av. Norte 100',
        'phone' => '555-1234',
        'is_active' => true,
    ])->assertRedirect(route('branches.index'));

    $this->assertDatabaseHas('branches', ['name' => 'Sucursal Norte']);
});

test('store validates required fields', function () {
    $this->post(route('branches.store'), [])
        ->assertSessionHasErrors(['name', 'address']);
});

test('edit page renders', function () {
    $branch = Branch::factory()->create();

    $this->get(route('branches.edit', $branch))->assertOk();
});

test('update modifies a branch', function () {
    $branch = Branch::factory()->create();

    $this->put(route('branches.update', $branch), [
        'name' => 'Sucursal Editada',
        'address' => 'Calle Nueva 99',
        'phone' => null,
        'is_active' => false,
    ])->assertRedirect(route('branches.index'));

    $this->assertDatabaseHas('branches', ['id' => $branch->id, 'name' => 'Sucursal Editada']);
});

test('destroy deletes a branch', function () {
    $branch = Branch::factory()->create();

    $this->delete(route('branches.destroy', $branch))
        ->assertRedirect(route('branches.index'));

    $this->assertModelMissing($branch);
});

test('store and update normalize sale prefix and validate uniqueness and format', function () {
    $this->post(route('branches.store'), [
        'name' => 'Sucursal Oeste',
        'sale_prefix' => ' suc1 ',
        'address' => 'Av. Oeste 100',
        'phone' => null,
        'is_active' => true,
    ])->assertRedirect(route('branches.index'));

    $branch = Branch::where('name', 'Sucursal Oeste')->firstOrFail();
    expect($branch->sale_prefix)->toBe('SUC1');

    $this->post(route('branches.store'), [
        'name' => 'Sucursal Duplicada',
        'sale_prefix' => 'SUC1',
        'address' => 'Av. Oeste 200',
        'is_active' => true,
    ])->assertSessionHasErrors('sale_prefix');

    $this->post(route('branches.store'), [
        'name' => 'Sucursal Inválida',
        'sale_prefix' => 'SUC-1',
        'address' => 'Av. Oeste 300',
        'is_active' => true,
    ])->assertSessionHasErrors('sale_prefix');

    $this->put(route('branches.update', $branch), [
        'name' => 'Sucursal Oeste',
        'sale_prefix' => 'suc9',
        'address' => 'Av. Oeste 100',
        'is_active' => true,
    ])->assertRedirect(route('branches.index'));

    expect($branch->fresh()->sale_prefix)->toBe('SUC9');
});
