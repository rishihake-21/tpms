<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrainingBatch extends Model
{
    protected $fillable = ['title', 'skill', 'trainer_id', 'department_id', 'graduation_year', 'target'];

    public function trainer()
    {
        return $this->belongsTo(User::class, 'trainer_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function members()
    {
        return $this->belongsToMany(Student::class, 'training_members', 'batch_id', 'student_id');
    }
}
