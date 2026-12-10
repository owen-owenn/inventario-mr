<?php
session_start();
if (empty($_SESSION['acceso_concedido'])) {
    die('⛔ Primero inicia sesión en index.php y luego vuelve a abrir este enlace.');
}

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/ventas_almacenamiento.php';

$conn->set_charset('utf8mb4');
ventas_asegurar_imeis($conn);

$tiendas = [
    'stock_cab1' => 'QHATU',
    'stock_cab2' => 'CAB',
    'stock_modelo' => 'MODELO',
];

$sqlBuscar = "SELECT ei.id, ei.marca, ei.modelo, ei.rom, ei.tienda, ei.imei
              FROM equipos_imeis ei
              LEFT JOIN equipos e ON e.id = ei.equipo_id
              WHERE e.id IS NULL AND ei.estado = 'disponible'
              ORDER BY ei.id ASC";

$res = $conn->query($sqlBuscar);
$huerfanos = [];
if ($res) {
    while ($fila = $res->fetch_assoc()) {
        $huerfanos[] = $fila;
    }
}

if (count($huerfanos) === 0) {
    echo '✅ No hay IMEIs huérfanos pendientes por liberar.<br>';
    echo 'Ya puedes borrar este archivo (<strong>liberar_imeis.php</strong>) de tu GitHub.';
    $conn->close();
    exit;
}

$conn->begin_transaction();
try {
    $ok = $conn->query("UPDATE equipos_imeis ei
                        LEFT JOIN equipos e ON e.id = ei.equipo_id
                        SET ei.estado = 'baja'
                        WHERE e.id IS NULL AND ei.estado = 'disponible' AND ei.id > 0");
    if (!$ok) {
        throw new RuntimeException($conn->error);
    }
    $liberados = $conn->affected_rows;
    $conn->commit();

    echo "<h2>✅ Se liberaron {$liberados} IMEIs huérfanos</h2>";
    echo '<p>Ya puedes volver a agregarlos en el modelo correcto (128 GB). Las ventas registradas no se tocaron.</p>';
    echo '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-family:Arial,sans-serif;">';
    echo '<tr><th>Marca</th><th>Modelo</th><th>ROM</th><th>Tienda</th><th>IMEI</th></tr>';
    foreach ($huerfanos as $h) {
        $tienda = $tiendas[$h['tienda']] ?? $h['tienda'];
        echo '<tr>'
            . '<td>' . htmlspecialchars($h['marca'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars($h['modelo'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars($h['rom'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars($tienda, ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td style="font-family:monospace;">' . htmlspecialchars($h['imei'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '</tr>';
    }
    echo '</table>';
    echo '<p><strong>Importante:</strong> guarda o copia estos IMEIs y luego borra <code>liberar_imeis.php</code> de tu GitHub.</p>';
} catch (Throwable $e) {
    $conn->rollback();
    echo '❌ Error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
}

$conn->close();
