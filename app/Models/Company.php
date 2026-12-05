<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function drives(): HasMany
    {
        return $this->hasMany(PlacementDrive::class);
    }

    public function recruiters(): HasMany
    {
        return $this->hasMany(Recruiter::class);
    }

    public function placements(): HasMany
    {
        return $this->hasMany(Placement::class);
    }
}
