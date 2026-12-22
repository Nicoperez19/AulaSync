<?php

namespace Database\Seeders;

use App\Models\Profesor;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // RUNs de usuarios base del sistema que no deben ser modificados
        $baseUserRuns = ['19716146', '11111111', '99999999', '00000000', '18687107', '16600867', '10044790', '10813458', '12769832', '19405833', '90000001'];

        // Crear usuarios base del sistema (siempre se crean/actualizan)
        User::updateOrCreate(
            ['run' => '19716146'],
            [
                'name' => 'Administrador',
                'email' => 'admin@ucsc.cl',
                'password' => bcrypt('password'),
                'celular' => '987654321',
                'direccion' => 'Calle Falsa 123',
                'fecha_nacimiento' => '1985-05-20',
                'is_superuser' => true,
            ]
        )->assignRole('Administrador');
        User::updateOrCreate(
            ['run' => '10044790'],
            [
                'name' => 'Christian Villagra O.',
                'email' => 'chvillagra@ucsc.cl',
                'password' => bcrypt('Logan5'),
                'celular' => '987654321',
                'direccion' => 'Calle Falsa 123',
                'fecha_nacimiento' => '1985-05-20',
            ]
        )->assignRole('Administrador');

        User::updateOrCreate(
            ['run' => '10813458'],
            [
                'name' => 'Epp Sanchez Sibyla Liselotte',
                'email' => 'sepp@ucsc.cl',
                'password' => bcrypt('Ep10813458'),
                'celular' => null,
                'direccion' => null,
                'fecha_nacimiento' => null,
                'id_universidad' => 'UCSC',
            ]
        )->assignRole('Administrador');

        User::updateOrCreate(
            ['run' => '12769832'],
            [
                'name' => 'Claudia Mora Méndez',
                'email' => 'cmora@ucsc.cl',
                'password' => bcrypt('Cm12769832'),
                'celular' => null,
                'direccion' => null,
                'fecha_nacimiento' => null,
                'id_universidad' => 'UCSC',
            ]
        )->assignRole('Director');

        User::updateOrCreate(
            ['run' => '18687107'],
            [
                'name' => 'Geraldin',
                'email' => 'gcuevas@ucsc.cl',
                'password' => bcrypt('password'),
                'celular' => '987654321',
                'direccion' => 'Calle Falsa 123',
                'fecha_nacimiento' => '1985-05-20',
                'id_sede' => 'TH',
                'id_universidad' => 'UCSC',
            ]
        )->assignRole('Administrador');

        User::updateOrCreate(
            ['run' => '16600867'],
            [
                'name' => 'Romina',
                'email' => 'rlizana@ucsc.cl',
                'password' => bcrypt('password'),
                'celular' => '987654321',
                'direccion' => 'Calle Falsa 123',
                'fecha_nacimiento' => '1985-05-20',
                'id_sede' => 'TH',
                'id_universidad' => 'UCSC',
            ]
        )->assignRole('Administrador');

        User::updateOrCreate(
            ['run' => '99999999'],
            [
                'name' => 'Usuario',
                'email' => 'Usuario@ucsc.cl',
                'password' => bcrypt('password'),
                'celular' => '912345678',
                'direccion' => 'Avenida Siempreviva 742',
                'fecha_nacimiento' => '1992-08-15',
            ]
        )->assignRole('Usuario');

        User::updateOrCreate(
            ['run' => '90000001'],
            [
                'name' => 'Soporte',
                'email' => 'soporte.sia@ucsc.cl',
                'password' => bcrypt('passwordsoporte'),
            ]
        )->assignRole('Soporte');

        User::updateOrCreate(
            ['run' => '00000000'],
            [
                'name' => 'Profesor',
                'email' => 'PlanoVirtualProfesor@ucsc.cl',
                'password' => bcrypt('password'),
                'celular' => '912345678',
                'direccion' => 'Avenida Siempreviva 742',
                'fecha_nacimiento' => '1992-08-15',
            ]
        )->assignRole('Profesor');

        User::updateOrCreate(
            ['run' => '13103602'],
            [
                'name' => 'Claudia Martinez',
                'email' => 'cmartinez@ucsc.cl',
                'password' => bcrypt('password'),
                'celular' => '912345678',
                'direccion' => 'Avenida Siempreviva 742',
                'fecha_nacimiento' => '1992-08-15',
                'id_sede' => 'TH',
                'id_universidad' => 'UCSC',
            ]
        )->assignRole('Administrador');

        User::updateOrCreate(
            ['run' => '19405833'],
            [
                'name' => 'Matías Nicolás Espinosa Olate',
                'email' => 'mespinosao@it.ucsc.cl',
                'password' => bcrypt('19405833'),
                'celular' => null,
                'direccion' => null,
                'fecha_nacimiento' => null,
                'id_sede' => 'CH',
                'id_universidad' => 'UCSC',
                'is_superuser' => false,
            ]
        )->assignRole('Estudiante en Práctica');

        // Crear usuarios automáticamente para todos los profesores (si estamos en contexto de tenant)
        // Solo intentar obtener profesores si estamos conectados a base de datos de tenant
        try {
            $profesores = Profesor::all();

            foreach ($profesores as $profesor) {
                // Verificar si el RUN corresponde a un usuario base protegido
                if (in_array($profesor->run_profesor, $baseUserRuns)) {
                    continue;  // Saltar usuarios base para no modificarlos
                }

                // Saltar si el RUN está vacío o es nulo
                if (empty($profesor->run_profesor)) {
                    continue;
                }

                // Usar updateOrCreate para evitar duplicados
                $newUser = User::updateOrCreate(
                    ['run' => $profesor->run_profesor],  // Condición de búsqueda
                    [
                        'name' => $profesor->name,
                        'email' => $profesor->email,
                        'password' => bcrypt($profesor->run_profesor),  // Contraseña es el mismo RUN
                        'celular' => $profesor->celular,
                        'direccion' => $profesor->direccion,
                        'fecha_nacimiento' => $profesor->fecha_nacimiento,
                        'id_universidad' => $profesor->id_universidad,
                        'id_facultad' => $profesor->id_facultad,
                        'id_carrera' => $profesor->id_carrera,
                        'id_area_academica' => $profesor->id_area_academica,
                    ]
                );

                // Asignar rol Profesor si existe y el usuario no tiene ya ese rol
                if (Role::where('name', 'Profesor')->exists()) {
                    if (! $newUser->hasRole('Profesor')) {
                        $newUser->assignRole('Profesor');
                    }
                }
            }
        } catch (\Exception $e) {
            // Si hay error al obtener profesores (ej. tabla no existe), continuar
            // Esto ocurre cuando se seedea solo la base de datos central sin tenants
        }
    }
}
