<?php
/**
 * Modal "Inactivos" de Gestión Usuarios y Gestión Médicos. Requiere $tipoInactivos ('usuarios'|'medicos'), $inactivos y $cupo.
 * El botón que lo abre está en cada página; el envío en dist/js/inactivos.js.
 */
$cupoSinEspacio = cupoLleno($cupo);
?>
<div class="modal fade" id="modalInactivos" data-tipo="<?= $tipoInactivos ?>" tabindex="-1" role="dialog" aria-labelledby="tituloInactivos" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="tituloInactivos"><?= $tipoInactivos === 'medicos' ? 'Médicos desactivados' : 'Usuarios desactivados' ?></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <?php if ($cupoSinEspacio): ?>
                    <div class="alert alert-warning"><?= htmlspecialchars(mensajeCupoLleno($cupo, $tipoInactivos)) ?></div>
                <?php endif; ?>
                <?php if (!$inactivos): ?>
                    <p class="text-center text-muted py-4 mb-0">No hay nadie desactivado en esta sede.</p>
                <?php else: ?>
                    <input type="search" class="form-control mb-3" id="buscarInactivos" placeholder="Buscar por nombre, usuario o correo" aria-label="Buscar inactivos">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Nombre</th><th>Usuario y correo</th><th><?= $tipoInactivos === 'medicos' ? 'Licencia' : 'Rol' ?></th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($inactivos as $u): ?>
                                <tr>
                                    <td class="align-middle"><?= htmlspecialchars($u['nombre']) ?></td>
                                    <td class="align-middle"><?= htmlspecialchars($u['usuario']) ?><small class="d-block text-muted"><?= htmlspecialchars($u['email'] ?? '') ?></small></td>
                                    <td class="align-middle"><?= htmlspecialchars($tipoInactivos === 'medicos' ? (string) $u['licencia_medica'] : ($u['medico_asistido'] ? 'Asistente de ' . $u['medico_asistido'] : (string) $u['nombre_rol'])) ?></td>
                                    <td class="align-middle text-right">
                                        <button type="button" class="btn btn-sm btn-outline-success text-nowrap btnReactivar" <?= $cupoSinEspacio ? 'disabled' : '' ?> data-id="<?= $u['id'] ?>" data-nombre="<?= htmlspecialchars($u['nombre']) ?>"><i class="fas fa-user-check"></i> Reactivar</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
