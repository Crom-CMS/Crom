<?php

declare(strict_types=1);

namespace Crom\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Product extends Model
{
    protected $table = 'crom_test_products';

    protected $guarded = [];

    protected $casts = [
        'in_stock' => 'boolean',
        'price' => 'float',
        'meta' => 'array',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function related(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'crom_test_product_related', 'product_id', 'related_id');
    }
}
