<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlacementPolicy extends Model
{
    public const DRIVE_ONLY = 'DRIVE_ONLY';

    public const ONE_OFFER = 'ONE_OFFER';

    public const SECOND_OFFER = 'SECOND_OFFER';

    public const MODES = [
        self::DRIVE_ONLY => 'Drive rules only',
        self::ONE_OFFER => 'One active offer',
        self::SECOND_OFFER => 'Allow a second offer by exception',
    ];

    public $incrementing = false;

    protected $fillable = ['mode', 'min_increase_percent', 'dream_company_ids'];

    protected function casts(): array
    {
        return [
            'min_increase_percent' => 'integer',
            'dream_company_ids' => 'array',
            'version' => 'integer',
        ];
    }

    public static function current(bool $lock = false): self
    {
        return self::query()->when($lock, fn ($q) => $q->sharedLock())->findOrFail(1);
    }

    public function settings(): array
    {
        return $this->only(['version', 'mode', 'min_increase_percent', 'dream_company_ids']);
    }
}
