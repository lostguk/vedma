<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $product_disclaimer
 */
final class StoreSetting extends Model
{
    protected $fillable = [
        'product_disclaimer',
    ];

    public static function productDisclaimer(): ?string
    {
        $text = trim((string) self::query()->value('product_disclaimer'));

        return $text === '' ? null : $text;
    }
}
