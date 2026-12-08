<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (empty($_SESSION['acceso_concedido'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Acceso denegado. Inicia sesión nuevamente.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/ventas_almacenamiento.php';

try {
    $conn->set_charset('utf8mb4');
    ventas_asegurar_imeis($conn);

    $tablaVentas =$conn->query("SHOW TABLES LIKE 'ventas_equipos'");
    $tieneVentas = $tablaVentas &&$tablaVentas->num_rows > 0;
    if ($tieneVentas) {
        ventas_asegurar_vendedor($conn);
    }

    if ($tieneVentas) {$sql = "SELECT
                    ei.id,
                    ei.creado_en AS fecha_subida,
                    COALESCE(NULLIF(ei.marca, ''), e.marca, '---') AS marca,
                    COALESCE(NULLIF(ei.modelo, ''), e.nombre, '---') AS modelo,
                    COALESCE(NULLIF(ei.rom, ''), e.rom, '') AS rom,
                    COALESCE(NULLIF(ei.ram, ''), e.ram, '') AS ram,
                    ei.imei,
                    ei.tienda,
                    ei.estado,
                    ei.venta_id,
                    COALESCE(v.vendedor, '') AS vendedor,
                    v.creado_en AS fecha_venta,
                    ei.actualizado_en
                FROM equipos_imeis ei
                LEFT JOIN equipos e ON e.id = ei.equipo_id
                LEFT JOIN ventas_equipos v ON v.id = ei.venta_id
                ORDER BY ei.creado_en DESC, ei.id DESC";
    } else {
        $sql = "SELECT
                    ei.id,
                    ei.creado_en AS fecha_subida,
                    COALESCE(NULLIF(ei.marca, ''), e.marca, '---') AS marca,
                    COALESCE(NULLIF(ei.modelo, ''), e.nombre, '---') AS modelo,
                    COALESCE(NULLIF(ei.rom, ''), e.rom, '') AS rom,
                    COALESCE(NULLIF(ei.ram, ''), e.ram, '') AS ram,
                    ei.imei,
                    ei.tienda,
                    ei.estado,
                    ei.venta_id,
                    '' AS vendedor,
                    NULL AS fecha_venta,
                    ei.actualizado_en
                FROM equipos_imeis ei
                LEFT JOIN equipos e ON e.id = ei.equipo_id
                ORDER BY ei.creado_en DESC, ei.id DESC";
    }

    $res =$conn->query($sql);$historial = [];
    while ($fila = $res->fetch_assoc()) {$historial[] = [
            'id' => (int)$fila['id'],
            'fecha_subida' => $fila['fecha_subida'],
            'marca' => $fila['marca'],
            'modelo' => $fila['modelo'],
            'rom' => $fila['rom'],
            'ram' => $fila['ram'],
            'imei' => (string)$fila['imei'],
            'tienda' => $fila['tienda'],
            'estado' => $fila['estado'],
            'venta_id' => $fila['venta_id'] ? (int)$fila['venta_id'] : null,
            'vendedor' => $fila['vendedor'],
            'fecha_venta' => $fila['fecha_venta'],
            'actualizado_en' => $fila['actualizado_en'],
        ];
    }

    echo json_encode(['success' => true, 'historial' => $historial], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'No se pudo cargar el historial de equipos.'], JSON_UNESCAPED_UNICODE);
} finally {
    if (isset($conn) && $conn instanceof mysqli) {$conn->close();
    }
}
