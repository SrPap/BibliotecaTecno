<?php

require_once __DIR__ . '/../../config/conexion.php';
require_once __DIR__ . '/../../includes/funciones.php';
require_once __DIR__ . '/../../includes/verificar_sesion.php';

$rol = obtener_rol();
$esAdmin = ($rol === 'ADMINISTRADOR');

$busqueda = trim($_GET['buscar'] ?? '');
$porPagina = 10;
$pagina = pagina_actual();
$termino = '%' . $busqueda . '%';

$where = " WHERE 1=1 ";
$parametros = [];

if ($busqueda !== '') {
    $where .= "
        AND (
            l.titulo LIKE ?
            OR ej.codigo_ejemplar LIKE ?
            OR e.apellidos LIKE ?
            OR e.nombres LIKE ?
            OR e.codigo_estudiante LIKE ?
        )
    ";
    $parametros = array_fill(0, 5, $termino);
}

$from = "
    FROM prestamo pr
    INNER JOIN ejemplar ej ON pr.id_ejemplar = ej.id_ejemplar
    INNER JOIN libro l ON ej.id_libro = l.id_libro
    LEFT JOIN pedido p ON pr.id_pedido = p.id_pedido
    LEFT JOIN estudiante e ON p.id_estudiante = e.id_estudiante
";

$stmt = $conexion->prepare("SELECT COUNT(*) $from $where");
$stmt->execute($parametros);
$totalPrestamos = (int) $stmt->fetchColumn();

$totalPaginas = max(1, (int) ceil($totalPrestamos / $porPagina));
$pagina = min($pagina, $totalPaginas);
$offset = ($pagina - 1) * $porPagina;

$sql = "
    SELECT
        pr.id_prestamo,
        pr.fecha_prestamo,
        pr.fecha_vencimiento,
        pr.fecha_devolucion,
        pr.estado,
        ej.id_ejemplar,
        ej.codigo_ejemplar,
        l.titulo,
        e.nombres,
        e.apellidos,
        e.codigo_estudiante
    $from
    $where
    ORDER BY pr.id_prestamo DESC
    LIMIT $porPagina OFFSET $offset
";

$stmt = $conexion->prepare($sql);
$stmt->execute($parametros);
$prestamos = $stmt->fetchAll();

$tituloPagina = 'Gestión de préstamos';

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>

<main class="main-content">
    <div class="container-fluid py-4">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <div>
                <h2 class="fw-bold mb-1"><i class="bi bi-arrow-left-right me-2"></i>Gestión de préstamos</h2>
                <p class="text-muted mb-0">Controla los ejemplares entregados, fechas de vencimiento y devoluciones.</p>
            </div>

            <?php if ($esAdmin): ?>
                <a href="registrar.php" class="btn btn-primary">
                    <i class="bi bi-plus-circle me-2"></i>Nuevo préstamo
                </a>
            <?php endif; ?>
        </div>

        <?php mostrar_flash(); ?>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="GET" action="index.php">
                    <div class="row g-2">
                        <div class="col-md-10">
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="text" name="buscar" class="form-control"
                                    placeholder="Buscar por libro, código de ejemplar o estudiante..."
                                    value="<?= limpiar($busqueda) ?>">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary w-100">Buscar</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <strong>Listado de préstamos</strong>
                <span class="badge bg-primary ms-2"><?= $totalPrestamos ?></span>
            </div>

            <div class="card-body">
                <?php if ($prestamos): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Libro / Ejemplar</th>
                                    <th>Estudiante</th>
                                    <th>Préstamo</th>
                                    <th>Vencimiento</th>
                                    <th>Devolución</th>
                                    <th>Estado</th>
                                    <?php if ($esAdmin): ?>
                                        <th class="text-end">Acciones</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($prestamos as $pr): ?>
                                    <?php
                                    $vencido = ($pr['estado'] === 'ACTIVO' && $pr['fecha_vencimiento'] < date('Y-m-d'));
                                    if ($pr['estado'] === 'DEVUELTO') {
                                        $badge = 'bg-secondary';
                                        $textoEstado = 'DEVUELTO';
                                    } elseif ($vencido) {
                                        $badge = 'bg-danger';
                                        $textoEstado = 'VENCIDO';
                                    } else {
                                        $badge = 'bg-primary';
                                        $textoEstado = 'ACTIVO';
                                    }
                                    ?>
                                    <tr>
                                        <td class="fw-semibold text-muted">#<?= (int) $pr['id_prestamo'] ?></td>
                                        <td>
                                            <div class="fw-semibold"><?= limpiar($pr['titulo']) ?></div>
                                            <small class="text-muted">Cód. ejemplar: <?= limpiar($pr['codigo_ejemplar']) ?></small>
                                        </td>
                                        <td>
                                            <?php if (!empty($pr['apellidos'])): ?>
                                                <div><?= limpiar($pr['apellidos'] . ', ' . $pr['nombres']) ?></div>
                                                <small class="text-muted"><?= limpiar($pr['codigo_estudiante']) ?></small>
                                            <?php else: ?>
                                                <span class="text-muted">Registro directo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= limpiar($pr['fecha_prestamo']) ?></td>
                                        <td><?= limpiar($pr['fecha_vencimiento']) ?></td>
                                        <td><?= limpiar($pr['fecha_devolucion'] ?? '-') ?></td>
                                        <td><span class="badge <?= $badge ?>"><?= $textoEstado ?></span></td>
                                        <?php if ($esAdmin): ?>
                                            <td class="text-end">
                                                <?php if ($pr['estado'] !== 'DEVUELTO'): ?>
                                                    <a href="devolver.php?id=<?= (int) $pr['id_prestamo'] ?>"
                                                        class="btn btn-sm btn-success">
                                                        <i class="bi bi-box-arrow-in-left me-1"></i>Devolver
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted small"><i class="bi bi-check2-all"></i> Entregado</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php render_paginacion($pagina, $totalPaginas, ['buscar' => $busqueda]); ?>
                <?php else: ?>
                    <div class="text-center py-5">
                        <i class="bi bi-arrow-left-right text-muted" style="font-size: 3rem;"></i>
                        <h5 class="mt-3">No hay préstamos registrados</h5>
                        <p class="text-muted">Registra un nuevo préstamo o ajusta tu búsqueda.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</main>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
