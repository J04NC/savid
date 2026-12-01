<?php
/** @var array $scope */
/** @var bool $configurado */
/** @var string $desde */
/** @var string $hasta */
/** @var string $tokenJob */
/** @var ?array $reporte */
/** @var ?array $trabajo Cálculo en segundo plano en curso: token, estado, lineas, segundos */

$fmt = static fn (float $v): string => SihosCartera2193Service::formatoMoneda($v);
$num = static fn (float $v): string => number_format($v, 0, ',', '.');
$urlDescarga = static fn (string $archivo): string => '?url=sihos/liquidacionDescargar&empresa_id=' . (int)($scope['empresaId'] ?? 0)
    . '&job=' . rawurlencode($tokenJob) . '&archivo=' . $archivo;
// Atributos de una celda numérica clicable (como en cartera 2193): abre el modal con las líneas que forman ese valor.
// La fila (si tiene data-liq-filtro) aporta el filtro de quién; la celda, el de qué columna.
$celdaClic = static fn (array $filtro, string $titulo, float $valor = 1.0): string => abs($valor) < 0.005 ? '' :
    ' data-liq-extra="' . htmlspecialchars($filtro === [] ? '{}' : (string)json_encode($filtro), ENT_QUOTES) . '"'
    . ' data-liq-titulo="' . htmlspecialchars($titulo, ENT_QUOTES) . '" tabindex="0" title="Clic para ver las líneas" style="text-align:right;"';
?>

<div class="module-container auditoria-page">

    <div class="crud-toolbar auditoria-toolbar">
        <div class="auditoria-toolbar-title">
            <h2 class="auditoria-title">SIHOS — Liquidación</h2>
            <p class="auditoria-subtitle">Producción por actividad, especialidad y profesional de las liquidaciones confirmadas del rango elegido. Una fila por línea de liquidación (sin agrupar), con el tipo de servicio del CUPS. Reporte de solo lectura; no incluye datos del paciente.</p>
        </div>
    </div>

    <?php $filterUrl = 'sihos/liquidacion'; require BASE_PATH . '/app/views/sgd/_empresa_filter.php'; ?>

    <?php
    /* _empresa_filter.php también usa $empresaId internamente; se recalcula
       aquí después del require para no quedarse con el valor pisado. */
    $empresaId = $scope['empresaId'] ?? null;
    ?>

    <?php if ($empresaId === null): ?>
        <p class="field-note sgd-page-empty">Seleccione la empresa en el filtro superior para ver este reporte.</p>
    <?php elseif (!$configurado): ?>
        <p class="modal-form-alert">⚠️ Esta empresa no tiene conexión a SIHOS configurada. Ve a <a href="?url=sihos&empresa_id=<?= (int)$empresaId ?>">Conexión SIHOS</a>.</p>
    <?php else: ?>

        <form method="get" id="sihosLiquidacionForm" class="crud-form auditoria-filters-grid" style="margin-bottom:20px;">
            <input type="hidden" name="url" value="sihos/liquidacion">
            <input type="hidden" name="empresa_id" value="<?= (int)$empresaId ?>">
            <div class="form-group">
                <label for="sihosLiquidacionDesde">Fecha de liquidación — desde</label>
                <input type="date" id="sihosLiquidacionDesde" name="desde" class="form-input" required value="<?= htmlspecialchars($desde) ?>">
            </div>
            <div class="form-group">
                <label for="sihosLiquidacionHasta">Hasta</label>
                <input type="date" id="sihosLiquidacionHasta" name="hasta" class="form-input" required value="<?= htmlspecialchars($hasta) ?>">
            </div>
            <div class="form-group">
                <label for="sihosLiquidacionEntidades" title="Entidades con más cantidad del rango que tienen columna propia de valor unitario en la tabla por CUPS; el resto va en 'Otras entidades'">Entidades con valor unitario</label>
                <select id="sihosLiquidacionEntidades" name="entidades" class="form-input">
                    <?php foreach ([3, 4, 5] as $nEnt): ?><option value="<?= $nEnt ?>"<?= (int)($_GET['entidades'] ?? 3) === $nEnt ? ' selected' : '' ?>><?= $nEnt ?> más usadas</option><?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="align-self:flex-end;">
                <button type="submit" name="buscar" value="1" class="auditoria-btn-primary">🔍 Consultar</button>
            </div>
        </form>

        <?php if ($trabajo !== null): ?>
            <div class="field-note" style="margin:16px 0;">
                ⏳ Generando el reporte en segundo plano… <strong><?= $num((float)$trabajo['lineas']) ?></strong> línea(s) procesadas
                · <?= htmlspecialchars($trabajo['desde']) ?> a <?= htmlspecialchars($trabajo['hasta']) ?>.
                Puede tardar varios minutos en rangos largos; esta página se actualiza sola al terminar.
            </div>
        <?php elseif ($reporte === null): ?>
            <p class="auditoria-subtitle">Elija el rango de fechas de liquidación y presione Consultar.</p>
        <?php elseif (!$reporte['ok']): ?>
            <p class="modal-form-alert">⚠️ <?= htmlspecialchars($reporte['error']) ?></p>
        <?php elseif ($reporte['lineas'] === 0): ?>
            <p class="field-note">No hay liquidaciones confirmadas del <?= htmlspecialchars($reporte['desde']) ?> al <?= htmlspecialchars($reporte['hasta']) ?>.</p>
        <?php else: ?>
            <?php
            $t = $reporte['totales'];
            $meses = array_keys($reporte['porMesEspecialidad']);
            $matriz = [];
            foreach ($reporte['porMesEspecialidad'] as $mes => $porEsp) {
                foreach ($porEsp as $esp => $v) {
                    $matriz[$esp][$mes] = $v[4];
                }
            }
            uasort($matriz, static fn (array $a, array $b): int => array_sum($b) <=> array_sum($a));
            ?>
            <p class="field-note">
                <strong><?= $num((float)$reporte['lineas']) ?></strong> línea(s) del <?= htmlspecialchars($reporte['desde']) ?> al <?= htmlspecialchars($reporte['hasta']) ?>
                · EAPB <strong><?= $fmt($t[2]) ?></strong> · usuario <strong><?= $fmt($t[3]) ?></strong> · total <strong><?= $fmt($t[4]) ?></strong>.
            </p>
            <p>
                <a class="auditoria-btn-primary" href="<?= htmlspecialchars($urlDescarga('detalle')) ?>">⬇ Descargar detalle (CSV)</a>
                <a class="auditoria-btn-primary" href="<?= htmlspecialchars($urlDescarga('resumen')) ?>">⬇ Descargar resumen mensual (CSV)</a>
                <a class="auditoria-btn-primary" href="<?= htmlspecialchars($urlDescarga('especialistas')) ?>">⬇ Descargar especialistas (CSV)</a>
                <a class="auditoria-btn-primary" href="<?= htmlspecialchars($urlDescarga('cups')) ?>">⬇ Descargar por CUPS (CSV)</a>
            </p>
            <?php if ($reporte['sinEspecialidad'] > 0 || $reporte['sinProfesional'] > 0 || $reporte['tiposOtros'] !== []): ?>
                <p class="modal-form-alert">
                    ⚠️ Control de calidad:
                    <?= $num((float)$reporte['sinProfesional']) ?> línea(s) sin profesional,
                    <?= $num((float)$reporte['sinEspecialidad']) ?> sin especialidad<?php if ($reporte['tiposOtros'] !== []): ?>,
                    actividad "Otros" por tipo de servicio no clasificado:
                    <?= htmlspecialchars(implode('; ', array_map(static fn ($n, $c) => "$n ($c)", array_keys($reporte['tiposOtros']), $reporte['tiposOtros']))) ?><?php endif; ?>.
                </p>
            <?php endif; ?>

            <h3 class="auditoria-title" style="font-size:1.1em; margin-top:28px;">Control por actividad</h3>
            <table class="seguridad-table savid-dt-fit" id="sihosLiquidacionActividad">
                <thead><tr><th>Actividad</th><th>Producción médica</th><th>Líneas</th><th>Cantidad</th><th>Valor EAPB</th><th>Valor usuario</th><th>Valor total</th></tr></thead>
                <tbody>
                    <?php foreach ($reporte['porActividad'] as $actividad => $porProd): ?>
                        <?php foreach ($porProd as $prod => $v): ?>
                            <tr data-liq-filtro="<?= htmlspecialchars((string)json_encode(['actividad' => $actividad, 'prod' => $prod]), ENT_QUOTES) ?>"
                                data-liq-titulo="<?= htmlspecialchars("Líneas de $actividad (producción médica: $prod)", ENT_QUOTES) ?>" tabindex="0" style="cursor:pointer;" title="Ver las líneas">
                                <td><?= htmlspecialchars($actividad) ?></td>
                                <td><?= htmlspecialchars($prod) ?></td>
                                <td style="text-align:right;"><?= $num((float)$v[0]) ?></td>
                                <td style="text-align:right;"><?= $num($v[1]) ?></td>
                                <td style="text-align:right;"><?= $fmt($v[2]) ?></td>
                                <td style="text-align:right;"><?= $fmt($v[3]) ?></td>
                                <td style="text-align:right;"><?= $fmt($v[4]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="2" style="text-align:right;">Total</th>
                        <th style="text-align:right;"><?= $num((float)$t[0]) ?></th>
                        <th style="text-align:right;"><?= $num($t[1]) ?></th>
                        <th style="text-align:right;"><?= $fmt($t[2]) ?></th>
                        <th style="text-align:right;"><?= $fmt($t[3]) ?></th>
                        <th style="text-align:right;"><?= $fmt($t[4]) ?></th>
                    </tr>
                </tfoot>
            </table>

            <?php if (!empty($reporte['inferencia'])): ?>
                <h3 class="auditoria-title" style="font-size:1.1em; margin-top:28px;">Profesional real de las líneas administrativas (Admin)</h3>
                <p class="auditoria-hint">
                    Líneas médicas liquidadas con un usuario administrativo. El detalle trae el profesional inferido de la atención de la misma admisión
                    (columnas «Profesional inferido», «Método» y «Confianza»); el profesional original no se modifica. Haga clic en una fila para ver sus líneas.
                </p>
                <table class="seguridad-table savid-dt-fit" id="sihosLiquidacionInferencia">
                    <thead><tr><th>Confianza</th><th>Método</th><th>Líneas</th><th>Valor total</th></tr></thead>
                    <tbody>
                        <?php foreach ($reporte['inferencia'] as $confianza => $porMetodo): ?>
                            <?php foreach ($porMetodo as $metodo => $v): ?>
                                <tr data-liq-filtro="<?= htmlspecialchars((string)json_encode(['confianza' => $confianza, 'metodo' => $metodo]), ENT_QUOTES) ?>"
                                    data-liq-titulo="<?= htmlspecialchars("Líneas: $confianza — $metodo", ENT_QUOTES) ?>" tabindex="0" style="cursor:pointer;" title="Ver las líneas">
                                    <td><?= htmlspecialchars($confianza) ?></td>
                                    <td><?= htmlspecialchars($metodo) ?></td>
                                    <td style="text-align:right;"><?= $num((float)$v[0]) ?></td>
                                    <td style="text-align:right;"><?= $fmt($v[4]) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php if (!empty($reporte['facturaAnulada'])): ?>
                <?php
                $anuladasTot = [];
                foreach ($reporte['facturaAnulada'] as $a) {
                    $t = &$anuladasTot[$a['estado']];
                    $t ??= ['mes' => '', 'estado' => $a['estado'], 'liquidaciones' => 0, 'sinReemplazo' => 0, 'lineas' => 0, 'prod' => 0.0, 'total' => 0.0];
                    foreach (['liquidaciones', 'sinReemplazo', 'lineas', 'prod', 'total'] as $k) {
                        $t[$k] += $a[$k];
                    }
                    unset($t);
                }
                ?>
                <h3 class="auditoria-title" style="font-size:1.1em; margin-top:28px;">Liquidaciones con factura anulada</h3>
                <p class="auditoria-hint">
                    Liquidaciones vivas y confirmadas cuya factura fue anulada por una nota crédito que la reversa por completo. Siguen sumando en este reporte mientras no se anulen en SIHOS.
                    "Liquidación completa": todas sus facturas están anuladas. "Factura de la entidad anulada": lo vivo es solo la factura del paciente (copago o cuota), sin valor de la entidad; se puede anular.
                    "Otro caso (revisar)": sigue vigente una factura con valor de la entidad, o el contrato no factura de forma individual (la entidad se cobra después en un documento consolidado, p. ej. capitación); no se puede anular desde aquí, revísela antes.
                    "Sin reemplazo" son las liquidaciones que no tienen otra liquidación viva del mismo paciente y admisión: al anularlas esa producción desaparece. Haga clic en una fila para ver sus líneas.
                </p>
                <table class="seguridad-table savid-dt-fit" id="sihosLiquidacionFacturaAnulada">
                    <thead><tr><th>Mes de la liquidación</th><th>Estado</th><th>Liquidaciones</th><th title="Sin otra liquidación viva del mismo paciente y admisión">Sin reemplazo</th><th>Líneas</th><th>Valor producción médica</th><th>Valor total</th></tr></thead>
                    <tbody>
                        <?php foreach ([...array_values($anuladasTot), ...$reporte['facturaAnulada']] as $a): ?>
                            <tr data-liq-filtro="<?= htmlspecialchars((string)json_encode(array_filter(['anulada' => $a['estado'], 'mes' => $a['mes']])), ENT_QUOTES) ?>"
                                data-liq-titulo="<?= htmlspecialchars('Líneas · ' . $a['estado'] . ($a['mes'] !== '' ? ' · ' . $a['mes'] : ''), ENT_QUOTES) ?>" tabindex="0" style="cursor:pointer;" title="Ver las líneas">
                                <td><?= $a['mes'] !== '' ? htmlspecialchars($a['mes']) : '<strong>Todo el rango</strong>' ?></td>
                                <td><?= htmlspecialchars($a['estado']) ?></td>
                                <td style="text-align:right;"><?= $num((float)$a['liquidaciones']) ?></td>
                                <td style="text-align:right;"><?= $num((float)$a['sinReemplazo']) ?></td>
                                <td style="text-align:right;"><?= $num((float)$a['lineas']) ?></td>
                                <td style="text-align:right;"><?= $fmt((float)$a['prod']) ?></td>
                                <td style="text-align:right;"><?= $fmt((float)$a['total']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <h3 class="auditoria-title" style="font-size:1.1em; margin-top:28px;">Valor total de producción médica por especialidad y mes</h3>
            <table class="savid-datatable seguridad-table savid-dt-fit" id="sihosLiquidacionEspecialidad"
                   data-dt-order="[[<?= count($meses) + 1 ?>,&quot;desc&quot;]]"
                   data-dt-scroll-wrap-class="sihos-auditoria-glosa-scroll">
                <thead>
                    <tr>
                        <th>Especialidad</th>
                        <?php foreach ($meses as $mes): ?><th><?= htmlspecialchars($mes) ?></th><?php endforeach; ?>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($matriz as $esp => $porMes): ?>
                        <tr>
                            <td class="savid-dt-fit-text"><?= htmlspecialchars($esp) ?></td>
                            <?php foreach ($meses as $mes): ?>
                                <td<?= $celdaClic(['especialidad' => $esp, 'mes' => $mes, 'prod' => 'Sí'], "$esp · $mes · producción médica", (float)($porMes[$mes] ?? 0)) ?> data-order="<?= (float)($porMes[$mes] ?? 0) ?>"><?= $fmt((float)($porMes[$mes] ?? 0)) ?></td>
                            <?php endforeach; ?>
                            <td<?= $celdaClic(['especialidad' => $esp, 'prod' => 'Sí'], "$esp · producción médica", (float)array_sum($porMes)) ?> data-order="<?= array_sum($porMes) ?>"><strong><?= $fmt((float)array_sum($porMes)) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php $mesesRango = $reporte['mesesRango'] ?? []; ?>
            <h3 class="auditoria-title" style="font-size:1.1em; margin-top:28px;">Especialistas (<?= count($reporte['especialistas']) ?>)</h3>
            <p class="field-note">Todos los profesionales con líneas en el rango. "Producción médica" es su trabajo en consulta, interconsulta, procedimiento y cirugía; "otras actividades" es el resto (laboratorio, imágenes, estancia…). El CSV trae además cantidad y valor por cada actividad. Las columnas con el mes (AAAA-MM) son el valor de producción médica de cada mes. Haga clic en un profesional para ver todas sus líneas, o en un valor para ver solo las que lo forman.</p>
            <table class="savid-datatable seguridad-table savid-dt-fit" id="sihosLiquidacionEspecialistas"
                   data-dt-order="[[9,&quot;desc&quot;]]"
                   data-dt-scroll-wrap-class="sihos-auditoria-glosa-scroll">
                <thead>
                    <tr>
                        <th>Tipo doc.</th><th>Cédula</th><th>Profesional</th><th>Registro prof.</th><th>Especialidad</th><th>Activo SIHOS</th>
                        <th>Líneas</th><th>Valor producción médica</th><th>Valor otras actividades</th><th>Valor total</th><th>Valor institucional</th>
                        <th>Meses activos</th><th>Días activos</th><th>Primera fecha</th><th>Última fecha</th><th>Prom. mensual</th><th>Valor por día</th>
                        <?php foreach ($mesesRango as $m): ?><th title="Valor de producción médica del mes"><?= htmlspecialchars($m) ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reporte['especialistas'] as $e): ?>
                        <tr data-liq-filtro="<?= htmlspecialchars((string)json_encode(['cedula' => $e['cedula']]), ENT_QUOTES) ?>"
                            data-liq-titulo="<?= htmlspecialchars('Líneas de ' . $e['nombre'], ENT_QUOTES) ?>" tabindex="0" style="cursor:pointer;" title="Ver las líneas">
                            <td><?= htmlspecialchars($e['tipoDoc']) ?></td>
                            <td><?= htmlspecialchars($e['cedula']) ?></td>
                            <td class="savid-dt-fit-text" title="<?= htmlspecialchars($e['nombre']) ?>"><?= htmlspecialchars($e['nombre']) ?></td>
                            <td><?= htmlspecialchars($e['registro']) ?></td>
                            <td class="savid-dt-fit-text"><?= htmlspecialchars($e['especialidad']) ?></td>
                            <td><?= htmlspecialchars($e['activo']) ?></td>
                            <td<?= $celdaClic([], 'todas las líneas') ?>><?= $num((float)$e['lineas']) ?></td>
                            <?php foreach (['prodMedica' => [['prod' => 'Sí'], 'producción médica'], 'otras' => [['prod' => 'No'], 'otras actividades'],
                                'total' => [[], 'todas las líneas'], 'institucional' => [['institucional' => '1'], 'sala y materiales']] as $campo => [$filtroCelda, $tituloCelda]): ?>
                                <td<?= $celdaClic($filtroCelda, $tituloCelda, (float)$e[$campo]) ?> data-order="<?= (float)$e[$campo] ?>"><?= $fmt((float)$e[$campo]) ?></td>
                            <?php endforeach; ?>
                            <td style="text-align:right;"><?= (int)$e['mesesActivos'] ?></td>
                            <td style="text-align:right;"><?= (int)$e['diasActivos'] ?></td>
                            <td><?= htmlspecialchars($e['primera']) ?></td>
                            <td><?= htmlspecialchars($e['ultima']) ?></td>
                            <td style="text-align:right;" data-order="<?= (float)$e['promMensual'] ?>"><?= $fmt((float)$e['promMensual']) ?></td>
                            <td style="text-align:right;" data-order="<?= (float)$e['valorPorDia'] ?>"><?= $fmt((float)$e['valorPorDia']) ?></td>
                            <?php foreach ($mesesRango as $m): ?>
                                <td<?= $celdaClic(['mes' => $m, 'prod' => 'Sí'], "$m · producción médica", (float)($e['meses'][$m][0] ?? 0)) ?> data-order="<?= (float)($e['meses'][$m][0] ?? 0) ?>"><?= $fmt((float)($e['meses'][$m][0] ?? 0)) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <h3 class="auditoria-title" style="font-size:1.1em; margin-top:28px;">Por CUPS y actividad (<?= count($reporte['cups'] ?? []) ?>)</h3>
            <p class="field-note">Una fila por CUPS y nombre de la actividad. La cantidad se separa en producción médica y valor institucional (sala y materiales de cirugía) para que un mismo acto con varios componentes no infle el conteo; "total" suma todas las líneas. Los insumos y servicios sin CUPS se agrupan por su actividad. El valor unitario es valor ÷ cantidad en cada una de las entidades con más cantidad del rango (el resto en "Otras entidades"); en cirugías suma el de cada componente. Un asterisco indica que el valor no es único (pase el puntero para ver el rango); el CSV trae cantidad, mínimo y máximo. Haga clic en una fila para ver sus líneas, o en un valor para ver solo las que lo forman.</p>
            <table class="savid-datatable seguridad-table savid-dt-fit" id="sihosLiquidacionCups"
                   data-dt-order="[[9,&quot;desc&quot;]]"
                   data-dt-scroll-wrap-class="sihos-auditoria-glosa-scroll">
                <thead>
                    <tr>
                        <th>CUPS</th><th>Procedimiento</th><th>Actividad</th><th>Líneas</th>
                        <th>Cant. producción médica</th><th>Valor producción médica</th><th>Cant. institucional</th><th>Valor institucional</th>
                        <th>Cantidad total</th><th>Valor total</th>
                        <?php foreach ([...($reporte['cupsEntidades'] ?? []), 'Otras entidades'] as $nombreEnt): ?><th title="Valor unitario en <?= htmlspecialchars($nombreEnt, ENT_QUOTES) ?>">V. unit. <?= htmlspecialchars($nombreEnt) ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reporte['cups'] ?? [] as $c):
                        $baseCups = ['cups' => $c['cups'], 'procedimiento' => $c['procedimiento'], 'actividad' => $c['actividad']];
                        $tituloCups = ($c['cups'] !== '' ? $c['cups'] . ' · ' : '') . ($c['procedimiento'] !== '' ? $c['procedimiento'] : $c['actividad'] . ' sin CUPS');
                        ?>
                        <tr data-liq-filtro="<?= htmlspecialchars((string)json_encode($baseCups), ENT_QUOTES) ?>"
                            data-liq-titulo="<?= htmlspecialchars($tituloCups, ENT_QUOTES) ?>" tabindex="0" style="cursor:pointer;" title="Ver las líneas">
                            <td><?= htmlspecialchars($c['cups']) ?></td>
                            <td class="savid-dt-fit-text" title="<?= htmlspecialchars($c['procedimiento']) ?>"><?= htmlspecialchars($c['procedimiento'] !== '' ? $c['procedimiento'] : '(sin CUPS)') ?></td>
                            <td><?= htmlspecialchars($c['actividad']) ?></td>
                            <td<?= $celdaClic([], 'todas las líneas') ?>><?= $num((float)$c['lineas']) ?></td>
                            <td<?= $celdaClic(['prod' => 'Sí'], 'producción médica', (float)$c['cantMedica']) ?> data-order="<?= (float)$c['cantMedica'] ?>"><?= $num((float)$c['cantMedica']) ?></td>
                            <td<?= $celdaClic(['prod' => 'Sí'], 'producción médica', (float)$c['valMedica']) ?> data-order="<?= (float)$c['valMedica'] ?>"><?= $fmt((float)$c['valMedica']) ?></td>
                            <td<?= $celdaClic(['institucional' => '1'], 'sala y materiales', (float)$c['cantInst']) ?> data-order="<?= (float)$c['cantInst'] ?>"><?= $num((float)$c['cantInst']) ?></td>
                            <td<?= $celdaClic(['institucional' => '1'], 'sala y materiales', (float)$c['valInst']) ?> data-order="<?= (float)$c['valInst'] ?>"><?= $fmt((float)$c['valInst']) ?></td>
                            <td<?= $celdaClic([], 'todas las líneas', (float)$c['cantidad']) ?> data-order="<?= (float)$c['cantidad'] ?>"><?= $num((float)$c['cantidad']) ?></td>
                            <td<?= $celdaClic([], 'todas las líneas', (float)$c['total']) ?> data-order="<?= (float)$c['total'] ?>"><?= $fmt((float)$c['total']) ?></td>
                            <?php foreach ($c['entidades'] as $e):
                                $rango = $e['min'] !== null && round($e['min']) !== round($e['max']) ? 'Varía entre ' . $fmt((float)$e['min']) . ' y ' . $fmt((float)$e['max']) : ''; ?>
                                <td style="text-align:right;" data-order="<?= (float)$e['unitario'] ?>"<?= $rango !== '' ? ' title="' . htmlspecialchars($rango, ENT_QUOTES) . '"' : '' ?>><?= $e['cantidad'] > 0 ? $fmt((float)$e['unitario']) . ($rango !== '' ? '*' : '') : '' ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div id="sihosLiquidacionDetalleModal" class="modal hidden" data-empresa="<?= (int)$empresaId ?>" data-job="<?= htmlspecialchars((string)$tokenJob, ENT_QUOTES) ?>" data-corregir="<?= !empty($puedeCorregirProfesional) ? '1' : '0' ?>" data-anular="<?= !empty($puedeAnularLiquidacion) ? '1' : '0' ?>">
                <div class="modal-content" style="max-width:min(1500px, 96vw);">
                    <div class="modal-header-bar">
                        <span id="sihosLiquidacionDetalleTitulo">Detalle</span>
                        <span class="close-modal" id="sihosLiquidacionDetalleCerrar" role="button" tabindex="0" aria-label="Cerrar">&times;</span>
                    </div>
                    <div style="padding:12px 16px; overflow:auto;">
                        <p class="field-note">
                            Líneas del reporte generado (no se consulta SIHOS de nuevo).
                            <a id="sihosLiquidacionDetalleDescargar" href="#" class="auditoria-btn-primary" style="margin-left:8px;">📥 Descargar CSV de esta selección</a>
                            <a class="auditoria-btn-primary" style="margin-left:8px;" href="<?= htmlspecialchars($urlDescarga('detalle')) ?>">⬇ Descargar detalle completo (CSV)</a>
                        </p>
                        <p id="sihosLiquidacionDetalleEstado" class="modal-form-alert" aria-live="polite"></p>
                        <?php if (!empty($puedeAnularLiquidacion)): ?>
                            <div id="sihosLiquidacionBloqueAnular" style="display:none;">
                                <p class="field-note">
                                    Solo se pueden marcar las liquidaciones <strong>completas</strong> (todas sus facturas anuladas) y las de <strong>factura de la entidad anulada</strong> (queda viva solo la del paciente). Al anular se marca la liquidación como anulada en SIHOS
                                    (causa 2, con la fecha y hora de la nota); el estado anterior queda en la auditoría. Las demás, con otra factura vigente, no se pueden marcar. La columna «Otra liquidación viva» indica si queda una liquidación que reemplace a la que se anula.
                                    <button type="button" id="sihosLiquidacionMarcarVisibles" class="auditoria-btn-primary" style="margin-left:8px;">Marcar las visibles</button>
                                    <button type="button" id="sihosLiquidacionAnularBtn" class="auditoria-btn-primary" style="margin-left:8px;" disabled>🚫 Anular liquidaciones en SIHOS (<span id="sihosLiquidacionAnularN">0</span>)</button>
                                </p>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($puedeCorregirProfesional)): ?>
                            <div id="sihosLiquidacionBloqueCorregir">
                            <p class="field-note">
                                Marque las líneas con profesional inferido (confianza Alta o Media) y use el botón para corregir el profesional (<code>CodiMedi</code>) en SIHOS.
                                Solo cambia líneas de liquidaciones confirmadas que hoy no tienen profesional o lo tienen un usuario administrativo; el valor anterior queda en la auditoría.
                                <button type="button" id="sihosLiquidacionCorregirBtn" class="auditoria-btn-primary" style="margin-left:8px;" disabled>✔ Actualizar profesional en SIHOS (<span id="sihosLiquidacionCorregirN">0</span>)</button>
                            </p>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($puedeCorregirProfesional) || !empty($puedeAnularLiquidacion)): ?>
                            <div id="sihosLiquidacionCorregirResultado" class="field-note" aria-live="polite"></div>
                        <?php endif; ?>
                        <table id="sihosLiquidacionDetalleTabla" class="seguridad-table" style="width:100%;">
                            <thead>
                                <tr>
                                    <?php if (!empty($puedeCorregirProfesional) || !empty($puedeAnularLiquidacion)): ?><th title="Marcar para corregir o anular en SIHOS"></th><?php endif; ?>
                                    <?php foreach (SihosLiquidacionDetalleService::COLUMNAS_MODAL as $col): ?>
                                        <th><?= htmlspecialchars($col) ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <script src="/js/sihos-liquidacion-detalle.js?v=<?= (int)@filemtime(BASE_PATH . '/public/js/sihos-liquidacion-detalle.js') ?>"></script>

        <?php endif; ?>

    <?php endif; ?>

</div>

<script nonce="<?= CspNonceService::value() ?>">
// La vista se inserta en main.php ANTES de cargar app.js y jQuery: sin esperar
// a DOMContentLoaded, savidMostrarCargando aún no existe cuando corre este script.
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('sihosLiquidacionForm');
    if (form && typeof savidMostrarCargando === 'function') {
        form.addEventListener('submit', function () {
            savidMostrarCargando('Consultando liquidación…', true);
        });
    }
});

<?php if (!empty($trabajo)): ?>
document.addEventListener('DOMContentLoaded', function () {
    var url = '?url=sihos/liquidacionEstado&empresa_id=<?= (int)$empresaId ?>&job=<?= htmlspecialchars($trabajo['token'], ENT_QUOTES) ?>';
    var inicio = Date.now() - <?= (int)$trabajo['segundos'] ?> * 1000;
    var lineas = <?= (int)$trabajo['lineas'] ?>;
    var terminado = false;

    function mmss(seg) {
        var m = Math.floor(seg / 60), s = seg % 60;
        return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
    }
    function pintar() {
        // app.js cierra el overlay en el "pageshow" de toda carga de página (savidOcultarCargandoForzado):
        // si se cerró, se vuelve a abrir; el trabajo sigue en curso y la pantalla debe seguir bloqueada.
        var overlay = document.getElementById('savidCargandoOverlay');
        if (!overlay || !overlay.classList.contains('activo')) {
            savidMostrarCargando('Generando liquidación…', true);
        }
        var texto = document.querySelector('#savidCargandoOverlay .savid-cargando-texto');
        if (texto) {
            texto.textContent = 'Generando liquidación… ' + mmss(Math.floor((Date.now() - inicio) / 1000))
                + ' · ' + lineas.toLocaleString('es-CO') + ' líneas procesadas';
        }
    }
    function consultar() {
        fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (e) {
                if (e.estado === 'pendiente' || e.estado === 'ejecutando') {
                    lineas = e.lineas;
                    inicio = Date.now() - e.segundos * 1000;
                    setTimeout(consultar, 3000);
                } else {
                    terminado = true;
                    window.location.reload();
                }
            })
            .catch(function () { setTimeout(consultar, 5000); });
    }

    // Bloquea la pantalla (sin botón de cerrar) y cuenta los segundos en el navegador cada 1 s.
    if (typeof savidMostrarCargando === 'function') {
        pintar();
        window.addEventListener('pageshow', function () { setTimeout(pintar, 0); });
        setInterval(function () { if (!terminado) { pintar(); } }, 1000);
    }
    setTimeout(consultar, 2000);
});
<?php endif; ?>
</script>
