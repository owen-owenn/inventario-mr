<?php
header('Content-Type: application/json; charset=utf-8');
include 'conexion.php';
require_once __DIR__ . '/ventas_almacenamiento.php';

$conn->set_charset('utf8mb4');
ventas_asegurar_imeis($conn);

$data = json_decode(file_get_contents('php://input'), true);
$columnas_permitidas = ['stock_cab1', 'stock_cab2', 'stock_modelo'];

if (!$data || !isset($data['id'], $data['columna'], $data['accion'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Faltan datos para actualizar el stock.'], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
}

$id = (int)$data['id'];
$columna = (string)$data['columna'];
$accion = (string)$data['accion'];

if ($id <= 0 || !in_array($columna, $columnas_permitidas, true)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Equipo o tienda no permitidos.'], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
}

try {
    $conn->begin_transaction();

    $stmtEq = $conn->prepare('SELECT marca, nombre, rom, ram FROM equipos WHERE id = ? FOR UPDATE');
    $stmtEq->bind_param('i', $id);
    $stmtEq->execute();
    $equipo = $stmtEq->get_result()->fetch_assoc();
    $stmtEq->close();

    if (!$equipo) {
        $conn->rollback();
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'El equipo no existe.'], JSON_UNESCAPED_UNICODE);
        $conn->close();
        exit;
    }

    if ($accion === 'agregar') {
        $imei = trim((string)($data['imei'] ?? ''));
        if (!preg_match('/^[0-9]{15}$/', $imei) || $imei === '000000000000000') {
            $conn->rollback();
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Ingresa un IMEI válido de 15 dígitos (no puede ser 000000000000000).'], JSON_UNESCAPED_UNICODE);
            $conn->close();
            exit;
        }

        $dup = $conn->prepare("SELECT id FROM equipos_imeis WHERE imei = ? AND estado IN ('disponible', 'vendido') LIMIT 1");
        $dup->bind_param('s', $imei);
        $dup->execute();
        if ($dup->get_result()->num_rows > 0) {
            $dup->close();
            $conn->rollback();
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'Ese IMEI ya fue registrado anteriormente.'], JSON_UNESCAPED_UNICODE);
            $conn->close();
            exit;
        }
        $dup->close();

        $marca = (string)($equipo['marca'] ?? '');
        $modelo = (string)($equipo['nombre'] ?? '');
        $rom = (string)($equipo['rom'] ?? '');
        $ram = (string)($equipo['ram'] ?? '');

        $ins = $conn->prepare("INSERT INTO equipos_imeis (equipo_id, marca, modelo, rom, ram, tienda, imei, estado) VALUES (?, ?, ?, ?, ?, ?, ?, 'disponible')");
        $ins->bind_param('issssss', $id, $marca, $modelo, $rom, $ram, $columna, $imei);
        if (!$ins->execute()) {
            throw new RuntimeException($ins->error);
        }
        $ins->close();

        $nuevoStock = ventas_sincronizar_stock($conn, $id, $columna);
        $conn->commit();
        echo json_encode(['success' => true, 'stock' => $nuevoStock], JSON_UNESCAPED_UNICODE);
    } elseif ($accion === 'quitar') {
        $imeiId = (int)($data['imei_id'] ?? 0);
        if ($imeiId <= 0) {
            $conn->rollback();
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Selecciona el IMEI que deseas retirar del stock.'], JSON_UNESCAPED_UNICODE);
            $conn->close();
            exit;
        }

        $baja = $conn->prepare("UPDATE equipos_imeis SET estado = 'baja' WHERE id = ? AND equipo_id = ? AND tienda = ? AND estado = 'disponible'");
        $baja->bind_param('iis', $imeiId, $id, $columna);
        $baja->execute();
        $afectadas = $baja->affected_rows;
        $baja->close();

        if ($afectadas !== 1) {
            $conn->rollback();
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'Ese IMEI ya no está disponible en esa tienda.'], JSON_UNESCAPED_UNICODE);
            $conn->close();
            exit;
        }

        $nuevoStock = ventas_sincronizar_stock($conn, $id, $columna);
        $conn->commit();
        echo json_encode(['success' => true, 'stock' => $nuevoStock], JSON_UNESCAPED_UNICODE);
    } else {
        $conn->rollback();
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Acción no válida.'], JSON_UNESCAPED_UNICODE);
    }
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error al actualizar stock: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

$conn->close();
