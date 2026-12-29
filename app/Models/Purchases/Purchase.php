<?php

namespace App\Models\Purchases;

use App\Enums\PurchaseStatus;
use App\Models\Branches\Branch;
use App\Models\Suppliers\Supplier;
use App\Models\Users\User;
use Database\Factories\Purchases\PurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['purchase_number', 'branch_id', 'supplier_id', 'user_id', 'status', 'invoice_number', 'total', 'notes', 'received_at'])]
class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => PurchaseStatus::class,
            'total' => 'decimal:2',
            'received_at' => 'datetime',
        ];
    }

    public function scopeReceived(Builder $query): Builder
    {
        return $query->where('status', PurchaseStatus::Received);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class)->orderBy('id');
    }
}
