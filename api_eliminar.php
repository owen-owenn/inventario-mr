<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/ventas_almacenamiento.php';

$conn->set_charset('utf8mb4');
ventas_asegurar_imeis($conn);

$data = json_decode(file_get_contents('php://input'), true);
$id = isset($data['id']) ? (int)$data['id'] : 0;

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ID inválido.'], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
}

$conn->begin_transaction();
try {
    // Libera solo los IMEIs disponibles; los vendidos se conservan para el historial.
    $stmtImeis = $conn->prepare("UPDATE equipos_imeis SET estado = 'baja' WHERE equipo_id = ? AND estado = 'disponible'");
    $stmtImeis->bind_param('i', $id);
    if (!$stmtImeis->execute()) {
        throw new RuntimeException($stmtImeis->error);
    }
    $stmtImeis->close();

    $stmtEq = $conn->prepare('DELETE FROM equipos WHERE id = ?');
    $stmtEq->bind_param('i', $id);
    if (!$stmtEq->execute()) {
        throw new RuntimeException($stmtEq->error);
    }
    $stmtEq->close();

    $conn->commit();
    echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error al eliminar el equipo.'], JSON_UNESCAPED_UNICODE);
}

$conn->close();
