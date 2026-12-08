<?php
function ventas_motores(mysqli $conn): array {
    $filas = $conn->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('equipos', 'ventas_equipos')")->fetch_all(MYSQLI_NUM);
    $motores = [];
    foreach ($filas as [$tabla, $motor]) $motores[$tabla] = strtoupper($motor ?? '');
    return $motores;
}

// Solo la utilidad de mantenimiento autenticada llama a esta función.
// El formulario de venta nunca cambia motores ni crea respaldos.
function ventas_reparar_almacenamiento(mysqli $conn): array {
    $resultado = [];
    foreach (ventas_motores($conn) as $tabla => $motor) {
        if ($motor === 'INNODB') continue;
        if ($motor !== 'MYISAM') throw new RuntimeException('Motor no compatible con la reparación automática.');
        $respaldo = $tabla . '_respaldo_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
        $conn->query("CREATE TABLE $respaldo LIKE $tabla");
        $conn->query("LOCK TABLES $tabla WRITE, $respaldo WRITE");
        try {
            $conn->query("INSERT INTO $respaldo SELECT * FROM $tabla");
            $antes = (int)$conn->query("SELECT COUNT(*) FROM $tabla")->fetch_row()[0];
            $copiados = (int)$conn->query("SELECT COUNT(*) FROM $respaldo")->fetch_row()[0];
            if ($antes !== $copiados) throw new RuntimeException('El respaldo no coincide. Conversión cancelada.');
            $conn->query("ALTER TABLE $tabla ENGINE=InnoDB");
            $despues = (int)$conn->query("SELECT COUNT(*) FROM $tabla")->fetch_row()[0];
            if ($antes !== $despues) throw new RuntimeException('Revisar filas después de la conversión; el respaldo está conservado.');
            $resultado[] = ['tabla'=>$tabla, 'respaldo'=>$respaldo, 'filas'=>$despues];
        } finally {
            $conn->query('UNLOCK TABLES');
        }
    }
    return $resultado;
}

// Migración aditiva para instalaciones con ventas anteriores, sin asignarles un vendedor inventado.
// Ejecutar antes de empezar cualquier transacción de venta (ALTER TABLE confirma implícitamente).
function ventas_asegurar_vendedor(mysqli $conn): void {
    $columna = $conn->query("SHOW COLUMNS FROM ventas_equipos LIKE 'vendedor'");
    if ($columna->num_rows > 0) return;
    try {
        $conn->query("ALTER TABLE ventas_equipos ADD COLUMN vendedor VARCHAR(20) NULL DEFAULT NULL");
    } catch (mysqli_sql_exception $error) {
        // Otra petición pudo completar la misma migración entre la consulta y el ALTER.
        if ($error->getCode() !== 1060) throw $error;
    }
}

// Crea la tabla de IMEIs por unidad y migra una sola vez el stock antiguo a IMEI 000000000000000.
// Ejecutar siempre antes de abrir una transacción.
function ventas_asegurar_imeis(mysqli $conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS equipos_imeis (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        equipo_id BIGINT UNSIGNED NOT NULL,
        marca VARCHAR(100) NOT NULL DEFAULT '',
        modelo VARCHAR(150) NOT NULL DEFAULT '',
        rom VARCHAR(50) NOT NULL DEFAULT '',
        ram VARCHAR(50) NOT NULL DEFAULT '',
        tienda ENUM('stock_cab1', 'stock_cab2', 'stock_modelo') NOT NULL,
        imei CHAR(15) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        estado ENUM('disponible', 'vendido', 'baja') NOT NULL DEFAULT 'disponible',
        venta_id BIGINT UNSIGNED NULL DEFAULT NULL,
        creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_equipo_tienda_estado (equipo_id, tienda, estado),
        INDEX idx_imei_estado (imei, estado),
        INDEX idx_creado_en (creado_en)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS inventario_migraciones (
        clave VARCHAR(64) NOT NULL PRIMARY KEY,
        ejecutado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("INSERT IGNORE INTO inventario_migraciones (clave) VALUES ('stock_inicial_imeis_cero')");
    if ($conn->affected_rows === 1) {
        $conn->query("UPDATE equipos SET imei = '000000000000000'");
        $res = $conn->query("SELECT id, marca, nombre, rom, ram, stock_cab1, stock_cab2, stock_modelo FROM equipos");
        if ($res) {
            $stmt = $conn->prepare("INSERT INTO equipos_imeis (equipo_id, marca, modelo, rom, ram, tienda, imei, estado) VALUES (?, ?, ?, ?, ?, ?, '000000000000000', 'disponible')");
            while ($fila = $res->fetch_assoc()) {
                $eqId = (int)$fila['id'];
                $marca = (string)($fila['marca'] ?? '');
                $modelo = (string)($fila['nombre'] ?? '');
                $rom = (string)($fila['rom'] ?? '');
                $ram = (string)($fila['ram'] ?? '');
                foreach (['stock_cab1', 'stock_cab2', 'stock_modelo'] as $col) {
                    $cant = max(0, (int)($fila[$col] ?? 0));
                    for ($i = 0; $i < $cant; $i++) {
                        $stmt->bind_param('isssss', $eqId, $marca, $modelo, $rom, $ram, $col);
                        $stmt->execute();
                    }
                }
            }
            $stmt->close();
        }
    }
}

function ventas_sincronizar_stock(mysqli $conn, int $equipoId, string $columna): int {
    $permitidas = ['stock_cab1', 'stock_cab2', 'stock_modelo'];
    if (!in_array($columna, $permitidas, true)) {
        throw new InvalidArgumentException('Tienda no permitida.');
    }
    $stmtContar = $conn->prepare("SELECT COUNT(*) AS total FROM equipos_imeis WHERE equipo_id = ? AND tienda = ? AND estado = 'disponible'");
    $stmtContar->bind_param('is', $equipoId, $columna);
    $stmtContar->execute();
    $total = (int)($stmtContar->get_result()->fetch_assoc()['total'] ?? 0);
    $stmtContar->close();

    $stmtUpd = $conn->prepare("UPDATE equipos SET $columna = ? WHERE id = ?");
    $stmtUpd->bind_param('ii', $total, $equipoId);
    $stmtUpd->execute();
    $stmtUpd->close();

    return $total;
}
