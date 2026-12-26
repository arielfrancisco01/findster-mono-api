<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecoveryAnswer extends Model
{
    protected $fillable = ['recovery_request_id', 'question_id', 'question', 'answer', 'sort_order'];

    protected function casts(): array
    {
        return ['answer' => 'encrypted'];
    }
}
