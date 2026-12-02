<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AssignPrincipalAdmin extends Command
{
    protected $signature = 'users:assign-principal-admin {user : ID de un usuario existente}';

    protected $description = 'Asigna el administrador principal si todavía no existe uno';

    public function handle(): int
    {
        $userId = filter_var($this->argument('user'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($userId === false) {
            $this->error('El ID debe ser un número entero positivo.');

            return self::FAILURE;
        }

        return DB::transaction(function () use ($userId): int {
            /**
             * Todas las ejecuciones bloquean la misma fila, incluso si aún no existe un admin.
             */
            User::query()->orderBy('id')->lockForUpdate()->first(['id']);

            $user = User::query()->lockForUpdate()->find($userId, ['id', 'role']);

            if ($user === null) {
                $this->error('No existe un usuario con ese ID.');

                return self::FAILURE;
            }

            $otherAdmin = User::query()
                ->where('role', User::ROLE_ADMIN)
                ->where('id', '!=', $userId)
                ->lockForUpdate()
                ->first(['id']);

            if ($otherAdmin !== null) {
                $this->error('Ya existe otro administrador principal. No se realizaron cambios.');

                return self::FAILURE;
            }

            if ($user->isAdmin()) {
                $this->info('Este usuario ya es el administrador principal. No se realizaron cambios.');

                return self::SUCCESS;
            }

            $user->role = User::ROLE_ADMIN;
            $user->save();

            $this->info('Administrador principal asignado al usuario '.$userId.'.');

            return self::SUCCESS;
        });
    }
}
