<?php
/**
 * Partes comunes de los impresos clínicos (fórmula, órdenes, remisión): encabezado institucional con logo,
 * NIT y código de habilitación de la sede, datos del paciente, firma del profesional y estilos de impresión
 * con "Página X de Y".
 */
require_once __DIR__ . '/rips.php';
require_once __DIR__ . '/clinica.php';

function e_imp($t): string
{
    return htmlspecialchars((string) ($t ?? ''), ENT_QUOTES);
}

/** Sede (prestador) del documento; si no hay, la primera sede activa de la clínica. */
function sedeImpresion(PDO $pdo, int $clinicaId, ?int $centroId): array
{
    $stmt = $pdo->prepare("SELECT cm.nombre_centro, cm.nit, cm.codigo_habilitacion, cm.direccion, cm.ciudad, cm.telefono, cm.email, cc.nombre_clinica
                           FROM clientes_clinicas cc LEFT JOIN centros_medicos cm ON cm.clinica_id = cc.id AND (cm.id = ? OR ? IS NULL)
                           WHERE cc.id = ? ORDER BY cm.estado DESC, cm.id LIMIT 1");
    $stmt->execute([$centroId, $centroId, $clinicaId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

/** Paciente por su id de usuarios_clinicas. */
function pacienteImpresion(PDO $pdo, int $usuarioId, ?string $fechaReferencia = null): array
{
    $stmt = $pdo->prepare("SELECT u.nombre, u.email, pd.*, e.nombre AS eps_nombre FROM usuarios_clinicas u
                           JOIN pacientes_datos pd ON pd.usuario_id = u.id LEFT JOIN eps e ON e.id = pd.eps_id WHERE u.id = ?");
    $stmt->execute([$usuarioId]);
    $p = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    if ($p) {
        $p['edad'] = $p['fecha_nacimiento'] ? (new DateTime($p['fecha_nacimiento']))->diff(new DateTime($fechaReferencia ?? 'now'))->y : null;
        $p['tipo_usuario_nombre'] = $p['tipo_usuario'] ? (catalogoRips($pdo, 'RIPSTipoUsuarioVersion2', true)[$p['tipo_usuario']] ?? $p['tipo_usuario']) : '';
    }
    return $p;
}

/** Profesional por su id de usuarios_clinicas. */
function medicoImpresion(PDO $pdo, int $usuarioId): array
{
    $stmt = $pdo->prepare("SELECT u.nombre, dm.tipo_documento, dm.numero_documento, dm.licencia_medica, es.nombre AS especialidad
                           FROM usuarios_clinicas u LEFT JOIN datos_medicos dm ON dm.usuario_id = u.id LEFT JOIN especialidades es ON es.id = dm.especialidad
                           WHERE u.id = ?");
    $stmt->execute([$usuarioId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

function cssImpresion(): string
{
    return <<<'CSS'
<style>
    @page { size: letter; margin: 12mm 12mm 14mm 12mm;
        @bottom-center { content: "Página " counter(page) " de " counter(pages); font: 9px Arial, sans-serif; color: #666; } }
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #111; margin: 0; }
    .barra { position: sticky; top: 0; background: #f4f6f9; border-bottom: 1px solid #ccc; padding: 8px 12px; text-align: right; z-index: 5; }
    .barra button { background: #0b7a75; color: #fff; border: 0; padding: 7px 14px; border-radius: 4px; font-size: 13px; cursor: pointer; }
    .hoja { max-width: 820px; margin: 0 auto; padding: 10px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 7px; }
    th, td { border: 1px solid #333; padding: 4px 6px; vertical-align: top; text-align: left; }
    tr.sec th { background: #d9d9d9; font-weight: bold; text-transform: uppercase; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .enc td { border: 0; vertical-align: middle; padding: 0 2px; }
    .enc .titulo { text-align: center; font-size: 17px; font-weight: bold; }
    .enc .titulo small { display: block; font-size: 11px; font-weight: normal; }
    .enc .der { text-align: right; font-size: 10.5px; }
    .enc img { max-height: 55px; max-width: 170px; }
    .clinica { font-weight: bold; font-size: 13px; }
    .lbl { font-weight: bold; }
    .meta { display: flex; justify-content: space-between; font-size: 9px; color: #666; margin-bottom: 4px; }
    .text-center { text-align: center; }
    .text-muted { color: #666; }
    .nota { font-size: 9.5px; color: #444; }
    tr, .firma { page-break-inside: avoid; }
    .firma { margin-top: 38px; width: 280px; }
    .firma .linea { border-top: 1px solid #111; padding-top: 3px; }
    @media print { .barra { display: none; } .hoja { max-width: none; padding: 0; } }
</style>
CSS;
}

function encabezadoImpresionHtml(int $clinicaId, array $sede, string $titulo, string $subtitulo, string $quienImprime): string
{
    $logo = logoClinica($clinicaId);
    $izq = $logo ? '<img src="' . e_imp($logo) . '" alt="Logo">' : '<span class="clinica">' . e_imp($sede['nombre_clinica'] ?? '') . '</span>';
    $dir = trim(($sede['direccion'] ?? '') . ', ' . ($sede['ciudad'] ?? ''), ', ');
    $contacto = implode(' · ', array_filter([$sede['telefono'] ?? '', $sede['email'] ?? '']));
    return '<div class="meta"><span>Impreso: ' . date('d/m/Y h:i a') . ' · ' . e_imp($quienImprime) . '</span><span></span></div>'
        . '<table class="enc"><tr><td style="width:30%">' . $izq . '</td>'
        . '<td class="titulo">' . e_imp($titulo) . '<small>' . e_imp($subtitulo) . '</small></td>'
        . '<td class="der" style="width:34%"><b>' . e_imp($sede['nombre_centro'] ?? '') . '</b><br>NIT: ' . e_imp($sede['nit'] ?? '')
        . '<br>Código de habilitación: ' . e_imp($sede['codigo_habilitacion'] ?? '') . '<br>' . e_imp($dir) . ($contacto ? '<br>' . e_imp($contacto) : '') . '</td></tr></table>';
}

function pacienteImpresionHtml(array $p): string
{
    return '<table><tr class="sec"><th colspan="4">Datos del paciente</th></tr>'
        . '<tr><td colspan="2"><span class="lbl">Nombre:</span> ' . e_imp($p['nombre'] ?? '') . '</td><td colspan="2"><span class="lbl">Identificación:</span> '
        . e_imp(($p['tipo_documento'] ?? '') . ' ' . ($p['documento_identidad'] ?? '')) . '</td></tr>'
        . '<tr><td><span class="lbl">Historia clínica N.º:</span> ' . e_imp($p['documento_identidad'] ?? '') . '</td><td><span class="lbl">Edad:</span> '
        . ($p['edad'] !== null ? (int) $p['edad'] . ' años' : '') . '</td><td><span class="lbl">Sexo:</span> ' . e_imp($p['genero'] ?? '') . '</td><td><span class="lbl">Teléfono:</span> '
        . e_imp($p['telefono_contacto'] ?? '') . '</td></tr>'
        . '<tr><td colspan="2"><span class="lbl">Tipo de usuario:</span> ' . e_imp($p['tipo_usuario_nombre'] ?? '') . '</td><td colspan="2"><span class="lbl">EPS:</span> '
        . e_imp(($p['eps_nombre'] ?? '') ?: 'PARTICULAR') . '</td></tr></table>';
}

function firmaImpresionHtml(array $m, string $rotulo): string
{
    $doc = trim(($m['tipo_documento'] ?? '') . ' ' . ($m['numero_documento'] ?? ''));
    return '<div class="firma"><div class="linea"><span class="lbl">' . e_imp($m['nombre'] ?? '') . '</span><br>' . e_imp($rotulo)
        . ($doc ? '<br>' . e_imp($doc) : '') . (!empty($m['licencia_medica']) ? '<br>Registro profesional: ' . e_imp($m['licencia_medica']) : '')
        . (!empty($m['especialidad']) ? '<br>' . e_imp($m['especialidad']) : '') . '</div></div>';
}

/** Abre el diálogo de impresión al cargar (salvo ?ver=1, para revisar en pantalla). */
function scriptImprimirHtml(): string
{
    return empty($_GET['ver']) ? "<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });</script>" : '';
}
