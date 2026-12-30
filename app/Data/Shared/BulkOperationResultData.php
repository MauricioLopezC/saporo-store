<?php

namespace App\Data\Shared;

use Spatie\LaravelData\Data;

class BulkOperationResultData extends Data
{
    /**
     * @param  array{
     *     total: int,
     *     to_create?: int,
     *     to_update?: int,
     *     created?: int,
     *     updated?: int,
     *     unchanged: int,
     *     errors: int,
     * }  $summary
     * @param  array<int, array{
     *     index: int,
     *     status: 'create'|'update'|'unchanged'|'error',
     *     match_by: ?string,
     *     identifier: ?string,
     *     entity_id?: ?int,
     *     changes: array<string, mixed>,
     *     errors: array<int, string>,
     *     warnings: array<int, string>,
     * }>  $items
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public bool $dry_run,
        public array $summary,
        public array $items,
        public array $meta = [],
    ) {}

    /**
     * @param  array<int, array{
     *     index: int,
     *     status: 'create'|'update'|'unchanged'|'error',
     *     match_by: ?string,
     *     identifier: ?string,
     *     entity_id?: ?int,
     *     changes: array<string, mixed>,
     *     errors: array<int, string>,
     *     warnings: array<int, string>,
     * }>  $items
     * @param  array<string, mixed>  $meta
     */
    public static function fromItems(bool $dryRun, array $items, array $meta = []): self
    {
        $createCount = 0;
        $updateCount = 0;
        $unchangedCount = 0;
        $errorCount = 0;

        foreach ($items as $item) {
            match ($item['status']) {
                'create' => $createCount++,
                'update' => $updateCount++,
                'unchanged' => $unchangedCount++,
                'error' => $errorCount++,
            };
        }

        $summary = $dryRun
            ? [
                'total' => count($items),
                'to_create' => $createCount,
                'to_update' => $updateCount,
                'unchanged' => $unchangedCount,
                'errors' => $errorCount,
            ]
            : [
                'total' => count($items),
                'created' => $createCount,
                'updated' => $updateCount,
                'unchanged' => $unchangedCount,
                'errors' => $errorCount,
            ];

        return new self(
            dry_run: $dryRun,
            summary: $summary,
            items: $items,
            meta: $meta,
        );
    }

    public function hasErrors(): bool
    {
        return $this->summary['errors'] > 0;
    }
}
