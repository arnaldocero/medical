<?php
/**
 * Página PÚBLICA para leer y firmar un consentimiento: firmar.php#CODIGO
 * Sirve para la firma en la clínica (tableta o computador) y para el enlace que recibe el paciente.
 * No usa sesión ni menú del sistema. El documento solo se entrega por ajax/firmar_action.php.
 */
require_once __DIR__ . '/config/consentimientos.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex');
$v = fn($f) => $f . '?v=' . filemtime(__DIR__ . '/' . $f);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Leer y firmar</title>
    <link rel="stylesheet" href="dist/css/adminlte.min.css">
    <style>
        body { background: #f4f6f9; font-size: 17px; }
        .hojaFirma { max-width: 760px; margin: 0 auto; padding: 16px; }
        #documento h3 { font-size: 1.1rem; font-weight: 700; margin: 1.2rem 0 .3rem; }
        #documento p { overflow-wrap: anywhere; }
        .lienzoFirma { display: block; width: 100%; height: 220px; background: #fff; border: 2px dashed #6c757d; border-radius: 6px; touch-action: none; cursor: crosshair; }
        .custom-control-label { cursor: pointer; }
        .firmas { width: 100%; } .firmas td { vertical-align: bottom; padding: 8px; }
        .nota { font-size: 12px; color: #555; }
        [hidden] { display: none !important; }
        @media print { .noImprimir { display: none !important; } body { background: #fff; font-size: 12px; } .card { box-shadow: none !important; border: 0; } }
    </style>
</head>
<body>
<main class="hojaFirma">
    <h1 class="h4 text-center my-3" id="clinica">Leer y firmar</h1>
    <div class="alert alert-danger" id="error" role="alert" hidden></div>
    <p class="text-center text-muted" id="cargando">Abriendo el documento...</p>

    <form class="card" id="formDocumento" autocomplete="off" hidden>
        <div class="card-body">
            <label for="documentoPaciente">Número de documento del paciente</label>
            <input type="text" class="form-control form-control-lg" id="documentoPaciente" maxlength="20" required>
            <small class="form-text text-muted">Lo pedimos para confirmar que el documento es para usted.</small>
            <button class="btn btn-success btn-lg btn-block mt-3">Abrir documento</button>
        </div>
    </form>

    <div id="contenido" hidden>
        <div class="card">
            <div class="card-body">
                <div class="alert alert-success noImprimir" id="listo" hidden></div>
                <h2 class="h5 text-center" id="titulo"></h2>
                <p class="text-center text-muted mb-4" id="datos"></p>
                <div id="documento"></div>
                <div id="firmas"></div>
            </div>
        </div>
        <button type="button" class="btn btn-outline-secondary btn-block mb-4 noImprimir" id="btnImprimir" hidden>Imprimir o guardar mi copia</button>
    </div>

    <form class="card noImprimir" id="formFirma" autocomplete="off" hidden>
        <div class="card-body">
            <div id="bloqueQuien">
                <label for="quien">¿Quién firma?</label>
                <select class="form-control form-control-lg mb-3" id="quien" name="quien">
                    <option value="paciente" id="opPaciente">El paciente</option>
                    <option value="representante">Otra persona, en nombre del paciente</option>
                </select>
            </div>
            <div id="bloqueRepresentante" hidden>
                <p class="alert alert-info" id="avisoMenor" hidden>El paciente es menor de edad. Debe firmar su madre, su padre o su representante.</p>
                <div class="form-group"><label for="repNombre">Nombre completo de quien firma</label><input type="text" class="form-control" id="repNombre" name="rep_nombre" maxlength="150"></div>
                <div class="form-group"><label for="repDocumento">Documento de quien firma</label><input type="text" class="form-control" id="repDocumento" name="rep_documento" maxlength="20"></div>
                <div class="form-group"><label for="repParentesco">Parentesco</label><select class="form-control" id="repParentesco" name="rep_parentesco"><option value="">Seleccione...</option>
                    <?php foreach (PARENTESCOS as $p): ?><option><?= e_imp($p) ?></option><?php endforeach; ?></select></div>
                <div class="form-group" id="bloqueRepMotivo"><label for="repMotivo">¿Por qué no puede firmar el paciente?</label><input type="text" class="form-control" id="repMotivo" name="rep_motivo" maxlength="150"></div>
            </div>

            <div class="custom-control custom-checkbox mb-2"><input type="checkbox" class="custom-control-input" id="declaraLectura" name="declara_lectura" value="1" required>
                <label class="custom-control-label font-weight-normal" for="declaraLectura">Leí el documento y lo entendí. Pude hacer preguntas y me las respondieron.</label></div>
            <div class="custom-control custom-checkbox mb-3"><input type="checkbox" class="custom-control-input" id="declaraFirma" name="declara_firma" value="1" required>
                <label class="custom-control-label font-weight-normal" for="declaraFirma">Acepto firmar por este medio electrónico, con el mismo valor que mi firma en papel. Se guardarán mi firma, la fecha, la hora y la dirección IP.</label></div>

            <label for="lienzo">Firme con el dedo o con el mouse</label>
            <canvas class="lienzoFirma" id="lienzo" aria-label="Recuadro para firmar"></canvas>
            <button type="button" class="btn btn-link px-0" id="btnBorrar">Borrar y firmar de nuevo</button>

            <button class="btn btn-success btn-lg btn-block mt-2" value="acepta">Firmar y aceptar</button>
            <button type="button" class="btn btn-link btn-block text-danger" id="btnNoAcepto">No acepto el procedimiento</button>
            <div id="bloqueRechazo" hidden>
                <div class="form-group"><label for="motivo">Motivo <small class="text-muted">opcional</small></label><textarea class="form-control" id="motivo" name="motivo" rows="2" maxlength="500"></textarea></div>
                <p>Firme en el recuadro para dejar constancia de que no acepta.</p>
                <button class="btn btn-danger btn-lg btn-block" value="rechaza">Firmar que no acepto</button>
            </div>
        </div>
    </form>
</main>
<script src="plugins/jquery/jquery.min.js"></script>
<script src="<?= $v('dist/js/firma.js') ?>"></script>
<script src="<?= $v('dist/js/firmar.js') ?>"></script>
</body>
</html>
