<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
include 'conexion.php';
require_once __DIR__ . '/ventas_almacenamiento.php';

$conn->set_charset('utf8mb4');
ventas_asegurar_imeis($conn);

$tienda = isset($_GET['tienda']) ? $conn->real_escape_string($_GET['tienda']) : '';

if ($tienda !== '') {
    $sql = "SELECT * FROM equipos WHERE tienda = '$tienda' ORDER BY marca ASC, nombre ASC";
} else {
    $sql = "SELECT * FROM equipos ORDER BY marca ASC, nombre ASC";
}

$imeisPorEquipo = [];
$resImeis = $conn->query("SELECT id, equipo_id, tienda, imei FROM equipos_imeis WHERE estado = 'disponible' ORDER BY id ASC");
if ($resImeis) {
    while ($fila = $resImeis->fetch_assoc()) {
        $eqId = (string)$fila['equipo_id'];
        $imeisPorEquipo[$eqId][] = [
            'id' => (int)$fila['id'],
            'tienda' => $fila['tienda'],
            'imei' => (string)$fila['imei']
        ];
    }
}

$result = $conn->query($sql);
$equipos = [];

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $eqId = (string)$row['id'];
        $equipos[] = [
            'id' => $row['id'],
            'tienda' => $row['tienda'],
            'marca' => $row['marca'],
            'nombre' => $row['nombre'],
            'imei' => $row['imei'],
            'rom' => $row['rom'],
            'ram' => $row['ram'],
            'precioCompra' => (float)$row['precio_compra'],
            'precio' => (float)$row['precio_venta'],
            'precioCredito' => (float)$row['precio_credito'],
            'stock_cab1' => (int)$row['stock_cab1'],
            'stock_cab2' => (int)$row['stock_cab2'],
            'stock_modelo' => (int)$row['stock_modelo'],
            'img' => $row['img'],
            'imeis_disponibles' => $imeisPorEquipo[$eqId] ?? []
        ];
    }
}
echo json_encode($equipos, JSON_UNESCAPED_UNICODE);
$conn->close();
