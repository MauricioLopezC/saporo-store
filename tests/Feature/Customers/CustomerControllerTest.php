<?php

use App\Models\Customers\Customer;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

test('index lists customers', function () {
    Customer::factory()->count(3)->create();

    $this->get(route('customers.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('customers/index')
            ->has('customers.data', 3)
        );
});

test('guests cannot access customers', function () {
    Auth::logout();

    $this->get(route('customers.index'))->assertRedirect(route('login'));
});

test('create page renders', function () {
    $this->get(route('customers.create'))->assertOk();
});

test('store creates a customer', function () {
    $this->post(route('customers.store'), [
        'name' => 'Carlos Gomez',
        'email' => 'carlos@example.com',
        'phone' => '123456789',
        'address' => 'Calle Central 123',
        'document_type' => 'DNI',
        'document_number' => '987654321',
        'is_active' => true,
    ])->assertRedirect(route('customers.index'));

    $this->assertDatabaseHas('customers', [
        'name' => 'Carlos Gomez',
        'email' => 'carlos@example.com',
    ]);
});

test('store validates required fields', function () {
    $this->post(route('customers.store'), [])
        ->assertSessionHasErrors(['name']);
});

test('show displays customer details', function () {
    $customer = Customer::factory()->create();

    $this->get(route('customers.show', $customer))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('customers/show')
            ->has('customer')
        );
});

test('edit page renders', function () {
    $customer = Customer::factory()->create();

    $this->get(route('customers.edit', $customer))->assertOk();
});

test('update modifies a customer', function () {
    $customer = Customer::factory()->create();

    $this->put(route('customers.update', $customer), [
        'name' => 'Carlos Editado',
        'email' => 'carlos_new@example.com',
        'phone' => '987654321',
        'address' => 'Nueva direccion',
        'document_type' => 'DNI',
        'document_number' => '987654321',
        'is_active' => false,
    ])->assertRedirect(route('customers.index'));

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'name' => 'Carlos Editado',
    ]);
});

test('destroy soft deletes a customer', function () {
    $customer = Customer::factory()->create();

    $this->delete(route('customers.destroy', $customer))
        ->assertRedirect(route('customers.index'));

    $this->assertSoftDeleted($customer);
});

test('search returns active matching customers by name, email, or phone with limit 20', function () {
    Customer::factory()->create([
        'name' => 'Juan Pérez',
        'email' => 'juan.perez@example.com',
        'phone' => '1144556677',
        'is_active' => true,
    ]);
    Customer::factory()->create([
        'name' => 'Juan Inactivo',
        'email' => 'juan.inactivo@example.com',
        'phone' => '1199887766',
        'is_active' => false,
    ]);
    Customer::factory()
        ->count(25)
        ->sequence(fn ($sequence) => ['name' => "Cliente Frecuente {$sequence->index}"])
        ->create(['is_active' => true]);

    $this->getJson(route('customers.search', ['q' => 'juan.perez']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.name', 'Juan Pérez');

    $this->getJson(route('customers.search', ['q' => '1144556677']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.name', 'Juan Pérez');

    $this->getJson(route('customers.search', ['q' => 'Cliente Frecuente']))
        ->assertOk()
        ->assertJsonCount(20);

    Auth::logout();
    $this->getJson(route('customers.search'))->assertUnauthorized();
});
