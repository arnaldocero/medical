<?php 
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('diagnosticos.cie10');
if (!isset($_SESSION['id'])) { header("Location: login.php"); exit(); }

include 'layout/header.php'; 
include 'layout/nav.php'; 
include 'layout/sidebar.php'; 
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-12">
                    <h1><i class="fas fa-notes-medical"></i> Catálogo de Diagnósticos (CIE-10 / CIE-11)</h1>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="card">
            <div class="card-header bg-light">
                <div class="row">
                    <div class="col-md-6 mt-1">
                        <h3 class="card-title text-muted">Escribe un código o palabra clave para filtrar la base de datos internacional</h3>
                    </div>
                    <div class="col-md-6">
                        <!-- Buscador dinámico acoplado al servidor -->
                        <div class="input-group">
                            <input type="text" id="searchDiag" class="form-control" placeholder="Ej: E119, Diabetes, Hipertensión, Fractura...">
                            <div class="input-group-append">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <p class="text-muted small">Catálogo de consulta, común para todas las clínicas. Si falta un código o encuentra un error, comuníquese con su proveedor del sistema.</p>
                <div class="table-responsive">
                    <table id="tablaDiagnosticos" class="table table-bordered table-striped w-100">
                        <thead>
                            <tr>
                                <th style="width: 12%;">Código CIE</th>
                                <th>Descripción de la Patología / Enfermedad</th>
                                <th style="width: 12%;">Clasificación</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</div>

<?php include 'layout/footer.php'; ?>
