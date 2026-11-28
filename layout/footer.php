<footer class="main-footer">
    <strong>Copyright &copy; 2026 <a href="#">Tu Clínica</a>.</strong>
    Todos los derechos reservados.
  </footer>
</div> 
<script src="plugins/jquery/jquery.min.js"></script>
<script>
  // CSRF: todas las peticiones AJAX envían el token de la sesión
  $.ajaxSetup({ headers: { "X-CSRF-Token": $("meta[name=csrf-token]").attr("content") } });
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
<script src="dist/js/adminlte.min.js"></script>
<script src="dist/js/mayusculas.js"></script>
<script src="dist/js/usuarios.js"></script>
<script src="dist/js/centros.js"></script>
<script src="dist/js/especialidades.js"></script>
<script src="dist/js/consultorios.js"></script>
<script src="dist/js/disponibilidad.js"></script>
<script src="dist/js/pacientes.js"></script>
<script src="dist/js/medicos.js"></script>
<script src="dist/js/eps.js"></script>
<script src="dist/js/servicios.js"></script>
<script src="dist/js/diagnosticos.js"></script>
<script src="dist/js/manuales.js"></script>
<script src="dist/js/contratos.js"></script>
<script src="dist/js/facturacion.js"></script>
<script src="dist/js/dian_resoluciones.js"></script>
<script src="dist/js/farmacia_medicamentos.js"></script>
<script src="dist/js/crear_formula.js"></script>
<script src="dist/js/despacho_farmacia.js"></script>
<script src="dist/js/agenda_citas.js"></script>
<script src="dist/js/control_estados.js"></script>
<script src="dist/js/sala_espera.js"></script>
<script src="dist/js/panel_medico.js"></script>
<script src="dist/js/historia_clinica.js"></script>
<script src="dist/js/rips.js"></script>
<script src="dist/js/expediente.js"></script>
<script src="dist/js/atencion_express.js"></script>
<script src="dist/js/roles.js"></script>
<!-- Scripts requeridos -->

<script src="dist/js/inventario.js"></script>
<script src="dist/js/formatos.js"></script>
<script src="dist/js/auditoria.js"></script>
<script src="dist/js/notas_credito.js"></script>
</body>
</html>