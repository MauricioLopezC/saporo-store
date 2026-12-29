<?php

namespace App\Models\Catalog;

use App\Models\Users\User;
use Database\Factories\Catalog\PriceChangeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_id',
    'user_id',
    'previous_price',
    'new_price',
    'previous_cost',
    'new_cost',
    'percentage',
    'reason',
    'batch_id',
])]
class PriceChange extends Model
{
    /** @use HasFactory<PriceChangeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'previous_price' => 'decimal:2',
            'new_price' => 'decimal:2',
            'previous_cost' => 'decimal:2',
            'new_cost' => 'decimal:2',
            'percentage' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
