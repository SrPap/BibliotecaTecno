<?php
session_start();
require_once '../../config/conexion.php';
require_once '../../includes/layout_modulos.php';

$db = $conexion ?? ($pdo ?? ($conn ?? null));
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: index.php');
    exit;
}

$stmt = $db->prepare("SELECT p.*, e.nombres, e.apellidos, e.codigo_estudiante, l.titulo, l.codigo_libro
                      FROM pedido p
                      INNER JOIN estudiante e ON p.id_estudiante = e.id_estudiante
                      INNER JOIN libro l ON p.id_libro = l.id_libro
                      WHERE p.id_pedido = :id");
$stmt->execute([':id' => $id]);
$solicitud = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$solicitud) {
    header('Location: index.php');
    exit;
}

// Verificar si ya existe un préstamo asociado a esta solicitud
$stmtPrest = $db->prepare("SELECT id_prestamo, estado FROM prestamo WHERE id_pedido = :id ORDER BY id_prestamo DESC LIMIT 1");
$stmtPrest->execute([':id' => $id]);
$prestamoExistente = $stmtPrest->fetch(PDO::FETCH_ASSOC);
$yaTienePrestamo = (bool) $prestamoExistente;

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nuevoEstado = in_array($_POST['estado'] ?? '', ['APROBADA', 'RECHAZADA', 'PENDIENTE'], true) ? $_POST['estado'] : 'PENDIENTE';
    $observacion = trim($_POST['observacion'] ?? '');
    $quiereIrPrestamo = isset($_POST['ir_prestamo']);

    if ($quiereIrPrestamo && $yaTienePrestamo) {
        $error = 'Esta solicitud ya tiene un préstamo registrado (#' . (int)$prestamoExistente['id_prestamo'] . '). No se puede registrar otro préstamo duplicado.';
    } else {
        $estadoFinal = $quiereIrPrestamo ? 'APROBADA' : $nuevoEstado;

        $upd = $db->prepare("UPDATE pedido SET estado = :estado, observacion = :obs WHERE id_pedido = :id");
        $upd->execute([
            ':estado' => $estadoFinal,
            ':obs'    => $observacion !== '' ? $observacion : null,
            ':id'     => $id
        ]);

        if ($quiereIrPrestamo) {
            header("Location: ../prestamos/registrar.php?id_pedido={$id}&id_libro={$solicitud['id_libro']}");
            exit;
        }

        header('Location: index.php?msg=gestionada');
        exit;
    }
}

iniciarLayoutModulo('Gestionar Solicitud', 'solicitudes');
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="bt-page-title">Gestionar Solicitud #<?= (int)$solicitud['id_pedido'] ?></h1>
        <p class="bt-page-subtitle mb-0">Evalúa el pedido y autoriza el préstamo del ejemplar.</p>
    </div>
    <a href="index.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left"></i> Volver
    </a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-warning border-0 shadow-sm" style="max-width: 720px;">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>
        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<?php if ($yaTienePrestamo): ?>
    <div class="alert alert-info border-0 shadow-sm" style="max-width: 720px;">
        <i class="bi bi-info-circle-fill me-1"></i>
        Esta solicitud ya cuenta con el préstamo <strong>#<?= (int)$prestamoExistente['id_prestamo'] ?></strong>
        (Estado: <strong><?= htmlspecialchars($prestamoExistente['estado'], ENT_QUOTES, 'UTF-8') ?></strong>).
    </div>
<?php endif; ?>

<div class="bt-card" style="max-width: 720px;">
    <div class="row g-3 mb-4 p-3 rounded-3" style="background:#f8fafc;border:1px solid #e6edf5;">
        <div class="col-md-6">
            <small class="text-muted d-block">Estudiante</small>
            <strong><?= htmlspecialchars($solicitud['apellidos'] . ', ' . $solicitud['nombres'], ENT_QUOTES, 'UTF-8') ?></strong>
            <span class="text-muted small">(<?= htmlspecialchars($solicitud['codigo_estudiante'], ENT_QUOTES, 'UTF-8') ?>)</span>
        </div>
        <div class="col-md-6">
            <small class="text-muted d-block">Libro solicitado</small>
            <strong><?= htmlspecialchars($solicitud['titulo'], ENT_QUOTES, 'UTF-8') ?></strong>
            <span class="text-muted small">(<?= htmlspecialchars($solicitud['codigo_libro'], ENT_QUOTES, 'UTF-8') ?>)</span>
        </div>
        <div class="col-12">
            <small class="text-muted d-block">Fecha de solicitud</small>
            <span><?= htmlspecialchars($solicitud['fecha_solicitud'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    </div>

    <form method="POST">
        <div class="mb-3">
            <label class="form-label fw-semibold">Estado de la solicitud</label>
            <select name="estado" class="form-select">
                <option value="PENDIENTE" <?= $solicitud['estado'] === 'PENDIENTE' ? 'selected' : '' ?>>PENDIENTE</option>
                <option value="APROBADA" <?= $solicitud['estado'] === 'APROBADA' ? 'selected' : '' ?>>APROBADA</option>
                <option value="RECHAZADA" <?= $solicitud['estado'] === 'RECHAZADA' ? 'selected' : '' ?>>RECHAZADA</option>
            </select>
        </div>

        <div class="mb-4">
            <label class="form-label fw-semibold">Observación</label>
            <textarea name="observacion" class="form-control" rows="2"><?= htmlspecialchars($solicitud['observacion'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check2"></i> Guardar estado
            </button>
            <?php if (!$yaTienePrestamo): ?>
                <button type="submit" name="ir_prestamo" value="1" class="btn btn-success">
                    <i class="bi bi-arrow-left-right"></i> Aprobar y registrar préstamo
                </button>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php cerrarLayoutModulo(); ?>
