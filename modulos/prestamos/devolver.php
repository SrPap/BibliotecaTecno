<?php

require_once __DIR__ . '/../../config/conexion.php';
require_once __DIR__ . '/../../includes/funciones.php';
require_once __DIR__ . '/../../includes/verificar_rol.php';

exigir_rol(['ADMINISTRADOR']);

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) {
    redireccionar('index.php');
}

$stmt = $conexion->prepare(
    "SELECT pr.*, ej.codigo_ejemplar, l.titulo
     FROM prestamo pr
     INNER JOIN ejemplar ej ON pr.id_ejemplar = ej.id_ejemplar
     INNER JOIN libro l ON ej.id_libro = l.id_libro
     WHERE pr.id_prestamo = ?"
);
$stmt->execute([$id]);
$prestamo = $stmt->fetch();

if (!$prestamo) {
    flash('danger', 'El préstamo indicado no existe.');
    redireccionar('index.php');
}

$errores = [];
$fechaDevolucion = date('Y-m-d');
$estadoEjemplar = 'DISPONIBLE';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();

    $fechaDevolucion = trim($_POST['fecha_devolucion'] ?? date('Y-m-d'));
    $estadoEjemplar  = ($_POST['estado_ejemplar'] ?? '') === 'DANADO' ? 'DANADO' : 'DISPONIBLE';

    if ($fechaDevolucion === '') {
        $errores[] = 'Indica la fecha de devolución.';
    }

    if (!$errores) {
        try {
            $conexion->beginTransaction();

            $updPr = $conexion->prepare(
                "UPDATE prestamo
                 SET fecha_devolucion = ?, estado = 'DEVUELTO'
                 WHERE id_prestamo = ?"
            );
            $updPr->execute([$fechaDevolucion, $id]);

            $updEj = $conexion->prepare("UPDATE ejemplar SET estado = ? WHERE id_ejemplar = ?");
            $updEj->execute([$estadoEjemplar, (int) $prestamo['id_ejemplar']]);

            $conexion->commit();
            flash('success', 'Devolución registrada correctamente.');
            redireccionar('index.php');
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            error_log('Error al registrar devolución: ' . $e->getMessage());
            $errores[] = 'No se pudo registrar la devolución.';
        }
    }
}

$tituloPagina = 'Devolución de préstamo';

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<main class="main-content">
    <div class="container-fluid py-4">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <div>
                <h2 class="fw-bold mb-1"><i class="bi bi-box-arrow-in-left me-2"></i>Devolución de préstamo #<?= (int) $prestamo['id_prestamo'] ?></h2>
                <p class="text-muted mb-0">Registra el retorno del ejemplar a la biblioteca.</p>
            </div>
            <a href="index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>Volver
            </a>
        </div>

        <?php if ($errores): ?>
            <div class="alert alert-danger">
                <ul class="mb-0">
                    <?php foreach ($errores as $error): ?>
                        <li><?= limpiar($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="card border-0 shadow-sm" style="max-width: 760px;">
            <div class="card-body">

                <div class="row g-3 mb-4 p-3 rounded bg-light border">
                    <div class="col-md-6">
                        <small class="text-muted d-block">Libro</small>
                        <strong><?= limpiar($prestamo['titulo']) ?></strong>
                    </div>
                    <div class="col-md-3">
                        <small class="text-muted d-block">Ejemplar</small>
                        <strong><?= limpiar($prestamo['codigo_ejemplar']) ?></strong>
                    </div>
                    <div class="col-md-3">
                        <small class="text-muted d-block">Vencimiento</small>
                        <strong><?= limpiar($prestamo['fecha_vencimiento']) ?></strong>
                    </div>
                </div>

                <form method="POST" action="" data-evitar-doble-envio>
                    <?= csrf_campo() ?>

                    <div class="mb-3">
                        <label for="fecha_devolucion" class="form-label">Fecha de devolución <span class="text-danger">*</span></label>
                        <input type="date" name="fecha_devolucion" id="fecha_devolucion" class="form-control"
                            value="<?= limpiar($fechaDevolucion) ?>" required>
                    </div>

                    <div class="mb-4">
                        <label for="estado_ejemplar" class="form-label">Estado físico del ejemplar</label>
                        <select name="estado_ejemplar" id="estado_ejemplar" class="form-select">
                            <option value="DISPONIBLE" <?= $estadoEjemplar === 'DISPONIBLE' ? 'selected' : '' ?>>
                                DISPONIBLE (en buen estado)
                            </option>
                            <option value="DANADO" <?= $estadoEjemplar === 'DANADO' ? 'selected' : '' ?>>
                                DAÑADO (requiere revisión)
                            </option>
                        </select>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-check2-circle me-2"></i>Confirmar devolución
                        </button>
                        <a href="index.php" class="btn btn-light">Cancelar</a>
                    </div>
                </form>

            </div>
        </div>

    </div>
</main>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
