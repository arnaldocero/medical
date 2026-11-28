<?php
session_start();
// Seguridad: sesión activa (o "Recordarme"); esta pantalla es solo para el Administrador
require_once 'config/auth.php';
protegerPagina([]);
if (!esAdmin()) {
    $_SESSION['security_error'] = 'Acceso denegado: las copias de seguridad solo las consulta el Administrador.';
    header('Location: index.php');
    exit();
}
require_once 'config/backup.php';

$copias = listarBackups();
$horas = horasDesdeUltimoBackup();
$alDia = $horas !== null && $horas <= BACKUP_HORAS_ALERTA;
$totalBytes = array_sum(array_map(fn($c) => (int) $c['bytes'] + (int) ($c['adjuntos_bytes'] ?? 0), $copias));
$log = ultimasLineasLogBackup(12);

// Comando para el Cron de cPanel, calculado con las rutas reales de este servidor
$rutaScript = realpath(__DIR__ . '/scripts/backup.php');
$phpCli = PHP_BINDIR . (DIRECTORY_SEPARATOR === '\\' ? '\\php.exe' : '/php');
$comandoCron = $phpCli . ' ' . $rutaScript . ' >/dev/null 2>&1';

include 'layout/header.php';
include 'layout/nav.php';
include 'layout/sidebar.php';
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-database text-primary"></i> Copias de Seguridad</h1>
            <small class="text-muted">Copias automáticas de la base de datos (diarias) y de los adjuntos de pacientes (semanales).</small>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-4">
                    <div class="small-box <?= $alDia ? 'bg-success' : 'bg-danger' ?>">
                        <div class="inner">
                            <h4 class="mb-1"><?= $horas === null ? 'Sin copias' : ($alDia ? 'Al día' : 'ATRASADA') ?></h4>
                            <p class="mb-0"><?= $horas === null ? 'Aún no se ha generado ninguna copia.' : 'Última copia hace ' . ($horas < 1 ? round($horas * 60) . ' minutos' : round($horas, 1) . ' horas') ?></p>
                        </div>
                        <div class="icon"><i class="fas <?= $alDia ? 'fa-check-circle' : 'fa-exclamation-triangle' ?>"></i></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="small-box bg-info">
                        <div class="inner"><h4 class="mb-1"><?= count($copias) ?> copias</h4><p class="mb-0">Ocupan <?= formatoBytes($totalBytes) ?></p></div>
                        <div class="icon"><i class="fas fa-archive"></i></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="small-box bg-secondary">
                        <div class="inner"><h4 class="mb-1">Retención</h4><p class="mb-0"><?= (int) env('BACKUP_DIAS', 14) ?> diarias + <?= (int) env('BACKUP_SEMANAS', 8) ?> semanales</p></div>
                        <div class="icon"><i class="fas fa-history"></i></div>
                    </div>
                </div>
            </div>

            <?php if (!$alDia): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i>
                <?= $horas === null ? 'No hay copias de seguridad.' : 'Hace más de ' . BACKUP_HORAS_ALERTA . ' horas que no se genera una copia.' ?>
                Verifique la tarea programada (Cron Jobs) en cPanel con el comando de abajo.
            </div>
            <?php endif; ?>

            <div class="card card-outline card-primary">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-list"></i> Copias disponibles</h3></div>
                <div class="card-body p-0">
                    <table class="table table-sm table-striped mb-0">
                        <thead>
                            <tr><th>Fecha</th><th>Tipo</th><th>Archivo</th><th class="text-right">Tamaño</th><th class="text-right">Tablas</th><th class="text-right">Filas</th><th>Método</th><th>Adjuntos</th><th>Estado</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($copias as $c): ?>
                            <tr>
                                <td class="text-nowrap"><?= htmlspecialchars($c['fecha']) ?></td>
                                <td><?= !empty($c['semanal']) ? '<span class="badge badge-primary">Semanal</span>' : '<span class="badge badge-light border">Diaria</span>' ?></td>
                                <td><small><code><?= htmlspecialchars($c['archivo']) ?></code></small></td>
                                <td class="text-right"><?= formatoBytes($c['bytes']) ?></td>
                                <td class="text-right"><?= (int) $c['tablas'] ?></td>
                                <td class="text-right"><?= number_format((int) $c['filas'], 0, ',', '.') ?></td>
                                <td><?= htmlspecialchars($c['metodo']) ?></td>
                                <td><?= !empty($c['adjuntos']) ? formatoBytes($c['adjuntos_bytes']) : '<span class="text-muted">—</span>' ?></td>
                                <td><?= $c['integro'] ? '<span class="badge badge-success"><i class="fas fa-check"></i> Íntegra</span>' : '<span class="badge badge-danger">Falta o está dañada</span>' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$copias): ?>
                            <tr><td colspan="9" class="text-center text-muted p-3">Todavía no hay copias.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="row">
                <div class="col-lg-7">
                    <div class="card card-outline card-secondary">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-cog"></i> Configuración (una sola vez)</h3></div>
                        <div class="card-body small">
                            <p class="mb-1">En cPanel → <strong>Cron Jobs</strong> → "Agregar nuevo trabajo de cron": elija <strong>una vez al día</strong>
                                (por ejemplo a las 3:00 a. m.) y pegue este comando:</p>
                            <pre class="bg-light border p-2 mb-2" style="white-space: pre-wrap;"><?= htmlspecialchars($comandoCron) ?></pre>
                            <p class="mb-1">Las copias se guardan fuera de la web, en: <code><?= htmlspecialchars(directorioBackups()) ?></code></p>
                            <p class="mb-0 text-muted">Para recibir un correo si una copia falla, agregue <code>BACKUP_EMAIL_ALERTAS=su@correo.com</code> al archivo .env del servidor.
                                Para guardar una copia fuera del servidor, descárguela periódicamente desde el Administrador de archivos de cPanel.</p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="card card-outline card-secondary">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-file-alt"></i> Últimos registros</h3></div>
                        <div class="card-body p-2">
                            <pre class="small mb-0" style="white-space: pre-wrap; max-height: 260px; overflow-y: auto;"><?= $log ? htmlspecialchars(implode("\n", array_reverse($log))) : 'Sin registros todavía.' ?></pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<?php include 'layout/footer.php'; ?>
