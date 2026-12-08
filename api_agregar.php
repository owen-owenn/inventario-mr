<?php
header('Content-Type: application/json; charset=utf-8');
include 'conexion.php';
require_once __DIR__ . '/ventas_almacenamiento.php';

$conn->set_charset('utf8mb4');
ventas_asegurar_imeis($conn);

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Datos inválidos.'], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
}

$marca = trim((string)($data['marca'] ?? ''));
$nombre = trim((string)($data['nombre'] ?? ''));
$imei = trim((string)($data['imei'] ?? ''));
$tiendaInicial = trim((string)($data['tienda_inicial'] ?? ''));
$rom = trim((string)($data['rom'] ?? ''));
$ram = trim((string)($data['ram'] ?? ''));
$precio_compra = (float)($data['precioCompra'] ?? 0);
$precio_venta = (float)($data['precio'] ?? 0);
$precio_credito = (float)($data['precioCredito'] ?? 0);
$img = 'img/default.png';

if ($marca === '' || $nombre === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Selecciona la marca e ingresa el nombre del modelo.'], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
}

$tiendasPermitidas = ['stock_cab1', 'stock_cab2', 'stock_modelo'];
$stock_cab1 = 0;
$stock_cab2 = 0;
$stock_modelo = 0;

if ($imei !== '') {
    if (!preg_match('/^[0-9]{15}$/', $imei) || $imei === '000000000000000') {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'El IMEI debe tener 15 dígitos válidos (no puede ser 000000000000000).'], JSON_UNESCAPED_UNICODE);
        $conn->close();
        exit;
    }
    if (!in_array($tiendaInicial, $tiendasPermitidas, true)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Selecciona la tienda inicial donde ingresa ese IMEI.'], JSON_UNESCAPED_UNICODE);
        $conn->close();
        exit;
    }

    $verificar = $conn->prepare("SELECT id FROM equipos_imeis WHERE imei = ? AND estado IN ('disponible', 'vendido') LIMIT 1");
    $verificar->bind_param('s', $imei);
    $verificar->execute();
    if ($verificar->get_result()->num_rows > 0) {
        $verificar->close();
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'Ese IMEI ya se encuentra registrado en el sistema.'], JSON_UNESCAPED_UNICODE);
        $conn->close();
        exit;
    }
    $verificar->close();

    if ($tiendaInicial === 'stock_cab1') $stock_cab1 = 1;
    if ($tiendaInicial === 'stock_cab2') $stock_cab2 = 1;
    if ($tiendaInicial === 'stock_modelo') $stock_modelo = 1;
} else {
    $imei = '---';
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("INSERT INTO equipos (tienda, marca, nombre, imei, rom, ram, precio_compra, precio_venta, precio_credito, stock_cab1, stock_cab2, stock_modelo, img)
                            VALUES ('General', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('sssssdddiiis', $marca, $nombre, $imei, $rom, $ram, $precio_compra, $precio_venta, $precio_credito, $stock_cab1, $stock_cab2, $stock_modelo, $img);
    if (!$stmt->execute()) {
        throw new RuntimeException($stmt->error);
    }
    $nuevoId = (int)$conn->insert_id;
    $stmt->close();

    if ($imei !== '---') {
        $stmtImei = $conn->prepare("INSERT INTO equipos_imeis (equipo_id, marca, modelo, rom, ram, tienda, imei, estado) VALUES (?, ?, ?, ?, ?, ?, ?, 'disponible')");
        $stmtImei->bind_param('issssss', $nuevoId, $marca, $nombre, $rom, $ram, $tiendaInicial, $imei);
        if (!$stmtImei->execute()) {
            throw new RuntimeException($stmtImei->error);
        }
        $stmtImei->close();
    }

    $conn->commit();
    echo json_encode(['success' => true, 'id' => $nuevoId], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'No se pudo guardar el equipo: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

$conn->close();
