<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PakSlug;
use Database\Factories\PakFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property PakSlug $slug
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pak newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pak newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pak query()
 *
 * @mixin \Eloquent
 */
final class Pak extends Model
{
    /** @use HasFactory<PakFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
    ];

    protected $casts = [
        'slug' => PakSlug::class,
    ];
}
