<?php

namespace App\Actions\Catalog;

use App\Data\Shared\BulkOperationResultData;
use App\Models\Catalog\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * @phpstan-import-type CreateCategoryInput from CreateCategoryAction
 * @phpstan-import-type UpdateCategoryInput from UpdateCategoryAction
 *
 * @phpstan-type BulkCategoryRow array{
 *     name?: mixed,
 *     description?: mixed,
 *     is_active?: mixed,
 * }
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
class BulkUpsertCategoriesAction
{
    public function __construct(
        public CreateCategoryAction $createCategory,
        public UpdateCategoryAction $updateCategory,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function handle(array $items, bool $dryRun = true, bool $skipInvalid = false): BulkOperationResultData
    {
        /** @var array<string, Category> $existingByName */
        $existingByName = [];

        foreach (Category::query()->get() as $category) {
            $existingByName[$this->normalizeKey($category->name)] = $category;
        }

        /** @var array<string, int> $seenNames */
        $seenNames = [];

        /** @var array<int, BulkResultItem> $results */
        $results = [];

        /** @var array<int, array{action: 'create', payload: CreateCategoryInput}|array{action: 'update', category: Category, payload: UpdateCategoryInput}> $operations */
        $operations = [];

        foreach (array_values($items) as $index => $rawItem) {
            $normalized = $this->normalizeRow($rawItem);
            $nameValue = is_string($normalized['name'] ?? null) ? $normalized['name'] : null;
            $identifier = $nameValue !== null && $nameValue !== '' ? $nameValue : null;

            $validator = Validator::make($normalized, [
                'name' => ['required', 'string', 'max:100'],
                'description' => ['nullable', 'string'],
                'is_active' => ['boolean'],
            ]);

            /** @var array<int, string> $errors */
            $errors = $validator->errors()->all();

            $nameKey = $identifier !== null ? $this->normalizeKey($identifier) : null;

            if ($nameKey !== null && array_key_exists($nameKey, $seenNames)) {
                $errors[] = "Duplicate category name in batch (already seen at row {$seenNames[$nameKey]}).";
            }

            if ($nameKey !== null && ! array_key_exists($nameKey, $seenNames)) {
                $seenNames[$nameKey] = $index;
            }

            if ($errors !== []) {
                $results[$index] = [
                    'index' => $index,
                    'status' => 'error',
                    'match_by' => null,
                    'identifier' => $identifier,
                    'entity_id' => null,
                    'changes' => [],
                    'errors' => $errors,
                    'warnings' => [],
                ];

                continue;
            }

            /** @var string $validName */
            $validName = $normalized['name'];

            /** @var string $validNameKey */
            $validNameKey = $nameKey;

            $existing = $existingByName[$validNameKey] ?? null;

            if ($existing === null) {
                /** @var CreateCategoryInput $createPayload */
                $createPayload = ['name' => $validName];

                if (array_key_exists('description', $normalized)) {
                    $createPayload['description'] = is_string($normalized['description']) ? $normalized['description'] : null;
                }

                if (array_key_exists('is_active', $normalized)) {
                    $createPayload['is_active'] = (bool) $normalized['is_active'];
                }

                $results[$index] = [
                    'index' => $index,
                    'status' => 'create',
                    'match_by' => null,
                    'identifier' => $validName,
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

            /** @var UpdateCategoryInput $updatePayload */
            $updatePayload = ['name' => $validName];

            /** @var array<string, mixed> $changes */
            $changes = [];

            if ($validName !== $existing->name) {
                $changes['name'] = ['from' => $existing->name, 'to' => $validName];
            }

            if (array_key_exists('description', $normalized)) {
                $newDescription = is_string($normalized['description']) ? $normalized['description'] : null;
                $updatePayload['description'] = $newDescription;

                if ($newDescription !== $existing->description) {
                    $changes['description'] = ['from' => $existing->description, 'to' => $newDescription];
                }
            }

            if (array_key_exists('is_active', $normalized)) {
                $newIsActive = (bool) $normalized['is_active'];
                $updatePayload['is_active'] = $newIsActive;

                if ($newIsActive !== (bool) $existing->is_active) {
                    $changes['is_active'] = ['from' => (bool) $existing->is_active, 'to' => $newIsActive];
                }
            }

            if ($changes === []) {
                $results[$index] = [
                    'index' => $index,
                    'status' => 'unchanged',
                    'match_by' => 'name',
                    'identifier' => $validName,
                    'entity_id' => $existing->id,
                    'changes' => [],
                    'errors' => [],
                    'warnings' => [],
                ];

                continue;
            }

            $results[$index] = [
                'index' => $index,
                'status' => 'update',
                'match_by' => 'name',
                'identifier' => $validName,
                'entity_id' => $existing->id,
                'changes' => $changes,
                'errors' => [],
                'warnings' => [],
            ];

            $operations[$index] = [
                'action' => 'update',
                'category' => $existing,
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
                    $ids[$index] = $this->createCategory->handle($operation['payload'])->id;
                } else {
                    $ids[$index] = $this->updateCategory->handle($operation['category'], $operation['payload'])->id;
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

        if (array_key_exists('description', $row)) {
            if (is_string($row['description'])) {
                $trimmed = trim($row['description']);
                $normalized['description'] = $trimmed === '' ? null : $trimmed;
            } else {
                $normalized['description'] = $row['description'];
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
