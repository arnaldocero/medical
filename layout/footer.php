<footer class="main-footer">
    <strong>Copyright &copy; 2026 <a href="#">Tu Clínica</a>.</strong>
    Todos los derechos reservados.
  </footer>
</div> 
<?php
// Los scripts propios llevan ?v=fecha de modificación: tras cada despliegue el navegador descarga la versión nueva
if (!function_exists('versionArchivo')) {
    function versionArchivo($ruta) {
        $archivo = __DIR__ . '/../' . $ruta;
        return $ruta . (is_file($archivo) ? '?v=' . filemtime($archivo) : '');
    }
}
?>
<script src="plugins/jquery/jquery.min.js"></script>
<script>
  // CSRF: todas las peticiones AJAX envían el token de la sesión
  $.ajaxSetup({ headers: { "X-CSRF-Token": $("meta[name=csrf-token]").attr("content") } });
  // Usuario desactivado, con la contraseña cambiada o sin su sede, con la pantalla abierta: el servidor cerró su sesión (config/sesion_activa.php)
  $(document).ajaxError(function (e, xhr) {
    if (xhr.status !== 401) return;
    try { const r = JSON.parse(xhr.responseText); if (r.login) location.href = r.login; } catch (err) { /* otra respuesta 401 */ }
  });
</script>
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="plugins/datatables/jquery.dataTables.min.js"></script>
<script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
<script src="plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="plugins/select2/js/select2.full.min.js"></script>
<script src="plugins/toastr/toastr.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/locales/es.js"></script>
<script src="plugins/sweetalert2/sweetalert2.all.min.js"></script>
<script src="<?= versionArchivo('dist/js/adminlte.min.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/mayusculas.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/usuarios.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/centros.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/especialidades.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/consultorios.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/disponibilidad.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/pacientes.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/medicos.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/eps.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/servicios.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/diagnosticos.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/manuales.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/contratos.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/facturacion.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/dian_resoluciones.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/farmacia_medicamentos.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/crear_formula.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/despacho_farmacia.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/agenda_citas.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/control_estados.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/sala_espera.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/panel_medico.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/historia_clinica.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/rips.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/facturacion_electronica.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/particular.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/paciente_rapido.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/caja.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/cartera.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/expediente.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/atencion_express.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/roles.js') ?>"></script>
<!-- Scripts requeridos -->

<script src="<?= versionArchivo('dist/js/inventario.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/formatos.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/auditoria.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/notas_credito.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/firma.js') ?>"></script>
<script src="<?= versionArchivo('dist/js/consentimientos.js') ?>"></script>
</body>
</html>