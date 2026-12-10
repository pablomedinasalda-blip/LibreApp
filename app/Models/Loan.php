<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loan extends Model
{
    protected $fillable = [
        'book_id',
        'user_id',
        'idempotency_key',
        'status',
        'loan_date',
        'due_date',
        'return_date',
        'notes',
    ];

    protected $casts = [
        'loan_date' => 'date',
        'due_date' => 'date',
        'return_date' => 'date',
    ];

    // Un préstamo pertenece a un libro.
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    // Un préstamo pertenece a un usuario.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Un préstamo tiene un historial de eventos.
    public function events(): HasMany
    {
        return $this->hasMany(LoanEvent::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }
}
