<?php


declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$pdo = obtenerConexion();

function fechaRelativa(int $dias): string
{
    $dt = new DateTimeImmutable('today');
    if ($dias >= 0) {
        return $dt->modify("+{$dias} days")->format('Y-m-d');
    }
    $abs = abs($dias);
    return $dt->modify("-{$abs} days")->format('Y-m-d');
}

try {
    $pdo->beginTransaction();

    $usuariosBase = [
        [
            'nombre'   => 'Giovani Reyes Orellano',
            'username' => 'admin',
            'password' => 'admin123',
            'rol'      => 'ADMIN',
        ],
        [
            'nombre'   => 'Luis Herrera',
            'username' => 'entrenador1',
            'password' => 'entrena123',
            'rol'      => 'ENTRENADOR',
        ],
        [
            'nombre'   => 'Sofía Méndez',
            'username' => 'entrenador2',
            'password' => 'entrena123',
            'rol'      => 'ENTRENADOR',
        ],
    ];

    $idsUsuarios = [];
    $stmtBuscarUser = $pdo->prepare('SELECT id_usuario FROM usuarios WHERE username = ?');
    $stmtInsertUser = $pdo->prepare(
        'INSERT INTO usuarios (nombre, username, password_hash, rol, activo) VALUES (?, ?, ?, ?, 1)'
    );
    $stmtUpdateUser = $pdo->prepare(
        'UPDATE usuarios SET nombre = ?, password_hash = ?, rol = ?, activo = 1 WHERE id_usuario = ?'
    );

    foreach ($usuariosBase as $u) {
        $hash = password_hash($u['password'], PASSWORD_BCRYPT);
        $stmtBuscarUser->execute([$u['username']]);
        $existente = $stmtBuscarUser->fetch();

        if ($existente) {
            $idUsuario = (int) $existente['id_usuario'];
            $stmtUpdateUser->execute([$u['nombre'], $hash, $u['rol'], $idUsuario]);
        } else {
            $stmtInsertUser->execute([$u['nombre'], $u['username'], $hash, $u['rol']]);
            $idUsuario = (int) $pdo->lastInsertId();
        }
        $idsUsuarios[$u['username']] = $idUsuario;
    }

    $entrenadoresBase = [
        [
            'nombre'       => 'Luis Herrera',
            'especialidad' => 'Pesas / Hipertrofia',
            'turno'        => 'Matutino',
            'username'     => 'entrenador1',
        ],
        [
            'nombre'       => 'Sofía Méndez',
            'especialidad' => 'Funcional / Rehabilitación',
            'turno'        => 'Vespertino',
            'username'     => 'entrenador2',
        ],
    ];

    $idsEntrenadores = [];
    $stmtBuscarEnt = $pdo->prepare('SELECT id_entrenador FROM entrenadores WHERE id_usuario = ?');
    $stmtInsertEnt = $pdo->prepare(
        'INSERT INTO entrenadores (nombre, especialidad, turno, id_usuario, activo) VALUES (?, ?, ?, ?, 1)'
    );
    $stmtUpdateEnt = $pdo->prepare(
        'UPDATE entrenadores SET nombre = ?, especialidad = ?, turno = ?, activo = 1 WHERE id_entrenador = ?'
    );

    foreach ($entrenadoresBase as $ent) {
        $idUsuario = $idsUsuarios[$ent['username']];
        $stmtBuscarEnt->execute([$idUsuario]);
        $existente = $stmtBuscarEnt->fetch();

        if ($existente) {
            $idEnt = (int) $existente['id_entrenador'];
            $stmtUpdateEnt->execute([$ent['nombre'], $ent['especialidad'], $ent['turno'], $idEnt]);
        } else {
            $stmtInsertEnt->execute([$ent['nombre'], $ent['especialidad'], $ent['turno'], $idUsuario]);
            $idEnt = (int) $pdo->lastInsertId();
        }
        $idsEntrenadores[$ent['username']] = $idEnt;
    }

    // 3. Catálogo de 4 promociones
    $promocionesBase = [
        [1, 'Descuento Estudiante', 15.00, '15% de descuento en mensualidad con credencial escolar vigente.'],
        [2, 'Pago Anual Anticipado', 20.00, '20% de descuento por pago anticipado o tarifa anual.'],
        [3, 'Plan Pareja / Dúo', 10.00, '10% de descuento para socios inscritos en plan dúo.'],
        [4, 'Inscripción Gratis', 0.00, 'Beneficio en cuota de inscripción; mensualidad regular.'],
    ];

    $stmtUpsertPromo = $pdo->prepare(
        'INSERT INTO promociones (id_promocion, nombre, descuento_pct, descripcion, activa)
         VALUES (?, ?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE
            nombre = VALUES(nombre),
            descuento_pct = VALUES(descuento_pct),
            descripcion = VALUES(descripcion),
            activa = 1'
    );
    foreach ($promocionesBase as $promo) {
        $stmtUpsertPromo->execute($promo);
    }

    // 4. 8 Miembros realistas con pagos, lesiones y promociones
    $idAdmin = $idsUsuarios['admin'];
    $idEnt1 = $idsEntrenadores['entrenador1'];
    $idEnt2 = $idsEntrenadores['entrenador2'];

    $miembrosSeed = [
        [
            'nombre'              => 'Carlos Mendoza López',
            'telefono'            => '4921112233',
            'fecha_inscripcion'   => fechaRelativa(-40),
            'nivel'               => 'Intermedio',
            'solicita_entrenador' => 1,
            'id_entrenador'       => $idEnt1,
            'pagos' => [
                ['fecha_pago' => fechaRelativa(-40), 'monto' => 200.00, 'metodo' => 'Efectivo', 'id_promocion' => null],
                ['fecha_pago' => fechaRelativa(-5),  'monto' => 200.00, 'metodo' => 'Transferencia', 'id_promocion' => null],
            ],
            'lesion' => [
                'tipo_lesion'   => 'Hombro derecho',
                'observaciones' => 'Molestia en manguito rotador, evitar press militar pesado.',
                'fecha'         => fechaRelativa(-20),
            ],
            'promocion' => null,
        ],
        [
            'nombre'              => 'Valeria Torres Aguilar',
            'telefono'            => '4922223344',
            'fecha_inscripcion'   => fechaRelativa(-3),
            'nivel'               => 'Principiante',
            'solicita_entrenador' => 1,
            'id_entrenador'       => $idEnt2,
            'pagos' => [
                ['fecha_pago' => fechaRelativa(-3), 'monto' => 170.00, 'metodo' => 'Tarjeta', 'id_promocion' => 1],
            ],
            'lesion' => null,
            'promocion' => [
                'id_promocion'  => 1,
                'observaciones' => 'Credencial universitaria vigente.',
                'fecha'         => fechaRelativa(-3),
            ],
        ],
        [
            'nombre'              => 'Diego Ramírez Soto',
            'telefono'            => '4923334455',
            'fecha_inscripcion'   => fechaRelativa(-62),
            'nivel'               => 'Avanzado',
            'solicita_entrenador' => 0,
            'id_entrenador'       => null,
            'pagos' => [
                ['fecha_pago' => fechaRelativa(-62), 'monto' => 200.00, 'metodo' => 'Efectivo', 'id_promocion' => null],
                ['fecha_pago' => fechaRelativa(-10), 'monto' => 160.00, 'metodo' => 'Transferencia', 'id_promocion' => 2],
            ],
            'lesion' => null,
            'promocion' => [
                'id_promocion'  => 2,
                'observaciones' => 'Tarifa anual anticipada aplicada.',
                'fecha'         => fechaRelativa(-10),
            ],
        ],
        [
            'nombre'              => 'Fernanda Castillo Ruiz',
            'telefono'            => '4924445566',
            'fecha_inscripcion'   => fechaRelativa(0),
            'nivel'               => 'Intermedio',
            'solicita_entrenador' => 1,
            'id_entrenador'       => null,
            'pagos' => [
                ['fecha_pago' => fechaRelativa(0), 'monto' => 180.00, 'metodo' => 'Efectivo', 'id_promocion' => 3],
            ],
            'lesion' => [
                'tipo_lesion'   => 'Rodilla izquierda',
                'observaciones' => 'Tendinitis rotuliana leve; sustituir sentadilla profunda por prensa controlada.',
                'fecha'         => fechaRelativa(0),
            ],
            'promocion' => [
                'id_promocion'  => 3,
                'observaciones' => 'Inscrita con plan dúo.',
                'fecha'         => fechaRelativa(0),
            ],
        ],
        [
            'nombre'              => 'Héctor Navarro Díaz',
            'telefono'            => '4925556677',
            'fecha_inscripcion'   => fechaRelativa(-15),
            'nivel'               => 'Principiante',
            'solicita_entrenador' => 0,
            'id_entrenador'       => null,
            'pagos' => [
                ['fecha_pago' => fechaRelativa(-15), 'monto' => 200.00, 'metodo' => 'Tarjeta', 'id_promocion' => 4],
            ],
            'lesion' => null,
            'promocion' => null,
        ],
        [
            'nombre'              => 'Mariana Vázquez Pérez',
            'telefono'            => '4926667788',
            'fecha_inscripcion'   => fechaRelativa(-45),
            'nivel'               => 'Avanzado',
            'solicita_entrenador' => 1,
            'id_entrenador'       => $idEnt2,
            'pagos' => [
                ['fecha_pago' => fechaRelativa(-45), 'monto' => 200.00, 'metodo' => 'Efectivo', 'id_promocion' => null],
            ],
            'lesion' => [
                'tipo_lesion'   => 'Espalda baja',
                'observaciones' => 'Lumbalgia previa; priorizar fortalecimiento de core y técnica.',
                'fecha'         => fechaRelativa(-45),
            ],
            'promocion' => null,
        ],
        [
            'nombre'              => 'Jorge Domínguez Silva',
            'telefono'            => '4927778899',
            'fecha_inscripcion'   => fechaRelativa(-38),
            'nivel'               => 'Intermedio',
            'solicita_entrenador' => 0,
            'id_entrenador'       => null,
            'pagos' => [
                ['fecha_pago' => fechaRelativa(-38), 'monto' => 200.00, 'metodo' => 'Transferencia', 'id_promocion' => null],
            ],
            'lesion' => null,
            'promocion' => null,
        ],
        [
            'nombre'              => 'Paola Salinas Morales',
            'telefono'            => '4928889900',
            'fecha_inscripcion'   => fechaRelativa(-60),
            'nivel'               => 'Principiante',
            'solicita_entrenador' => 1,
            'id_entrenador'       => null,
            'pagos' => [
                ['fecha_pago' => fechaRelativa(-60), 'monto' => 170.00, 'metodo' => 'Efectivo', 'id_promocion' => 1],
            ],
            'lesion' => null,
            'promocion' => null,
        ],
    ];

    $stmtBuscarMiembro = $pdo->prepare('SELECT id_miembro FROM miembros WHERE telefono = ?');
    $stmtInsertMiembro = $pdo->prepare(
        'INSERT INTO miembros (nombre, telefono, fecha_inscripcion, nivel, solicita_entrenador, id_entrenador, activo)
         VALUES (?, ?, ?, ?, ?, ?, 1)'
    );
    $stmtInsertPago = $pdo->prepare(
        'INSERT INTO pagos (id_miembro, fecha_pago, fecha_vencimiento, monto, metodo_pago, id_promocion, id_usuario)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmtInsertLesion = $pdo->prepare(
        'INSERT INTO lesiones (id_miembro, tipo_lesion, observaciones, fecha_registro, activa)
         VALUES (?, ?, ?, ?, 1)'
    );
    $stmtInsertMP = $pdo->prepare(
        'INSERT INTO miembro_promociones (id_miembro, id_promocion, observaciones, fecha_asignacion, activa)
         VALUES (?, ?, ?, ?, 1)'
    );

    $insertados = 0;
    foreach ($miembrosSeed as $m) {
        $stmtBuscarMiembro->execute([$m['telefono']]);
        if ($stmtBuscarMiembro->fetch()) {
            continue;
        }

        $stmtInsertMiembro->execute([
            $m['nombre'],
            $m['telefono'],
            $m['fecha_inscripcion'],
            $m['nivel'],
            $m['solicita_entrenador'],
            $m['id_entrenador'],
        ]);
        $idMiembro = (int) $pdo->lastInsertId();
        $insertados++;

        foreach ($m['pagos'] as $pago) {
            $fechaVenc = (new DateTimeImmutable($pago['fecha_pago']))
                ->modify('+' . DIAS_VIGENCIA_PAGO . ' days')
                ->format('Y-m-d');
            $stmtInsertPago->execute([
                $idMiembro,
                $pago['fecha_pago'],
                $fechaVenc,
                $pago['monto'],
                $pago['metodo'],
                $pago['id_promocion'],
                $idAdmin,
            ]);
        }

        if ($m['lesion'] !== null) {
            $stmtInsertLesion->execute([
                $idMiembro,
                $m['lesion']['tipo_lesion'],
                $m['lesion']['observaciones'],
                $m['lesion']['fecha'],
            ]);
        }

        if ($m['promocion'] !== null) {
            $stmtInsertMP->execute([
                $idMiembro,
                $m['promocion']['id_promocion'],
                $m['promocion']['observaciones'],
                $m['promocion']['fecha'],
            ]);
        }
    }

    $pdo->commit();
    echo "Seed completado. Usuarios/entrenadores/promociones actualizados; miembros nuevos insertados: {$insertados}\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Error en seed.php: ' . $e->getMessage() . "\n");
    exit(1);
}
