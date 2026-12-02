<?php

require_once __DIR__ . '/../../config/conexion.php';
require_once __DIR__ . '/../../includes/funciones.php';
require_once __DIR__ . '/../../includes/verificar_rol.php';

exigir_rol(['ADMINISTRADOR']);

$idPedidoPre = (int) ($_GET['id_pedido'] ?? 0);
$idLibroPre  = (int) ($_GET['id_libro'] ?? 0);

// Ejemplares disponibles
$sqlEjemplares = "
    SELECT ej.id_ejemplar, ej.codigo_ejemplar, ej.ubicacion, l.id_libro, l.titulo
    FROM ejemplar ej
    INNER JOIN libro l ON ej.id_libro = l.id_libro
    WHERE ej.estado = 'DISPONIBLE'
";
$paramsEj = [];
if ($idLibroPre > 0) {
    $sqlEjemplares .= " AND l.id_libro = ?";
    $paramsEj[] = $idLibroPre;
}
$sqlEjemplares .= " ORDER BY l.titulo ASC, ej.codigo_ejemplar ASC";

$stmtEj = $conexion->prepare($sqlEjemplares);
$stmtEj->execute($paramsEj);
$ejemplares = $stmtEj->fetchAll();

// Estudiantes activos
$estudiantes = $conexion->query("
    SELECT id_estudiante, codigo_estudiante, apellidos, nombres
    FROM estudiante
    WHERE activo = 1
    ORDER BY apellidos ASC, nombres ASC
")->fetchAll();

$errores = [];
$idEjemplarSel    = 0;
$idEstudianteSel  = 0;
$fechaPrestamo    = date('Y-m-d');
$fechaVencimiento = date('Y-m-d', strtotime('+7 days'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();

    $idEjemplarSel    = (int) ($_POST['id_ejemplar'] ?? 0);
    $idEstudianteSel  = (int) ($_POST['id_estudiante'] ?? 0);
    $idPedidoPost     = (int) ($_POST['id_pedido'] ?? 0);
    $fechaPrestamo    = trim($_POST['fecha_prestamo'] ?? date('Y-m-d'));
    $fechaVencimiento = trim($_POST['fecha_vencimiento'] ?? date('Y-m-d', strtotime('+7 days')));

    if ($idEjemplarSel <= 0) {
        $errores[] = 'Debes seleccionar un ejemplar disponible.';
    }

    if ($idPedidoPost <= 0 && $idEstudianteSel <= 0) {
        $errores[] = 'Debes seleccionar un estudiante.';
    }

    if ($fechaPrestamo === '' || $fechaVencimiento === '') {
        $errores[] = 'Indica la fecha de préstamo y la fecha de vencimiento.';
    } elseif ($fechaVencimiento < $fechaPrestamo) {
        $errores[] = 'La fecha de vencimiento no puede ser anterior a la fecha de préstamo.';
    }

    if (!$errores) {
        try {
            $conexion->beginTransaction();

            // Verificar y bloquear el ejemplar disponible
            $stmtCheck = $conexion->prepare(
                "SELECT id_ejemplar, id_libro
                 FROM ejemplar
                 WHERE id_ejemplar = ? AND estado = 'DISPONIBLE'
                 FOR UPDATE"
            );
            $stmtCheck->execute([$idEjemplarSel]);
            $ejemplarActual = $stmtCheck->fetch();

            if (!$ejemplarActual) {
                throw new RuntimeException('El ejemplar seleccionado ya no está disponible.');
            }

            // Obtener o generar un id_pedido válido
            if ($idPedidoPost > 0) {
                $idPedidoFinal = $idPedidoPost;
                $updPed = $conexion->prepare("UPDATE pedido SET estado = 'APROBADA' WHERE id_pedido = ?");
                $updPed->execute([$idPedidoFinal]);
            } else {
                $insPedido = $conexion->prepare(
                    "INSERT INTO pedido (id_estudiante, id_libro, fecha_solicitud, estado, observacion)
                     VALUES (?, ?, NOW(), 'APROBADA', 'Registro de préstamo')"
                );
                $insPedido->execute([$idEstudianteSel, (int) $ejemplarActual['id_libro']]);
                $idPedidoFinal = (int) $conexion->lastInsertId();
            }

            // Registrar préstamo
            $ins = $conexion->prepare(
                "INSERT INTO prestamo
                    (id_pedido, id_ejemplar, fecha_prestamo, fecha_vencimiento, fecha_devolucion, estado)
                 VALUES (?, ?, ?, ?, NULL, 'ACTIVO')"
            );
            $ins->execute([$idPedidoFinal, $idEjemplarSel, $fechaPrestamo, $fechaVencimiento]);

            // Actualizar estado del ejemplar
            $updEj = $conexion->prepare("UPDATE ejemplar SET estado = 'PRESTADO' WHERE id_ejemplar = ?");
            $updEj->execute([$idEjemplarSel]);

            $conexion->commit();
            flash('success', 'Préstamo registrado correctamente.');
            redireccionar('index.php');
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            error_log('Error al registrar préstamo: ' . $e->getMessage());
            $errores[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'No se pudo registrar el préstamo.';
        }
    }
}

$tituloPagina = 'Registrar préstamo';

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<main class="main-content">
    <div class="container-fluid py-4">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <div>
                <h2 class="fw-bold mb-1"><i class="bi bi-plus-circle me-2"></i>Registrar préstamo</h2>
                <p class="text-muted mb-0">Asigna un ejemplar físico disponible y define su fecha de entrega.</p>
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
                <form method="POST" action="" data-evitar-doble-envio>
                    <?= csrf_campo() ?>

                    <?php if ($idPedidoPre > 0): ?>
                        <input type="hidden" name="id_pedido" value="<?= $idPedidoPre ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="id_ejemplar" class="form-label">Ejemplar disponible <span class="text-danger">*</span></label>
                        <select name="id_ejemplar" id="id_ejemplar" class="form-select" required>
                            <option value="">Selecciona un ejemplar...</option>
                            <?php foreach ($ejemplares as $ej): ?>
                                <option value="<?= (int) $ej['id_ejemplar'] ?>"
                                    <?= $idEjemplarSel === (int) $ej['id_ejemplar'] ? 'selected' : '' ?>>
                                    <?= limpiar($ej['titulo'] . ' | Cód: ' . $ej['codigo_ejemplar'] . (!empty($ej['ubicacion']) ? ' (' . $ej['ubicacion'] . ')' : '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="id_estudiante" class="form-label">Estudiante <span class="text-danger">*</span></label>
                        <select name="id_estudiante" id="id_estudiante" class="form-select" <?= $idPedidoPre > 0 ? '' : 'required' ?>>
                            <option value="">-- Seleccione un estudiante --</option>
                            <?php foreach ($estudiantes as $est): ?>
                                <option value="<?= (int) $est['id_estudiante'] ?>"
                                    <?= $idEstudianteSel === (int) $est['id_estudiante'] ? 'selected' : '' ?>>
                                    <?= limpiar($est['codigo_estudiante'] . ' - ' . $est['apellidos'] . ', ' . $est['nombres']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="fecha_prestamo" class="form-label">Fecha de préstamo <span class="text-danger">*</span></label>
                            <input type="date" name="fecha_prestamo" id="fecha_prestamo" class="form-control"
                                value="<?= limpiar($fechaPrestamo) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="fecha_vencimiento" class="form-label">Fecha de vencimiento <span class="text-danger">*</span></label>
                            <input type="date" name="fecha_vencimiento" id="fecha_vencimiento" class="form-control"
                                value="<?= limpiar($fechaVencimiento) ?>" required>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-circle me-2"></i>Registrar préstamo
                        </button>
                        <a href="index.php" class="btn btn-light border">Cancelar</a>
                    </div>
                </form>
            </div>
        </div>

    </div>
</main>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
