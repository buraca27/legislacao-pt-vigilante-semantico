<?php

namespace App\Policies;

use App\Models\PerfilInteresse;
use App\Models\User;

class PerfilInteressePolicy
{
    public function update(User $user, PerfilInteresse $perfilInteresse): bool
    {
        return $user->id === $perfilInteresse->user_id;
    }

    public function delete(User $user, PerfilInteresse $perfilInteresse): bool
    {
        return $user->id === $perfilInteresse->user_id;
    }
}
