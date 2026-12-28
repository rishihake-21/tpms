<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobProposal extends Model
{
    protected $fillable = ['company_id', 'submitted_by', 'details'];

    protected $casts = ['details' => 'array'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
