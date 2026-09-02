<?php

namespace App\Policies;

use App\Models\PerfilInteresse;
use App\Models\User;

class PerfilInteressePolicy
{
    /**
     * Ver um perfil (extra, fora do F1-F9: partilha) — o dono, ou alguém
     * com quem foi partilhado. Só ver: editar/apagar/partilhar continuam
     * reservados ao dono.
     */
    public function view(User $user, PerfilInteresse $perfilInteresse): bool
    {
        return $user->id === $perfilInteresse->user_id
            || $perfilInteresse->utilizadoresPartilhados()->where('users.id', $user->id)->exists();
    }

    public function update(User $user, PerfilInteresse $perfilInteresse): bool
    {
        return $user->id === $perfilInteresse->user_id;
    }

    public function delete(User $user, PerfilInteresse $perfilInteresse): bool
    {
        return $user->id === $perfilInteresse->user_id;
    }

    public function partilhar(User $user, PerfilInteresse $perfilInteresse): bool
    {
        return $user->id === $perfilInteresse->user_id;
    }
}
