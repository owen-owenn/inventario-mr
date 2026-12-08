<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/ventas_validacion.php';
require_once __DIR__ . '/ventas_almacenamiento.php';

function respuesta_venta(int $estado, array $datos): void {
    http_response_code($estado);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respuesta_venta(405, ['success' => false, 'error' => 'Usa el formulario Subir venta.']);
}
try {
    $entrada = json_decode(file_get_contents('php://input'), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($entrada)) throw new InvalidArgumentException('Datos de venta inválidos.');
    if (!isset($_SESSION['ventas_csrf'], $entrada['csrf']) || !is_string($entrada['csrf']) ||
        !hash_equals($_SESSION['ventas_csrf'], $entrada['csrf'])) {
        respuesta_venta(403, ['success' => false, 'error' => 'La sesión del formulario venció. Recarga la página.']);
    }
    $venta = validar_venta($entrada);
} catch (JsonException | InvalidArgumentException $error) {
    respuesta_venta(422, ['success' => false, 'error' => $error instanceof JsonException ? 'Datos de venta inválidos.' : $error->getMessage()]);
}
session_write_close();
$conn = null;
$en_transaccion = false;
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/db.php';
    $conn->set_charset('utf8mb4');

    // Instalación no destructiva; nunca modifica los equipos existentes.
    $tabla = $conn->query("SHOW TABLES LIKE 'ventas_equipos'");
    if ($tabla->num_rows === 0) {
        $conn->query(file_get_contents(__DIR__ . '/ventas_schema.sql'));
    }
    ventas_asegurar_vendedor($conn);
    ventas_asegurar_imeis($conn);

    $motores = ventas_motores($conn);
    if (($motores['equipos'] ?? '') !== 'INNODB' || ($motores['ventas_equipos'] ?? '') !== 'INNODB') {
        respuesta_venta(503, ['success'=>false, 'error'=>'El almacenamiento del inventario necesita mantenimiento. No se ha descontado stock; informa al administrador.']);
    }
    $hash = hash('sha256', json_encode($venta, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    $buscar = $conn->prepare('SELECT id, datos_hash, total_centimos FROM ventas_equipos WHERE solicitud = ?');
    $buscar->execute([$venta['solicitud']]);
    $existente = $buscar->get_result()->fetch_assoc();
    if ($existente) {
        if (!hash_equals($existente['datos_hash'], $hash)) {
            respuesta_venta(409, ['success' => false, 'error' => 'Esta solicitud ya fue registrada con otros datos. Usa Registrar otra venta o vuelve a abrir el formulario.']);
        }
        respuesta_venta(200, ['success' => true, 'id' => $existente['id'], 'total_centimos' => (int)$existente['total_centimos']]);
    }

    $conn->begin_transaction();
    $en_transaccion = true;
    // La columna procede exclusivamente de la lista permitida de validar_venta.
    $columna = $venta['columna'];

    // Bloquear y verificar el IMEI exacto seleccionado (nunca editable desde el cliente).
    $consultaUnidad = $conn->prepare("SELECT id, imei FROM equipos_imeis WHERE id = ? AND equipo_id = ? AND tienda = ? AND estado = 'disponible' FOR UPDATE");
    $consultaUnidad->execute([$venta['imei_id'], $venta['id'], $columna]);
    $unidad = $consultaUnidad->get_result()->fetch_assoc();
    if (!$unidad || $unidad['imei'] !== $venta['imei']) {
        $conn->rollback();
        $en_transaccion = false;
        $buscar->execute([$venta['solicitud']]);
        $existente = $buscar->get_result()->fetch_assoc();
        if ($existente && hash_equals($existente['datos_hash'], $hash)) {
            respuesta_venta(200, ['success' => true, 'id' => $existente['id'], 'total_centimos' => (int)$existente['total_centimos']]);
        }
        respuesta_venta(409, ['success' => false, 'error' => 'Ese IMEI ya fue vendido o no está disponible en esa tienda. Recarga el formulario y selecciona otro.']);
    }

    $consulta = $conn->prepare("SELECT marca, nombre, imei, rom, ram, $columna AS disponible FROM equipos WHERE id = ? FOR UPDATE");
    $consulta->execute([$venta['id']]);
    $equipo = $consulta->get_result()->fetch_assoc();
    if (!$equipo || (int)$equipo['disponible'] <= 0) {
        $conn->rollback();
        $en_transaccion = false;
        $buscar->execute([$venta['solicitud']]);
        $existente = $buscar->get_result()->fetch_assoc();
        if ($existente && hash_equals($existente['datos_hash'], $hash)) {
            respuesta_venta(200, ['success' => true, 'id' => $existente['id'], 'total_centimos' => (int)$existente['total_centimos']]);
        }
        respuesta_venta(409, ['success' => false, 'error' => 'El equipo ya no tiene stock en esa tienda. Selecciona otra tienda o equipo.']);
    }

    $imeiReal = (string)$unidad['imei'];
    $insertar = $conn->prepare('INSERT INTO ventas_equipos
        (solicitud, datos_hash, equipo_id, marca, modelo, imei, rom, ram, tienda, dni, telefono,
         tipo, financiera, precio_centimos, inicial_centimos, descuento_centimos, total_centimos, vendedor)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $insertar->execute([
        $venta['solicitud'], $hash, $venta['id'], $equipo['marca'] ?? '', $equipo['nombre'] ?? '',
        $imeiReal, $equipo['rom'] ?? '', $equipo['ram'] ?? '', $columna,
        $venta['dni'], $venta['telefono'], $venta['tipo'], $venta['financiera'],
        $venta['precio'], $venta['inicial'], $venta['descuento'], $venta['total'], $venta['vendedor']
    ]);
    $id_venta = $conn->insert_id;

    $marcarVendido = $conn->prepare("UPDATE equipos_imeis SET estado = 'vendido', venta_id = ? WHERE id = ? AND estado = 'disponible'");
    $marcarVendido->execute([$id_venta, $venta['imei_id']]);
    if ($marcarVendido->affected_rows !== 1) throw new RuntimeException('No se pudo marcar el IMEI como vendido.');

    $descontar = $conn->prepare("UPDATE equipos SET $columna = $columna - 1 WHERE id = ? AND $columna > 0");
    $descontar->execute([$venta['id']]);
    if ($descontar->affected_rows !== 1) throw new RuntimeException('No se pudo descontar el stock.');

    $conn->commit();
    $en_transaccion = false;
    respuesta_venta(201, ['success' => true, 'id' => $id_venta, 'total_centimos' => $venta['total']]);
} catch (Throwable $error) {
    if ($en_transaccion && $conn) $conn->rollback();
    // La restricción UNIQUE hace idempotentes los envíos simultáneos.
    if ($error instanceof mysqli_sql_exception && $error->getCode() === 1062 && isset($buscar, $hash)) {
        $buscar->execute([$venta['solicitud']]);
        $existente = $buscar->get_result()->fetch_assoc();
        if ($existente && hash_equals($existente['datos_hash'], $hash)) {
            respuesta_venta(200, ['success' => true, 'id' => $existente['id'], 'total_centimos' => (int)$existente['total_centimos']]);
        }
        respuesta_venta(409, ['success' => false, 'error' => 'Esta solicitud ya se registró. Abre un nuevo formulario para otra venta.']);
    }
    error_log('Error al registrar venta: ' . $error->getMessage());
    respuesta_venta(500, ['success' => false, 'error' => 'No se pudo confirmar la venta. Reintenta con los mismos datos; si persiste, revisa la conexión y la configuración de ventas_equipos.']);
}
