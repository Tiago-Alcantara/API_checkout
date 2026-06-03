<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'customer_name',
        'customer_email',
        'total',
        'status',
        'transaction_id',
        'card_last_digit',
    ];

    protected $casts = [
        'total' => 'decimal:2',
        'card_last_digit' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'order_items')
            ->withPivot(['quantity', 'unit_price', 'subtotal']);
    }

    /**
     * An order in a final state must not be reprocessed (webhook idempotency).
     */
    public function isFinal(): bool
    {
        return in_array($this->status, [self::STATUS_PAID, self::STATUS_FAILED], true);
    }
}
