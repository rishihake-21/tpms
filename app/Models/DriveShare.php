<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DriveShare extends Model
{
    public const MAX_WRONG_CODES = 20;

    protected $guarded = ['id'];
    protected $hidden = ['code_hash', 'token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime', 'revoked_at' => 'datetime',
            'include_resumes' => 'boolean', 'code_sent_at' => 'datetime',
        ];
    }

    public function drive()
    {
        return $this->belongsTo(PlacementDrive::class, 'drive_id');
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where('expires_at', '>', now())
            ->whereHas('drive', fn ($drive) => $drive
                ->whereColumn('placement_drives.company_id', 'drive_shares.company_id')
                ->whereIn('status', ['PUBLISHED', 'CLOSED'])
                ->whereHas('company', fn ($company) => $company->where('is_active', true)));
    }

    // Shared-link visitors are external, even if an unrelated portal login exists in this browser.
    public function activity(string $action, array $context = []): void
    {
        AuditLog::create([
            'actor_id' => null, 'actor_role' => 'company_guest', 'action' => 'share.'.$action,
            'subject_type' => 'DriveShare', 'subject_id' => $this->id,
            'meta' => ['recipient' => $this->recipient, 'drive_id' => $this->drive_id,
                'ip' => request()->ip()] + $context,
        ]);
    }
}
