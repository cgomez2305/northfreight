<?php
declare(strict_types=1);

use Captacion\Clock;
use Captacion\Db;
use Captacion\Services\Csv;
use Captacion\Services\Export;
use Captacion\Services\LeadQuery;
use Captacion\Services\ProspectMail;
use Captacion\Services\Prospects;
use Captacion\Services\Xlsx;
use Captacion\Ui;
use CaptacionTests\Fx;
use CaptacionTests\Infra;
use CaptacionTests\Panel;
use CaptacionTests\T;

/**
 * Fase BB (2026-12-18, Carlos: «que el filtro pueda seleccionar 2 o 3 opciones y que la exportación sea en Excel o más formatos, organizada y con estilo»):
 * filtros de varias opciones (Leads, Tabla, Calendario, Cronología, Prospectos y segmentos de campañas) y exportaciones en Excel (.xlsx con formato y resumen),
 * CSV (igual que antes) y JSON en Leads, Tabla, selección, Dashboard, Prospectos, Actividad y Reportes.
 */
return static function (array $ctx): void {
    T::reset(true);
    Fx::noSmtp();
    Clock::travel(0);
    $work = $ctx['work'];

    // ------------------------------------------------------------------ Filtros de varias opciones: lectura, SQL y etiquetas
    $f = LeadQuery::filters(['t' => 'hot,warm,xx', 'st' => ['new', 'contacted'], 'us' => 'tx,fl', 'eq' => 'dry-van,reefer', 'pf' => 'owner_operator']);
    T::eq([$f['t'], $f['st'], $f['us'], $f['eq'], $f['pf']], ['hot,warm', 'new,contacted', 'TX,FL', 'dry-van,reefer', 'owner_operator'], 'filtros: «a,b» o t[]=… se leen como lista; los valores inválidos se descartan');
    T::eq(LeadQuery::filters(['t' => 'hot,hot'])['t'], 'hot', '  sin repetidos');
    T::ok(!isset(LeadQuery::filters(['t' => 'nada,otro'])['t']), '  si no queda ninguno válido, el filtro no se aplica');
    [$w, $p] = LeadQuery::where($f);
    T::ok(str_contains($w, 'l.temperature IN (?,?)') && str_contains($w, 'l.stage IN (?,?)') && str_contains($w, 'l.state IN (?,?)') && in_array('hot', $p, true) && in_array('FL', $p, true), '  SQL con IN para cada lista');
    T::ok(str_contains($w, '(l.equipment_types LIKE ? OR l.equipment_types LIKE ?)'), '  equipo: cualquiera de los elegidos (OR)');
    [$w1] = LeadQuery::where(LeadQuery::filters(['t' => 'hot']));
    T::ok(str_contains($w1, 'l.temperature = ?'), '  con un solo valor sigue siendo «= ?»');

    $a = Fx::lead(['temperature' => 'hot', 'state' => 'TX', 'equipment_types' => ['reefer']]);
    $b = Fx::lead(['temperature' => 'warm', 'state' => 'FL', 'equipment_types' => ['dry-van']]);
    $c = Fx::lead(['temperature' => 'cold', 'state' => 'CA', 'equipment_types' => ['flatbed']]);
    $ids = static fn(array $in): array => array_map('intval', array_column(LeadQuery::exportRows(LeadQuery::filters($in)), 'id'));
    $got = $ids(['t' => 'hot,warm']);
    sort($got);
    T::eq($got, [$a, $b], 'Caliente + Tibio: trae los dos y no el frío');
    $got = $ids(['us' => 'TX,CA', 'eq' => 'reefer,flatbed']);
    sort($got);
    T::eq($got, [$a, $c], 'Estado (TX o CA) Y equipo (reefer o flatbed)');
    $d = LeadQuery::describe(LeadQuery::filters(['t' => 'hot,warm', 'us' => 'TX,FL', 'rs' => 'none']));
    T::eq($d, [['Temperatura', 'Caliente, Tibio'], ['Estado', 'TX, FL'], ['Responsable', 'Sin asignar']], 'describe(): los filtros en palabras para el resumen de la exportación');

    // Prospectos: estado y flota con varias opciones
    $pf = Prospects::filters(['us' => ['TX', 'fl', 'ZZ'], 'fl' => '1,6+,9']);
    T::eq([$pf['us'], $pf['fl']], ['TX,FL', '1,6+'], 'prospectos: estado y flota aceptan varias opciones');
    [$pw, $pp] = Prospects::whereFor($pf + ['tab' => 'to_call'], Clock::time());
    T::ok(str_contains($pw, 'p.state IN (?,?)') && str_contains($pw, '(p.fleet_size = 1 OR p.fleet_size >= 6)') && in_array('FL', $pp, true), '  SQL: IN para estados y OR entre tramos de flota');
    $seg = ProspectMail::segment(['us' => ['TX', 'FL'], 'fl' => ['1', '2-5']]);
    T::ok($seg['us'] === 'TX,FL' && $seg['fl'] === '1,2-5' && str_contains(ProspectMail::segmentLabel($seg), 'Flota: 1 unidad, 2 a 5') && str_contains(ProspectMail::segmentLabel($seg), 'Estados: TX, FL'), '  segmento de campaña con varios estados y flotas, y su etiqueta');

    // Ui::multi: casillas con su resumen; funciona sin JS (t[]=…)
    $h = Ui::multi('t', 'Temperatura', ['hot' => 'Caliente', 'warm' => 'Tibio', 'cold' => 'Frío'], ['hot', 'warm', 'cold'], 'Todas', ['hot' => 3]);
    T::ok(str_contains($h, 'name="t[]" value="hot" checked') && str_contains($h, 'Caliente y 2 más') && str_contains($h, '<small>3</small>') && str_contains($h, 'class="ms is-on"'), 'Ui::multi: casillas marcadas, resumen «X y N más», conteos');
    T::ok(str_contains(Ui::multi('t', 'Temperatura', ['hot' => 'Caliente', 'warm' => 'Tibio'], ['hot', 'warm']), '>Caliente, Tibio<') && str_contains(Ui::multi('t', 'T', ['hot' => 'C'], []), '>Todas<'), '  con dos muestra los dos nombres; sin ninguna, «Todas»');

    // ------------------------------------------------------------------ Export: tipos, CSV idéntico, JSON y Excel
    $ty = Export::types(['ID', 'Recibido (ET)', 'USDOT', 'Teléfono', 'Camiones', '% del total', 'Temperatura', 'Nombre', 'Día'], [[1, '2026-11-20 10:30', '0123456', '+13055550100', '3', 12.5, 'Caliente', 'Ana', '2026-11-20'], [2, '', '7654321', '', 4, 7, 'Tibio', 'Bo', '2026-11-21']]);
    T::eq($ty, ['id', 'datetime', 'text', 'text', 'int', 'pct', 'temp', 'text', 'date'], 'tipos: id, fecha y hora, identificadores y teléfonos como texto, enteros, %, temperatura, texto y fecha');
    T::eq(Export::types(['Código postal', 'X'], [['01234', '007']]), ['text', 'text'], '  los ceros a la izquierda se conservan como texto');
    T::eq(Xlsx::serial('2026-01-01'), 46023.0, 'fecha de Excel: 2026-01-01 = 46023');
    T::eq(Xlsx::serial('1900-03-01 12:00'), 61.5, '  con hora');
    T::ok(Xlsx::serial('2026-02-30') === null && Xlsx::serial('mañana') === null, '  fechas inválidas: texto');

    $rows = LeadQuery::exportRows(null);
    $t = Csv::leadsTable($rows);
    $legacy = "\xEF\xBB\xBF" . Csv::line($t['header']);
    foreach ($t['rows'] as $r) {
        $legacy .= Csv::line($r);
    }
    $csv = Export::file('csv', 'x', [['name' => 'Leads', 'header' => $t['header'], 'rows' => $t['rows']]], ['title' => 'Leads']);
    T::ok($csv['body'] === Csv::leads($rows) && $csv['body'] === $legacy && $csv['name'] === 'x.csv' && str_starts_with($csv['mime'], 'text/csv'), 'CSV: byte a byte igual que antes (BOM, comas, protección de fórmulas)');
    T::ok(str_contains(Csv::leads($rows), 'Dry van'), '  el equipo sale con su nombre (Dry van), no con el código');
    T::eq(Export::fmt('xlsx') . Export::fmt('json') . Export::fmt(null) . Export::fmt('exe'), 'xlsxjsoncsvcsv', 'formato: xlsx o json; sin él o desconocido, CSV (enlaces anteriores)');

    $j = Export::file('json', 'x', [['name' => 'Leads', 'header' => $t['header'], 'rows' => $t['rows']]], ['title' => 'Leads', 'filters' => [['Temperatura', 'Caliente']]]);
    $doc = json_decode($j['body'], true);
    T::ok(is_array($doc) && $doc['count'] === count($rows) && $doc['filters']['Temperatura'] === 'Caliente' && is_int($doc['rows'][0]['ID']) && is_array($doc['rows'][0]['Equipo']) && str_starts_with($j['mime'], 'application/json'), 'JSON: filtros, conteo, un objeto por fila, números como números y listas como listas');

    Db::run('UPDATE leads SET first_name = ? WHERE id = ?', ['=HYPERLINK("http://x")', $a]);
    $rows = LeadQuery::exportRows(null);
    $t = Csv::leadsTable($rows);
    $x = Export::file('xlsx', 'leads-prueba', [['name' => 'Leads', 'header' => $t['header'], 'rows' => $t['rows']]], ['title' => 'Leads', 'filters' => [['Temperatura', 'Caliente, Tibio']], 'group' => ['Temperatura', 'Etapa']]);
    T::ok($x['name'] === 'leads-prueba.xlsx' && str_contains($x['mime'], 'spreadsheetml') && str_starts_with($x['body'], "PK\x03\x04"), 'Excel: nombre, tipo MIME y ZIP');
    $file = "$work/bb56.xlsx";
    file_put_contents($file, $x['body']);
    $zip = new \ZipArchive();
    T::ok($zip->open($file, \ZipArchive::CHECKCONS) === true, '  el ZIP es consistente (CRC y tamaños)');
    $parts = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $parts[] = $zip->getNameIndex($i);
    }
    T::ok(!array_diff(['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/styles.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml', 'docProps/core.xml'], $parts), '  partes de Office Open XML: libro, estilos, hoja de datos y hoja de resumen');
    $ok = true;
    foreach ($parts as $pn) {
        $ok = $ok && @simplexml_load_string((string) $zip->getFromName($pn)) !== false;
    }
    T::ok($ok, '  todas las partes son XML bien formado');
    $wb = (string) $zip->getFromName('xl/workbook.xml');
    T::ok(str_contains($wb, 'name="Leads"') && str_contains($wb, 'name="Resumen"') && str_contains($wb, '_xlnm._FilterDatabase'), '  hojas «Leads» y «Resumen», con filtro automático definido');
    $s1 = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    T::ok(str_contains($s1, 'state="frozen"') && str_contains($s1, '<autoFilter ref="A4:') && str_contains($s1, 'MOD(ROW(),2)') && str_contains($s1, 'fitToWidth="1"'), '  encabezado fijo, filtro, bandas alternas y ajuste a una página de ancho al imprimir');
    T::ok(str_contains($s1, 'Leads · NorthStar Captación') && str_contains($s1, 'Filtros: Temperatura: Caliente, Tibio'), '  título y contexto (fecha, filas y filtros) encima de la tabla');
    T::ok(str_contains($s1, '=HYPERLINK') && !str_contains($s1, '<f>'), '  una celda que empieza por «=» va como texto, nunca como fórmula');
    T::ok(preg_match('#<c r="A5" s="15"><v>\d+</v></c>#', $s1) === 1 && preg_match('#<c r="B5" s="9"><v>\d+(\.\d+)?</v></c>#', $s1) === 1, '  ID como número y la fecha de llegada como fecha real de Excel');
    $s2 = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
    T::ok(str_contains($s2, 'Por temperatura') && str_contains($s2, 'Por etapa') && str_contains($s2, '% del total') && str_contains($s2, 'Filtros aplicados'), '  el resumen trae filtros y conteos con porcentaje por temperatura y etapa');
    $zip->close();
    $py = trim((string) shell_exec('command -v python3 2>/dev/null'));
    if ($py !== '' && trim((string) shell_exec($py . ' -c "import openpyxl" 2>&1')) === '') {
        $out = trim((string) shell_exec($py . ' -I -c ' . escapeshellarg('import sys,openpyxl; wb=openpyxl.load_workbook(sys.argv[1]); ws=wb["Leads"]; print(ws.freeze_panes, ws.auto_filter.ref.split(":")[0], type(ws["A5"].value).__name__, type(ws["B5"].value).__name__, wb.sheetnames[-1])') . ' ' . escapeshellarg($file) . ' 2>&1'));
        T::eq($out, 'A5 A4 int datetime Resumen', '  openpyxl lo abre: panel fijo, filtro, enteros y fechas reales');
    }
    $multi = Xlsx::build([['name' => 'A/B:C*?', 'header' => ['x'], 'rows' => [['1']]], ['name' => 'A B C', 'header' => ['x'], 'rows' => []]]);
    file_put_contents("$work/bb56b.xlsx", $multi);
    $zip->open("$work/bb56b.xlsx");
    $wb2 = (string) $zip->getFromName('xl/workbook.xml');
    $zip->close();
    T::ok(str_contains($wb2, 'name="A B C"') && str_contains($wb2, 'name="A B C 2"'), 'nombres de hoja: sin caracteres prohibidos y sin repetirse');

    // ------------------------------------------------------------------ HTTP: menús de formato y descargas
    $admin = Panel::user('admin');
    $s = Panel::start($ctx, 'panel-bb56');
    T::ok($s->login($admin['email']), 'login del administrador');
    $list = $s->get('/leads')['body'];
    T::ok(str_contains($list, 'name="fmt" value="xlsx"') && str_contains($list, 'name="fmt" value="json"') && str_contains($list, 'Excel (.xlsx)'), 'Leads: el menú «Más» ofrece Excel, CSV y JSON');
    T::ok(str_contains($list, 'formaction="/leads/bulk?fmt=xlsx"'), '  la barra de selección exporta en Excel, CSV o JSON');
    T::ok(str_contains($list, 'name="pf[]"') && str_contains($list, 'data-ms'), '  el panel Filtros tiene casillas de varias opciones');
    $tabla = $s->get('/tabla?t=hot,warm')['body'];
    T::ok(str_contains($tabla, 'formaction="/tabla/export?fmt=xlsx"') && preg_match_all('#class="ptab is-on ptab--(hot|warm)"#', $tabla) === 2 && str_contains($tabla, 'name="t[]" value="hot" checked'), 'Tabla: exportar selección por formato; las pestañas marcan Caliente y Tibio y el panel trae las dos casillas');
    $csrf = $s->csrfOf($list);
    $r = $s->post('/leads/export', ['_csrf' => $csrf, 'scope' => 'filters', 'qs' => 't=hot,warm', 'fmt' => 'xlsx']);
    T::ok($r['status'] === 200 && str_contains(Infra::header($r, 'content-type'), 'spreadsheetml') && preg_match('#filename="leads-filtro-\d{8}-\d{6}\.xlsx"#', Infra::header($r, 'content-disposition')) === 1 && str_starts_with($r['body'], 'PK'), 'POST /leads/export fmt=xlsx: descarga un .xlsx');
    $log = Db::one("SELECT changes FROM activity_log WHERE action = 'leads_export' ORDER BY id DESC LIMIT 1");
    T::ok($log !== null && str_contains((string) $log['changes'], '"fmt":"xlsx"'), '  la actividad anota el formato');
    $r = $s->post('/leads/export', ['_csrf' => $csrf, 'scope' => 'filters', 'qs' => 't=hot,warm']);
    T::ok($r['status'] === 200 && str_contains(Infra::header($r, 'content-type'), 'text/csv') && str_starts_with($r['body'], "\xEF\xBB\xBFID,") && substr_count(trim($r['body']), "\n") === 2, '  sin formato: CSV como siempre, con los 2 leads (caliente y tibio)');
    $r = $s->post('/tabla/export?fmt=json', ['_csrf' => $csrf, 'do' => 'export', 'ids' => [(string) $b], 'qs' => '']);
    $jd = json_decode($r['body'], true);
    T::ok($r['status'] === 200 && is_array($jd) && $jd['count'] === 1 && ($jd['filters']['Selección'] ?? '') !== '', 'Tabla: la selección en JSON (fmt por la URL del botón)');
    $r = $s->post('/leads/bulk?fmt=xlsx', ['_csrf' => $csrf, 'do' => 'export', 'ids' => [(string) $a, (string) $c]]);
    T::ok($r['status'] === 200 && str_ends_with(Infra::header($r, 'content-disposition'), '.xlsx"'), 'Lista: la selección masiva en Excel');
    $dash = $s->get('/')['body'];
    T::ok(str_contains($dash, 'aria-controls="dash-exp"') && str_contains($dash, 'value="xlsx"'), 'Dashboard: botón «Exportar» con formatos');
    $rep = $s->get('/reportes')['body'];
    T::ok(str_contains($rep, 'aria-controls="rx-todo"') && str_contains($rep, 'aria-controls="rx-embudo"'), 'Reportes: reporte completo y descarga por tabla');
    $r = $s->post('/reportes/export', ['_csrf' => $csrf, 'table' => 'todo', 'fmt' => 'xlsx']);
    file_put_contents("$work/bb56r.xlsx", $r['body']);
    $zip->open("$work/bb56r.xlsx");
    $wbr = (string) $zip->getFromName('xl/workbook.xml');
    $zip->close();
    T::ok($r['status'] === 200 && str_contains($wbr, 'name="Embudo"') && str_contains($wbr, 'name="Canales y costos"') && str_contains($wbr, 'name="Por responsable"') && str_contains($wbr, 'name="Resumen"'), '  el reporte completo trae una hoja por tabla y el resumen');
    $r = $s->post('/reportes/export', ['_csrf' => $csrf, 'table' => 'todo', 'fmt' => 'csv']);
    T::eq($r['status'], 303, '  el reporte completo no existe en CSV (varias tablas): vuelve con aviso');
    $r = $s->post('/reportes/export', ['_csrf' => $csrf, 'table' => 'embudo']);
    T::ok($r['status'] === 200 && str_contains(Infra::header($r, 'content-disposition'), 'reporte-embudo-') && str_ends_with(Infra::header($r, 'content-disposition'), '.csv"'), '  una tabla sin formato: CSV con el mismo nombre de siempre');
    Db::insert('prospects_fmcsa', ['usdot' => '9900001', 'legal_name' => 'BB CARRIER LLC', 'state' => 'TX', 'city' => 'DALLAS', 'phone' => '+14695560001', 'authority_granted_at' => '2026-06-01', 'fleet_size' => 1, 'status' => 'to_call', 'attempts' => 0, 'listed_on' => '2026-11-20', 'created_at' => Clock::now(), 'updated_at' => Clock::now()]);
    $pl = $s->get('/prospectos?tab=to_call&us=TX,FL&fl=1,6%2B')['body'];
    T::ok(str_contains($pl, '9900001') && str_contains($pl, 'Estados: TX, FL') && str_contains($pl, 'Flota: 1 unidad, 6 o más') && str_contains($pl, 'aria-controls="p-exp"'), 'Prospectos: filtra por dos estados y dos tramos, con sus chips y el menú de exportar');
    $r = $s->post('/prospectos/export', ['_csrf' => $csrf, 'qs' => 'tab=to_call&us=TX,FL', 'fmt' => 'xlsx']);
    T::ok($r['status'] === 200 && str_contains(Infra::header($r, 'content-type'), 'spreadsheetml'), '  y la lista se exporta en Excel');

    // el lector nunca ve exportaciones
    $viewer = Panel::user('viewer');
    $v = Panel::start($ctx, 'panel-bb56v');
    if ($v->login($viewer['email'])) {
        $r = $v->post('/leads/export', ['_csrf' => $v->csrf, 'scope' => 'filters', 'fmt' => 'xlsx']);
        T::ok($r['status'] !== 200 || !str_starts_with($r['body'], 'PK'), 'lector: no puede exportar en ningún formato');
    }
};
