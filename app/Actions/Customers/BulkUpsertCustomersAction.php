<?php

namespace App\Actions\Customers;

use App\Data\Shared\BulkOperationResultData;
use App\Models\Customers\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * @phpstan-import-type CreateCustomerInput from CreateCustomerAction
 * @phpstan-import-type UpdateCustomerInput from UpdateCustomerAction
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
class BulkUpsertCustomersAction
{
    public function __construct(
        public CreateCustomerAction $createCustomer,
        public UpdateCustomerAction $updateCustomer,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function handle(array $items, bool $dryRun = true, bool $skipInvalid = false): BulkOperationResultData
    {
        /** @var array<string, Customer> $activeByEmail */
        $activeByEmail = [];

        /** @var array<string, Customer> $activeByName */
        $activeByName = [];

        /** @var array<string, Customer> $allByEmail */
        $allByEmail = [];

        /** @var array<string, Customer> $allByName */
        $allByName = [];

        foreach (Customer::withTrashed()->get() as $customer) {
            $nameKey = $this->normalizeKey($customer->name);
            $emailKey = $this->normalizeKey($customer->email);

            $allByName[$nameKey] = $customer;
            $allByEmail[$emailKey] = $customer;

            if (! $customer->trashed()) {
                $activeByName[$nameKey] = $customer;
                $activeByEmail[$emailKey] = $customer;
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

        /** @var array<int, array{action: 'create', payload: CreateCustomerInput}|array{action: 'update', customer: Customer, payload: UpdateCustomerInput}> $operations */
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

            if ($matched !== null) {
                if (! array_key_exists('name', $validationInput)) {
                    $validationInput['name'] = $matched->name;
                    $rawName = $matched->name;
                    $nameKey = $this->normalizeKey($matched->name);
                }

                if (! array_key_exists('email', $validationInput)) {
                    $validationInput['email'] = $matched->email;
                    $rawEmail = $matched->email;
                    $emailKey = $this->normalizeKey($matched->email);
                }

                if (! array_key_exists('phone', $validationInput)) {
                    $validationInput['phone'] = $matched->phone;
                }
            }

            $identifier = $matchBy === 'email'
                ? $rawEmail
                : ($rawEmail !== null && $rawEmail !== '' ? $rawEmail : $rawName);

            $validator = Validator::make($validationInput, [
                'name' => ['required', 'string', 'max:100'],
                'email' => ['required', 'email', 'max:100'],
                'phone' => ['required', 'string', 'max:100'],
                'address' => ['nullable', 'string', 'max:255'],
                'is_active' => ['boolean'],
            ]);

            /** @var array<int, string> $errors */
            $errors = $validator->errors()->all();

            if ($nameKey !== null && array_key_exists($nameKey, $seenNames)) {
                $errors[] = "Duplicate customer name in batch (already seen at row {$seenNames[$nameKey]}).";
            }

            if ($emailKey !== null && array_key_exists($emailKey, $seenEmails)) {
                $errors[] = "Duplicate customer email in batch (already seen at row {$seenEmails[$emailKey]}).";
            }

            if ($matched !== null && array_key_exists($matched->id, $seenEntityIds)) {
                $errors[] = "Customer already targeted in batch at row {$seenEntityIds[$matched->id]}.";
            }

            if ($nameKey !== null && array_key_exists($nameKey, $allByName)) {
                $conflictByName = $allByName[$nameKey];

                if ($matched === null || $conflictByName->id !== $matched->id) {
                    $errors[] = $conflictByName->trashed()
                        ? "Customer name '{$rawName}' belongs to a deleted customer."
                        : "Customer name '{$rawName}' already belongs to another customer.";
                }
            }

            if ($emailKey !== null && array_key_exists($emailKey, $allByEmail)) {
                $conflictByEmail = $allByEmail[$emailKey];

                if ($matched === null || $conflictByEmail->id !== $matched->id) {
                    $errors[] = $conflictByEmail->trashed()
                        ? "Customer email '{$rawEmail}' belongs to a deleted customer."
                        : "Customer email '{$rawEmail}' already belongs to another customer.";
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

            /** @var string $validEmail */
            $validEmail = $validationInput['email'];

            /** @var string $validPhone */
            $validPhone = $validationInput['phone'];

            if ($matched === null) {
                /** @var CreateCustomerInput $createPayload */
                $createPayload = [
                    'name' => $validName,
                    'email' => $validEmail,
                    'phone' => $validPhone,
                ];

                if (array_key_exists('address', $normalized)) {
                    $createPayload['address'] = is_string($normalized['address']) ? $normalized['address'] : null;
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

            /** @var UpdateCustomerInput $updatePayload */
            $updatePayload = [
                'name' => $validName,
                'email' => $validEmail,
                'phone' => $validPhone,
            ];

            /** @var array<string, mixed> $changes */
            $changes = [];

            if ($validName !== $matched->name) {
                $changes['name'] = ['from' => $matched->name, 'to' => $validName];
            }

            if ($validEmail !== $matched->email) {
                $changes['email'] = ['from' => $matched->email, 'to' => $validEmail];
            }

            if ($validPhone !== $matched->phone) {
                $changes['phone'] = ['from' => $matched->phone, 'to' => $validPhone];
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
                'customer' => $matched,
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
                    $ids[$index] = $this->createCustomer->handle($operation['payload'])->id;
                } else {
                    $ids[$index] = $this->updateCustomer->handle($operation['customer'], $operation['payload'])->id;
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

        foreach (['name', 'email', 'phone'] as $requiredField) {
            if (array_key_exists($requiredField, $row)) {
                $normalized[$requiredField] = is_string($row[$requiredField])
                    ? trim($row[$requiredField])
                    : $row[$requiredField];
            }
        }

        if (array_key_exists('address', $row)) {
            if (is_string($row['address'])) {
                $trimmed = trim($row['address']);
                $normalized['address'] = $trimmed === '' ? null : $trimmed;
            } else {
                $normalized['address'] = $row['address'];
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
