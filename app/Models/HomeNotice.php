<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property bool $is_active
 * @property string|null $text
 */
final class HomeNotice extends Model
{
    protected $fillable = [
        'is_active',
        'text',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
        ];
    }

    public static function visible(): ?self
    {
        $notice = self::query()->first();
        if ($notice === null || ! $notice->is_active) {
            return null;
        }

        if (trim((string) $notice->text) === '') {
            return null;
        }

        return $notice;
    }
}
