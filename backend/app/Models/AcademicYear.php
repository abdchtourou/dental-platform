<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An academic year (4th, 5th, …). The API identifies a year by its immutable `code`.
 *
 * The table is tiny, so code <-> id <-> Arabic name lookups go through an in-process map
 * loaded once (one query per request at most, no N+1 on lists). Any save clears it.
 */
class AcademicYear extends Model
{
    protected $fillable = ['code', 'name_ar', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    /** @var array<int, array{code: string, name_ar: string}>|null */
    private static ?array $map = null;

    protected static function booted(): void
    {
        static::saved(fn () => self::flushMap());
        static::deleted(fn () => self::flushMap());
    }

    public static function flushMap(): void
    {
        self::$map = null;
    }

    private static function map(bool $reload = false): array
    {
        if (self::$map === null || $reload) {
            self::$map = self::query()->toBase()->get(['id', 'code', 'name_ar'])
                ->mapWithKeys(fn ($y) => [(int) $y->id => ['code' => $y->code, 'name_ar' => $y->name_ar]])->all();
        }

        return self::$map;
    }

    public static function codeFor(?int $id): ?string
    {
        if ($id === null) {
            return null;
        }

        return (self::map()[$id] ?? self::map(true)[$id] ?? null)['code'] ?? null;
    }

    public static function labelFor(?int $id): ?string
    {
        if ($id === null) {
            return null;
        }

        return (self::map()[$id] ?? self::map(true)[$id] ?? null)['name_ar'] ?? null;
    }

    public static function idFor(?string $code): ?int
    {
        if ($code === null) {
            return null;
        }
        foreach ([false, true] as $reload) {
            foreach (self::map($reload) as $id => $year) {
                if ($year['code'] === $code) {
                    return $id;
                }
            }
        }

        throw new \InvalidArgumentException("Unknown academic year code [{$code}]");
    }

    public function courses()
    {
        return $this->hasMany(Course::class);
    }

    public function students()
    {
        return $this->hasMany(Student::class);
    }
}
