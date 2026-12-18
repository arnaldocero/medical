<?php 
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('financiero.historial');
if (!isset($_SESSION['id']) || !isset($_SESSION['clinica'])) { header("Location: login.php"); exit(); }

require_once 'config/db.php';
require_once 'config/facturacion_electronica.php';
$clinica_id = intval($_SESSION['clinica']);

// Consulta avanzada para listar cabeceras de facturas con nombres de pacientes y EPS
$query = "SELECT f.id, f.numero_factura, f.subtotal, f.total, f.metodo_pago, f.estado, f.fecha_emision,
                 (SELECT COALESCE(SUM(n.total), 0) FROM notas_credito n WHERE n.factura_id = f.id) AS total_notas,
                 (SELECT CONCAT(fe.estado, '|', IF(fe.proveedor <> 'simulado' AND fe.ambiente <> 'produccion', 'pruebas', fe.proveedor)) FROM fe_documentos fe WHERE fe.factura_id = f.id AND fe.nota_id IS NULL ORDER BY fe.id DESC LIMIT 1) AS estado_fe,
                 u.nombre AS nombre_paciente,
                 e.nombre AS nombre_eps
          FROM facturas f
          INNER JOIN usuarios_clinicas u ON f.paciente_id = u.id
          LEFT JOIN contratos c ON f.contrato_id = c.id
          LEFT JOIN eps e ON c.eps_id = e.id
          WHERE f.clinica_id = ? AND " . sqlEnSedes('f.centro_id') . "
          ORDER BY f.fecha_emision DESC";

$stmt = $pdo->prepare($query);
$stmt->execute([$clinica_id]);
$facturas = $stmt->fetchAll(PDO::FETCH_ASSOC);

include 'layout/header.php'; 
include 'layout/nav.php'; 
include 'layout/sidebar.php'; 
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-history"></i> Historial de Facturación</h1>
        </div>
    </section>

    <section class="content">
        <div class="card card-navy">
            <div class="card-header">
                <h3 class="card-title">Facturas Emitidas</h3>
            </div>
            <div class="card-body">
                <table class="table table-bordered table-striped" id="tablaHistorial">
                    <thead>
                        <tr>
                            <th>Nº Factura</th>
                            <th>Fecha</th>
                            <th>Paciente</th>
                            <th>Cobertura</th>
                            <th>Método Pago</th>
                            <th>Total</th>
                            <th>Estado</th>
                            <th class="text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($facturas)): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted">No se han registrado facturas en esta clínica.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($facturas as $f): ?>
                                <tr>
                                    <td class="text-bold text-navy"><?= $f['numero_factura'] ?></td>
                                    <td><?= date('d/m/Y g:i A', strtotime($f['fecha_emision'])) ?></td>
                                    <td><?= htmlspecialchars($f['nombre_paciente']) ?></td>
                                    <td><?= $f['nombre_eps'] ? htmlspecialchars($f['nombre_eps']) : '<span class="badge badge-secondary">Particular</span>' ?></td>
                                    <td><span class="badge badge-light"><?= $f['metodo_pago'] ?></span></td>
                                    <td class="text-bold text-success">$ <?= number_format($f['total'], 2, ',', '.') ?></td>
                                    <td>
                                        <?php $saldo = (float) $f['total'] - (float) $f['total_notas']; ?>
                                        <?php if ($f['estado'] === 'ANULADA'): ?>
                                            <span class="badge badge-danger">ANULADA</span>
                                        <?php elseif ($f['estado'] === 'NOTA PARCIAL'): ?>
                                            <span class="badge badge-warning">NOTA CRÉDITO PARCIAL</span>
                                            <small class="d-block text-muted">Saldo $ <?= number_format($saldo, 0, ',', '.') ?></small>
                                        <?php else: ?>
                                            <span class="badge badge-success">EMITIDA</span>
                                        <?php endif; ?>
                                        <?php
                                        // Estado ante la DIAN (facturación electrónica por proveedor tecnológico)
                                        [$estadoFe, $proveedorFe] = array_pad(explode('|', (string) $f['estado_fe']), 2, '');
                                        if ($estadoFe !== ''):
                                            [$textoFe, $colorFe] = FE_ESTADOS[$estadoFe] ?? FE_ESTADOS['pendiente']; ?>
                                            <small class="d-block mt-1"><span class="badge badge-<?= $colorFe ?>">DIAN: <?= $textoFe ?></span><?= in_array($proveedorFe, ['simulado', 'pruebas'], true) ? ' <span class="badge badge-light border">' . $proveedorFe . '</span>' : '' ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <!-- Botón Ver en Línea -->
                                        <button type="button" class="btn btn-info btn-sm btnVerDetalles" data-id="<?= $f['id'] ?>" title="Ver en línea">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <!-- Botón Imprimir / PDF -->
                                        <a href="generar_pdf.php?id=<?= $f['id'] ?>" target="_blank" class="btn btn-danger btn-sm" title="Generar PDF / Imprimir">
                                            <i class="fas fa-file-pdf"></i>
                                        </a>
                                        <!-- Botón Nota Crédito (anulación total o parcial) -->
                                        <?php if (tienePermiso('financiero.notas_credito') && $saldo > 0): ?>
                                        <button type="button" class="btn btn-warning btn-sm btnNotaCredito" data-id="<?= $f['id'] ?>" data-numero="<?= htmlspecialchars($f['numero_factura']) ?>" title="Nota crédito / Anular">
                                            <i class="fas fa-undo-alt"></i>
                                        </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<!-- VENTANA MODAL PARA VISUALIZACIÓN EN LÍNEA -->
<div class="modal fade" id="modalDetalleFactura" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-navy text-white">
                <h5 class="modal-title" id="modalFacturaTitulo">Detalles de Factura</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="modalFacturaCuerpo">
                <!-- El contenido dinámico se inyectará aquí vía AJAX -->
                <div class="text-center p-4">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-2">Cargando auditoría de conceptos...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="0" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- VENTANA MODAL: EMITIR NOTA CRÉDITO -->
<div class="modal fade" id="modalNotaCredito" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <form id="formNotaCredito">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="fas fa-undo-alt"></i> Nota crédito · Factura <span id="ncNumeroFactura"></span></h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="factura_id" id="ncFacturaId">
                    <div class="alert alert-light border small mb-3">
                        <i class="fas fa-info-circle text-info"></i>
                        La factura no se borra: la nota crédito la referencia y descuenta su valor. Con <strong>anulación</strong> se acredita todo el saldo.
                        Una nota emitida no se puede modificar.
                    </div>
                    <div class="custom-control custom-checkbox mb-3" id="ncGlosaBloque" hidden>
                        <input type="checkbox" class="custom-control-input" id="ncGlosa" name="glosa_id">
                        <label class="custom-control-label" for="ncGlosa" id="ncGlosaTexto"></label>
                    </div>
                    <div class="row">
                        <div class="col-md-5 form-group">
                            <label>Concepto (DIAN) <span class="text-danger">*</span></label>
                            <select name="concepto" id="ncConcepto" class="form-control" required></select>
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Tipo</label>
                            <select name="tipo" id="ncTipo" class="form-control">
                                <option value="total">Total (todo el saldo)</option>
                                <option value="parcial">Parcial</option>
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>Saldo disponible</label>
                            <input type="text" id="ncSaldo" class="form-control font-weight-bold" readonly>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Motivo <span class="text-danger">*</span></label>
                        <textarea name="motivo" class="form-control" rows="2" minlength="10" required placeholder="Ej: El paciente no asistió; se anula la factura emitida por error"></textarea>
                    </div>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light">
                            <tr><th>Servicio</th><th class="text-right">Facturado</th><th class="text-right">Ya acreditado</th><th class="text-right">Disponible</th>
                                <th style="width: 110px;">Cantidad</th><th style="width: 160px;">Valor a acreditar</th></tr>
                        </thead>
                        <tbody id="ncLineas"></tbody>
                        <tfoot><tr><th colspan="5" class="text-right">Total de la nota</th><th id="ncTotal" class="text-right">$ 0</th></tr></tfoot>
                    </table>
                    <div class="form-row" id="ncDevolucion" hidden>
                        <div class="col-md-7 form-group">
                            <label for="ncDevMedio">¿Devuelve dinero al paciente? <span class="text-danger">*</span></label>
                            <select name="devolucion" id="ncDevMedio" class="form-control">
                                <option value="">Seleccione...</option>
                                <option value="NO">No se devuelve dinero</option>
                                <option value="EFECTIVO">Sí, en efectivo</option>
                                <option value="TARJETA">Sí, a la tarjeta</option>
                                <option value="TRANSFERENCIA">Sí, por transferencia</option>
                            </select>
                            <small class="text-muted">Se descuenta de su caja. Si va a facturar de nuevo con ese mismo dinero, elija también el medio en que se pagó: el cobro nuevo lo compensa.</small>
                        </div>
                        <div class="col-md-5 form-group" id="ncDevBloqueValor" hidden>
                            <label for="ncDevValor">Valor devuelto</label>
                            <input type="number" name="devolucion_valor" id="ncDevValor" class="form-control" min="1" step="0.01">
                        </div>
                    </div>
                    <div id="ncNotasPrevias"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning" id="btnEmitirNC"><i class="fas fa-check"></i> Emitir nota crédito</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include 'layout/footer.php'; ?>
