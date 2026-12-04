<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanEvent extends Model
{
    public const CREATED = 'created';
    public const UPDATED = 'updated';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const RETURNED = 'returned';
    public const OVERDUE = 'overdue';

    protected $fillable = [
        'loan_id',
        'user_id',
        'type',
        'from_status',
        'to_status',
        'description',
    ];

    // Un evento pertenece a un préstamo
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    // Usuario que realizó la acción (null si fue el sistema)
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
