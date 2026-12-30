<?php

use App\Actions\Catalog\BulkUpsertCategoriesAction;
use App\Actions\Customers\BulkUpsertCustomersAction;
use App\Actions\Suppliers\BulkUpsertSuppliersAction;
use App\Models\Catalog\Category;
use App\Models\Customers\Customer;
use App\Models\Suppliers\Supplier;

// ---------------------------------------------------------------------------
// BulkUpsertCategoriesAction
// ---------------------------------------------------------------------------

test('bulk upsert categories dry run previews creates, updates, and unchanged with zero database writes', function () {
    $existingUpdated = Category::factory()->create([
        'name' => 'Herramientas Eléctricas',
        'description' => 'Descripción vieja',
        'is_active' => true,
    ]);

    $existingUnchanged = Category::factory()->create([
        'name' => 'Pinturería',
        'description' => 'Pinturas y accesorios',
        'is_active' => true,
    ]);

    $result = app(BulkUpsertCategoriesAction::class)->handle([
        [
            'name' => '  Plomería  ',
            'description' => 'Caños y conexiones',
            'is_active' => true,
        ],
        [
            'name' => '  herramientas eléctricas ',
            'description' => 'Descripción nueva',
        ],
        [
            'name' => 'Pinturería',
            'description' => 'Pinturas y accesorios',
            'is_active' => true,
        ],
    ], dryRun: true);

    expect($result->dry_run)->toBeTrue()
        ->and($result->hasErrors())->toBeFalse()
        ->and($result->summary)->toBe([
            'total' => 3,
            'to_create' => 1,
            'to_update' => 1,
            'unchanged' => 1,
            'errors' => 0,
        ])
        ->and($result->items[0]['status'])->toBe('create')
        ->and($result->items[0]['entity_id'])->toBeNull()
        ->and($result->items[1]['status'])->toBe('update')
        ->and($result->items[1]['match_by'])->toBe('name')
        ->and($result->items[1]['entity_id'])->toBe($existingUpdated->id)
        ->and($result->items[1]['changes'])->toHaveKeys(['name', 'description'])
        ->and($result->items[2]['status'])->toBe('unchanged')
        ->and($result->items[2]['entity_id'])->toBe($existingUnchanged->id);

    expect(Category::query()->count())->toBe(2)
        ->and($existingUpdated->fresh()->description)->toBe('Descripción vieja');
});

test('bulk upsert categories detects intra-batch duplicates, validation errors, and aborts atomically when skipInvalid is false', function () {
    $result = app(BulkUpsertCategoriesAction::class)->handle([
        ['name' => 'Ferretería'],
        ['name' => '  ferretería '],
        ['name' => ''],
        ['name' => str_repeat('a', 101)],
        ['name' => 'Electricidad', 'is_active' => 'not-a-bool'],
    ], dryRun: false, skipInvalid: false);

    expect($result->dry_run)->toBeFalse()
        ->and($result->hasErrors())->toBeTrue()
        ->and($result->meta['aborted'])->toBeTrue()
        ->and($result->summary['errors'])->toBe(4)
        ->and($result->items[0]['status'])->toBe('create')
        ->and($result->items[0]['entity_id'])->toBeNull()
        ->and($result->items[1]['status'])->toBe('error')
        ->and($result->items[1]['errors'][0])->toContain('Duplicate category name in batch')
        ->and($result->items[2]['status'])->toBe('error')
        ->and($result->items[3]['status'])->toBe('error')
        ->and($result->items[4]['status'])->toBe('error');

    expect(Category::query()->count())->toBe(0);
});

test('bulk upsert categories executes creates, updates, unchanged, and supports skipInvalid', function () {
    $existing = Category::factory()->create([
        'name' => 'Tornillería',
        'description' => 'Original',
        'is_active' => true,
    ]);

    $unchanged = Category::factory()->create([
        'name' => 'Adhesivos',
        'description' => 'Pegamentos',
        'is_active' => true,
    ]);

    $result = app(BulkUpsertCategoriesAction::class)->handle([
        ['name' => 'Jardinería', 'description' => 'Herramientas de jardín', 'is_active' => true],
        ['name' => 'tornillería', 'description' => 'Actualizada', 'is_active' => false],
        ['name' => 'Adhesivos', 'description' => 'Pegamentos', 'is_active' => true],
        ['name' => ''],
    ], dryRun: false, skipInvalid: true);

    expect($result->dry_run)->toBeFalse()
        ->and($result->meta['aborted'])->toBeFalse()
        ->and($result->summary)->toBe([
            'total' => 4,
            'created' => 1,
            'updated' => 1,
            'unchanged' => 1,
            'errors' => 1,
        ])
        ->and($result->items[0]['entity_id'])->toBeInt()
        ->and($result->items[1]['entity_id'])->toBe($existing->id)
        ->and($result->items[2]['entity_id'])->toBe($unchanged->id)
        ->and($result->items[3]['status'])->toBe('error');

    $created = Category::query()->where('name', 'Jardinería')->first();
    expect($created)->not->toBeNull()
        ->and($created->id)->toBe($result->items[0]['entity_id'])
        ->and($existing->fresh()->description)->toBe('Actualizada')
        ->and((bool) $existing->fresh()->is_active)->toBeFalse();
});

// ---------------------------------------------------------------------------
// BulkUpsertSuppliersAction
// ---------------------------------------------------------------------------

test('bulk upsert suppliers dry run matches by email or name with zero database writes', function () {
    $byEmail = Supplier::factory()->create([
        'name' => 'Distribuidora Sur',
        'email' => 'ventas@sur.com',
        'phone' => '1111-1111',
        'is_active' => true,
    ]);

    $byName = Supplier::factory()->create([
        'name' => 'Bulonera Central',
        'email' => null,
        'phone' => '2222-2222',
        'is_active' => true,
    ]);

    $result = app(BulkUpsertSuppliersAction::class)->handle([
        [
            'name' => 'Pinturas del Norte',
            'email' => 'contacto@norte.com',
            'phone' => '3333-3333',
        ],
        [
            'email' => '  VENTAS@SUR.COM  ',
            'phone' => '9999-9999',
        ],
        [
            'name' => '  Bulonera Central ',
            'phone' => '2222-2222',
        ],
    ], dryRun: true);

    expect($result->dry_run)->toBeTrue()
        ->and($result->summary)->toBe([
            'total' => 3,
            'to_create' => 1,
            'to_update' => 1,
            'unchanged' => 1,
            'errors' => 0,
        ])
        ->and($result->items[0]['status'])->toBe('create')
        ->and($result->items[1]['status'])->toBe('update')
        ->and($result->items[1]['match_by'])->toBe('email')
        ->and($result->items[1]['entity_id'])->toBe($byEmail->id)
        ->and($result->items[1]['changes'])->toBe([
            'email' => ['from' => 'ventas@sur.com', 'to' => 'VENTAS@SUR.COM'],
            'phone' => ['from' => '1111-1111', 'to' => '9999-9999'],
        ])
        ->and($result->items[2]['status'])->toBe('unchanged')
        ->and($result->items[2]['match_by'])->toBe('name')
        ->and($result->items[2]['entity_id'])->toBe($byName->id);

    expect(Supplier::query()->count())->toBe(2)
        ->and($byEmail->fresh()->phone)->toBe('1111-1111')
        ->and($byName->fresh()->name)->toBe('Bulonera Central');
});

test('bulk upsert suppliers detects duplicates, cross-record conflicts, validation errors, and aborts atomically', function () {
    $supplierA = Supplier::factory()->create([
        'name' => 'Proveedor A',
        'email' => 'a@example.com',
    ]);

    Supplier::factory()->create([
        'name' => 'Proveedor B',
        'email' => 'b@example.com',
    ]);

    $deleted = Supplier::factory()->create([
        'name' => 'Proveedor Borrado',
        'email' => 'borrado@example.com',
    ]);
    $deleted->delete();

    $result = app(BulkUpsertSuppliersAction::class)->handle([
        ['name' => 'Nuevo Válido', 'email' => 'nuevo@example.com'],
        ['name' => '  nuevo válido ', 'email' => 'otro@example.com'],
        ['name' => 'Otro Nombre', 'email' => 'NUEVO@EXAMPLE.COM'],
        ['name' => 'Proveedor B', 'email' => 'a@example.com'],
        ['name' => 'Proveedor Borrado'],
        ['name' => '', 'email' => 'not-an-email', 'phone' => str_repeat('9', 21)],
    ], dryRun: false, skipInvalid: false);

    expect($result->meta['aborted'])->toBeTrue()
        ->and($result->hasErrors())->toBeTrue()
        ->and($result->summary['errors'])->toBe(5)
        ->and($result->items[1]['errors'][0])->toContain('Duplicate supplier name')
        ->and($result->items[2]['errors'][0])->toContain('Duplicate supplier email')
        ->and($result->items[3]['errors'][0])->toContain('already belongs to another supplier')
        ->and($result->items[4]['errors'][0])->toContain('deleted supplier')
        ->and($result->items[5]['status'])->toBe('error');

    expect(Supplier::query()->count())->toBe(2)
        ->and($supplierA->fresh()->name)->toBe('Proveedor A');
});

test('bulk upsert suppliers persists creates, updates, and unchanged rows in dryRun false', function () {
    $existingByEmail = Supplier::factory()->create([
        'name' => 'Ferremax',
        'email' => 'info@ferremax.com',
        'phone' => '1234',
        'is_active' => true,
    ]);

    $existingUnchanged = Supplier::factory()->create([
        'name' => 'Metalúrgica Paz',
        'email' => 'paz@example.com',
        'phone' => '5678',
        'is_active' => true,
    ]);

    $result = app(BulkUpsertSuppliersAction::class)->handle([
        [
            'name' => 'Cables del Oeste',
            'contact_name' => 'Carlos',
            'email' => 'carlos@oeste.com',
            'phone' => '4444-5555',
            'address' => 'Av. Rivadavia 100',
            'is_active' => true,
        ],
        [
            'email' => 'info@ferremax.com',
            'phone' => '9999',
        ],
        [
            'name' => 'Metalúrgica Paz',
            'email' => 'paz@example.com',
            'phone' => '5678',
            'is_active' => true,
        ],
    ], dryRun: false);

    expect($result->meta['aborted'])->toBeFalse()
        ->and($result->summary)->toBe([
            'total' => 3,
            'created' => 1,
            'updated' => 1,
            'unchanged' => 1,
            'errors' => 0,
        ])
        ->and($result->items[0]['entity_id'])->toBeInt()
        ->and($result->items[1]['entity_id'])->toBe($existingByEmail->id)
        ->and($result->items[2]['status'])->toBe('unchanged')
        ->and($result->items[2]['entity_id'])->toBe($existingUnchanged->id);

    expect(Supplier::query()->where('name', 'Cables del Oeste')->exists())->toBeTrue()
        ->and($existingByEmail->fresh()->phone)->toBe('9999')
        ->and($existingByEmail->fresh()->name)->toBe('Ferremax');
});

// ---------------------------------------------------------------------------
// BulkUpsertCustomersAction
// ---------------------------------------------------------------------------

test('bulk upsert customers dry run previews creates, updates, and unchanged with zero database writes', function () {
    $existingByEmail = Customer::factory()->create([
        'name' => 'María Gómez',
        'email' => 'maria@example.com',
        'phone' => '11-1111',
        'address' => 'Calle 1',
        'is_active' => true,
    ]);

    $existingUnchanged = Customer::factory()->create([
        'name' => 'Juan Pérez',
        'email' => 'juan@example.com',
        'phone' => '22-2222',
        'address' => 'Calle 2',
        'is_active' => true,
    ]);

    $result = app(BulkUpsertCustomersAction::class)->handle([
        [
            'name' => 'Lucía Fernández',
            'email' => 'lucia@example.com',
            'phone' => '33-3333',
            'address' => 'Calle 3',
        ],
        [
            'email' => 'MARIA@EXAMPLE.COM',
            'phone' => '11-9999',
        ],
        [
            'name' => 'Juan Pérez',
            'email' => 'juan@example.com',
            'phone' => '22-2222',
            'address' => 'Calle 2',
            'is_active' => true,
        ],
    ], dryRun: true);

    expect($result->dry_run)->toBeTrue()
        ->and($result->summary)->toBe([
            'total' => 3,
            'to_create' => 1,
            'to_update' => 1,
            'unchanged' => 1,
            'errors' => 0,
        ])
        ->and($result->items[0]['status'])->toBe('create')
        ->and($result->items[1]['status'])->toBe('update')
        ->and($result->items[1]['match_by'])->toBe('email')
        ->and($result->items[1]['entity_id'])->toBe($existingByEmail->id)
        ->and($result->items[2]['status'])->toBe('unchanged')
        ->and($result->items[2]['entity_id'])->toBe($existingUnchanged->id);

    expect(Customer::query()->count())->toBe(2)
        ->and($existingByEmail->fresh()->phone)->toBe('11-1111');
});

test('bulk upsert customers detects intra-batch duplicates, validation errors, and aborts atomically when skipInvalid is false', function () {
    $customerA = Customer::factory()->create([
        'name' => 'Cliente A',
        'email' => 'cliente-a@example.com',
        'phone' => '100',
    ]);

    Customer::factory()->create([
        'name' => 'Cliente B',
        'email' => 'cliente-b@example.com',
        'phone' => '200',
    ]);

    $deleted = Customer::factory()->create([
        'name' => 'Cliente Borrado',
        'email' => 'borrado@example.com',
        'phone' => '300',
    ]);
    $deleted->delete();

    $result = app(BulkUpsertCustomersAction::class)->handle([
        ['name' => 'Nuevo Cliente', 'email' => 'nuevo@example.com', 'phone' => '555'],
        ['name' => '  nuevo cliente ', 'email' => 'otro@example.com', 'phone' => '556'],
        ['name' => 'Otro Cliente', 'email' => 'NUEVO@EXAMPLE.COM', 'phone' => '557'],
        ['name' => 'Cliente B', 'email' => 'cliente-a@example.com', 'phone' => '100'],
        ['name' => 'Cliente Borrado', 'email' => 'nuevo-email@example.com', 'phone' => '300'],
        ['name' => 'Sin Teléfono', 'email' => 'sin-tel@example.com'],
        ['name' => 'Email Inválido', 'email' => 'bad-email', 'phone' => '999'],
    ], dryRun: false, skipInvalid: false);

    expect($result->meta['aborted'])->toBeTrue()
        ->and($result->hasErrors())->toBeTrue()
        ->and($result->summary['errors'])->toBe(6)
        ->and($result->items[0]['status'])->toBe('create')
        ->and($result->items[0]['entity_id'])->toBeNull()
        ->and($result->items[1]['errors'][0])->toContain('Duplicate customer name')
        ->and($result->items[2]['errors'][0])->toContain('Duplicate customer email')
        ->and($result->items[3]['errors'][0])->toContain('already belongs to another customer')
        ->and($result->items[4]['errors'][0])->toContain('deleted customer')
        ->and($result->items[5]['status'])->toBe('error')
        ->and($result->items[6]['status'])->toBe('error');

    expect(Customer::query()->count())->toBe(2)
        ->and($customerA->fresh()->name)->toBe('Cliente A');
});

test('bulk upsert customers persists creates, updates by email and name, unchanged, and supports skipInvalid', function () {
    $byEmail = Customer::factory()->create([
        'name' => 'Ana López',
        'email' => 'ana@example.com',
        'phone' => '11-0001',
        'address' => 'Vieja 1',
        'is_active' => true,
    ]);

    $byName = Customer::factory()->create([
        'name' => 'Pedro Ruiz',
        'email' => 'pedro@example.com',
        'phone' => '11-0002',
        'address' => null,
        'is_active' => true,
    ]);

    $unchanged = Customer::factory()->create([
        'name' => 'Sofía Díaz',
        'email' => 'sofia@example.com',
        'phone' => '11-0003',
        'address' => 'Centro',
        'is_active' => true,
    ]);

    $result = app(BulkUpsertCustomersAction::class)->handle([
        [
            'name' => 'Martín Silva',
            'email' => 'martin@example.com',
            'phone' => '11-0004',
            'address' => 'Norte',
            'is_active' => true,
        ],
        [
            'email' => 'ana@example.com',
            'address' => 'Nueva 1',
        ],
        [
            'name' => 'Pedro Ruiz',
            'phone' => '11-9002',
        ],
        [
            'name' => 'Sofía Díaz',
            'email' => 'sofia@example.com',
            'phone' => '11-0003',
            'address' => 'Centro',
            'is_active' => true,
        ],
        [
            'name' => 'Inválido sin email',
            'phone' => '11-0005',
        ],
    ], dryRun: false, skipInvalid: true);

    expect($result->meta['aborted'])->toBeFalse()
        ->and($result->summary)->toBe([
            'total' => 5,
            'created' => 1,
            'updated' => 2,
            'unchanged' => 1,
            'errors' => 1,
        ])
        ->and($result->items[0]['entity_id'])->toBeInt()
        ->and($result->items[1]['entity_id'])->toBe($byEmail->id)
        ->and($result->items[1]['match_by'])->toBe('email')
        ->and($result->items[2]['entity_id'])->toBe($byName->id)
        ->and($result->items[2]['match_by'])->toBe('name')
        ->and($result->items[3]['status'])->toBe('unchanged')
        ->and($result->items[4]['status'])->toBe('error');

    expect(Customer::query()->where('email', 'martin@example.com')->exists())->toBeTrue()
        ->and($byEmail->fresh()->address)->toBe('Nueva 1')
        ->and($byEmail->fresh()->phone)->toBe('11-0001')
        ->and($byName->fresh()->phone)->toBe('11-9002')
        ->and($byName->fresh()->email)->toBe('pedro@example.com')
        ->and($unchanged->fresh()->address)->toBe('Centro');
});
