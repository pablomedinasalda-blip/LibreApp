<?php

namespace App\Policies;

use App\Models\Loan;
use App\Models\User;

class LoanPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Loan $loan): bool
    {
        return $user->role === 'admin'
            || (int) $loan->user_id === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Loan $loan): bool
    {
        return $user->role === 'admin'
            || (int) $loan->user_id === (int) $user->id;
    }

    public function delete(User $user, Loan $loan): bool
    {
        return $user->role === 'admin'
            || (int) $loan->user_id === (int) $user->id;
    }

    public function approve(User $user, Loan $loan): bool
    {
        return $user->role === 'admin';
    }

    public function reject(User $user, Loan $loan): bool
    {
        return $user->role === 'admin';
    }

    public function returnBook(User $user, Loan $loan): bool
    {
        return $user->role === 'admin';
    }
}