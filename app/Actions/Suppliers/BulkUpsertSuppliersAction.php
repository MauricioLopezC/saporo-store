<?php

namespace App\Actions\Suppliers;

use App\Data\Shared\BulkOperationResultData;
use App\Models\Suppliers\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * @phpstan-import-type CreateSupplierInput from CreateSupplierAction
 * @phpstan-import-type UpdateSupplierInput from UpdateSupplierAction
 *
 * @phpstan-type BulkResultItem array{
 *     index: int,
 *     status: 'create'|'update'|'unchanged'|'error',
 *     match_by: ?string,
 *     identifier: ?string,
 *     entity_id?: ?int,
 *     changes: array<string, mixed>,
 *     errors: array<int, string>,
 *     warnings: array<int, string>,
 * }
 */
class BulkUpsertSuppliersAction
{
    public function __construct(
        public CreateSupplierAction $createSupplier,
        public UpdateSupplierAction $updateSupplier,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function handle(array $items, bool $dryRun = true, bool $skipInvalid = false): BulkOperationResultData
    {
        /** @var array<string, Supplier> $activeByEmail */
        $activeByEmail = [];

        /** @var array<string, Supplier> $activeByName */
        $activeByName = [];

        /** @var array<string, Supplier> $allByEmail */
        $allByEmail = [];

        /** @var array<string, Supplier> $allByName */
        $allByName = [];

        foreach (Supplier::withTrashed()->get() as $supplier) {
            $nameKey = $this->normalizeKey($supplier->name);
            $allByName[$nameKey] = $supplier;

            if ($supplier->email !== null && trim($supplier->email) !== '') {
                $emailKey = $this->normalizeKey($supplier->email);
                $allByEmail[$emailKey] = $supplier;

                if (! $supplier->trashed()) {
                    $activeByEmail[$emailKey] = $supplier;
                }
            }

            if (! $supplier->trashed()) {
                $activeByName[$nameKey] = $supplier;
            }
        }

        /** @var array<string, int> $seenNames */
        $seenNames = [];

        /** @var array<string, int> $seenEmails */
        $seenEmails = [];

        /** @var array<int, int> $seenEntityIds */
        $seenEntityIds = [];

        /** @var array<int, BulkResultItem> $results */
        $results = [];

        /** @var array<int, array{action: 'create', payload: CreateSupplierInput}|array{action: 'update', supplier: Supplier, payload: UpdateSupplierInput}> $operations */
        $operations = [];

        foreach (array_values($items) as $index => $rawItem) {
            $normalized = $this->normalizeRow($rawItem);

            $rawEmail = is_string($normalized['email'] ?? null) ? $normalized['email'] : null;
            $rawName = is_string($normalized['name'] ?? null) ? $normalized['name'] : null;

            $emailKey = $rawEmail !== null && $rawEmail !== '' ? $this->normalizeKey($rawEmail) : null;
            $nameKey = $rawName !== null && $rawName !== '' ? $this->normalizeKey($rawName) : null;

            $matched = null;
            $matchBy = null;

            if ($emailKey !== null && array_key_exists($emailKey, $activeByEmail)) {
                $matched = $activeByEmail[$emailKey];
                $matchBy = 'email';
            } elseif ($nameKey !== null && array_key_exists($nameKey, $activeByName)) {
                $matched = $activeByName[$nameKey];
                $matchBy = 'name';
            }

            $validationInput = $normalized;

            if ($matched !== null && ! array_key_exists('name', $validationInput)) {
                $validationInput['name'] = $matched->name;
                $rawName = $matched->name;
                $nameKey = $this->normalizeKey($matched->name);
            }

            $identifier = $matchBy === 'email'
                ? $rawEmail
                : ($rawName !== null && $rawName !== '' ? $rawName : $rawEmail);

            $validator = Validator::make($validationInput, [
                'name' => ['required', 'string', 'max:150'],
                'contact_name' => ['nullable', 'string', 'max:150'],
                'email' => ['nullable', 'email', 'max:150'],
                'phone' => ['nullable', 'string', 'max:20'],
                'address' => ['nullable', 'string', 'max:255'],
                'is_active' => ['boolean'],
            ]);

            /** @var array<int, string> $errors */
            $errors = $validator->errors()->all();

            if ($nameKey !== null && array_key_exists($nameKey, $seenNames)) {
                $errors[] = "Duplicate supplier name in batch (already seen at row {$seenNames[$nameKey]}).";
            }

            if ($emailKey !== null && array_key_exists($emailKey, $seenEmails)) {
                $errors[] = "Duplicate supplier email in batch (already seen at row {$seenEmails[$emailKey]}).";
            }

            if ($matched !== null && array_key_exists($matched->id, $seenEntityIds)) {
                $errors[] = "Supplier already targeted in batch at row {$seenEntityIds[$matched->id]}.";
            }

            if ($nameKey !== null && array_key_exists($nameKey, $allByName)) {
                $conflictByName = $allByName[$nameKey];

                if ($matched === null || $conflictByName->id !== $matched->id) {
                    $errors[] = $conflictByName->trashed()
                        ? "Supplier name '{$rawName}' belongs to a deleted supplier."
                        : "Supplier name '{$rawName}' already belongs to another supplier.";
                }
            }

            if ($emailKey !== null && array_key_exists($emailKey, $allByEmail)) {
                $conflictByEmail = $allByEmail[$emailKey];

                if ($matched === null || $conflictByEmail->id !== $matched->id) {
                    $errors[] = $conflictByEmail->trashed()
                        ? "Supplier email '{$rawEmail}' belongs to a deleted supplier."
                        : "Supplier email '{$rawEmail}' already belongs to another supplier.";
                }
            }

            if ($nameKey !== null && ! array_key_exists($nameKey, $seenNames)) {
                $seenNames[$nameKey] = $index;
            }

            if ($emailKey !== null && ! array_key_exists($emailKey, $seenEmails)) {
                $seenEmails[$emailKey] = $index;
            }

            if ($matched !== null && ! array_key_exists($matched->id, $seenEntityIds)) {
                $seenEntityIds[$matched->id] = $index;
            }

            if ($errors !== []) {
                $results[$index] = [
                    'index' => $index,
                    'status' => 'error',
                    'match_by' => $matchBy,
                    'identifier' => $identifier,
                    'entity_id' => $matched?->id,
                    'changes' => [],
                    'errors' => $errors,
                    'warnings' => [],
                ];

                continue;
            }

            /** @var string $validName */
            $validName = $validationInput['name'];

            if ($matched === null) {
                /** @var CreateSupplierInput $createPayload */
                $createPayload = ['name' => $validName];

                foreach (['contact_name', 'email', 'phone', 'address'] as $optionalField) {
                    if (array_key_exists($optionalField, $normalized)) {
                        $createPayload[$optionalField] = is_string($normalized[$optionalField])
                            ? $normalized[$optionalField]
                            : null;
                    }
                }

                if (array_key_exists('is_active', $normalized)) {
                    $createPayload['is_active'] = (bool) $normalized['is_active'];
                }

                $results[$index] = [
                    'index' => $index,
                    'status' => 'create',
                    'match_by' => null,
                    'identifier' => $identifier,
                    'entity_id' => null,
                    'changes' => $createPayload,
                    'errors' => [],
                    'warnings' => [],
                ];

                $operations[$index] = [
                    'action' => 'create',
                    'payload' => $createPayload,
                ];

                continue;
            }

            /** @var UpdateSupplierInput $updatePayload */
            $updatePayload = ['name' => $validName];

            /** @var array<string, mixed> $changes */
            $changes = [];

            if ($validName !== $matched->name) {
                $changes['name'] = ['from' => $matched->name, 'to' => $validName];
            }

            if (array_key_exists('contact_name', $normalized)) {
                $newContactName = is_string($normalized['contact_name']) ? $normalized['contact_name'] : null;
                $updatePayload['contact_name'] = $newContactName;

                if ($newContactName !== $matched->contact_name) {
                    $changes['contact_name'] = ['from' => $matched->contact_name, 'to' => $newContactName];
                }
            }

            if (array_key_exists('email', $normalized)) {
                $newEmail = is_string($normalized['email']) ? $normalized['email'] : null;
                $updatePayload['email'] = $newEmail;

                if ($newEmail !== $matched->email) {
                    $changes['email'] = ['from' => $matched->email, 'to' => $newEmail];
                }
            }

            if (array_key_exists('phone', $normalized)) {
                $newPhone = is_string($normalized['phone']) ? $normalized['phone'] : null;
                $updatePayload['phone'] = $newPhone;

                if ($newPhone !== $matched->phone) {
                    $changes['phone'] = ['from' => $matched->phone, 'to' => $newPhone];
                }
            }

            if (array_key_exists('address', $normalized)) {
                $newAddress = is_string($normalized['address']) ? $normalized['address'] : null;
                $updatePayload['address'] = $newAddress;

                if ($newAddress !== $matched->address) {
                    $changes['address'] = ['from' => $matched->address, 'to' => $newAddress];
                }
            }

            if (array_key_exists('is_active', $normalized)) {
                $newIsActive = (bool) $normalized['is_active'];
                $updatePayload['is_active'] = $newIsActive;

                if ($newIsActive !== (bool) $matched->is_active) {
                    $changes['is_active'] = ['from' => (bool) $matched->is_active, 'to' => $newIsActive];
                }
            }

            if ($changes === []) {
                $results[$index] = [
                    'index' => $index,
                    'status' => 'unchanged',
                    'match_by' => $matchBy,
                    'identifier' => $identifier,
                    'entity_id' => $matched->id,
                    'changes' => [],
                    'errors' => [],
                    'warnings' => [],
                ];

                continue;
            }

            $results[$index] = [
                'index' => $index,
                'status' => 'update',
                'match_by' => $matchBy,
                'identifier' => $identifier,
                'entity_id' => $matched->id,
                'changes' => $changes,
                'errors' => [],
                'warnings' => [],
            ];

            $operations[$index] = [
                'action' => 'update',
                'supplier' => $matched,
                'payload' => $updatePayload,
            ];
        }

        if ($dryRun) {
            return BulkOperationResultData::fromItems(true, $results);
        }

        $hasErrors = false;

        foreach ($results as $result) {
            if ($result['status'] === 'error') {
                $hasErrors = true;

                break;
            }
        }

        if ($hasErrors && ! $skipInvalid) {
            return BulkOperationResultData::fromItems(false, $results, ['aborted' => true]);
        }

        /** @var array<int, int> $persistedIds */
        $persistedIds = DB::transaction(function () use ($operations): array {
            $ids = [];

            foreach ($operations as $index => $operation) {
                if ($operation['action'] === 'create') {
                    $ids[$index] = $this->createSupplier->handle($operation['payload'])->id;
                } else {
                    $ids[$index] = $this->updateSupplier->handle($operation['supplier'], $operation['payload'])->id;
                }
            }

            return $ids;
        });

        foreach ($results as $index => $result) {
            if (array_key_exists($index, $persistedIds)) {
                $result['entity_id'] = $persistedIds[$index];
                $results[$index] = $result;
            }
        }

        return BulkOperationResultData::fromItems(false, $results, ['aborted' => false]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        $normalized = [];

        if (array_key_exists('name', $row)) {
            $normalized['name'] = is_string($row['name']) ? trim($row['name']) : $row['name'];
        }

        foreach (['contact_name', 'email', 'phone', 'address'] as $nullableField) {
            if (array_key_exists($nullableField, $row)) {
                if (is_string($row[$nullableField])) {
                    $trimmed = trim($row[$nullableField]);
                    $normalized[$nullableField] = $trimmed === '' ? null : $trimmed;
                } else {
                    $normalized[$nullableField] = $row[$nullableField];
                }
            }
        }

        if (array_key_exists('is_active', $row)) {
            $normalized['is_active'] = $row['is_active'];
        }

        return $normalized;
    }

    private function normalizeKey(string $value): string
    {
        return mb_strtolower(trim($value), 'UTF-8');
    }
}
