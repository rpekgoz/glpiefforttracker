<?php
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

include("../../../inc/includes.php");
Session::checkLoginUser();
global $DB;

$entity_id = $_GET['entity_id'] ?? 0;
$filters        = $_SESSION['efforttracker_filters'][$entity_id] ?? [];
$period         = $filters['period'] ?? 'all';
$date_start     = $filters['date_start'] ?? date('Y-m-01');
$date_end       = $filters['date_end'] ?? date('Y-m-t');
$filter_user_id = $filters['filter_user_id'] ?? 0;
$filter_cat_id  = $filters['filter_cat_id'] ?? 0;
$filter_ent_id  = $filters['filter_ent_id'] ?? 0;
$lang           = $filters['pdf_lang'] ?? 'tr';

// Labels
$labels = [
    'tr' => [
        'title'          => 'Efor Analiz Raporu',
        'col_company'    => 'Şirket',
        'col_date'       => 'Tarih',
        'col_requester'  => 'Talep Eden',
        'col_technician' => 'Teknisyen',
        'col_ticket_id'  => 'Bilet ID',
        'col_ticket'     => 'Bilet Konusu',
        'col_cat'        => 'Kategori',
        'col_role'       => 'Rol',
        'col_hours'      => 'Saat',
        'col_minutes'    => 'Dakika',
        'col_duration'   => 'Süre',
        'role_main'      => 'Ana',
        'role_sup'       => 'Yardımcı',
        'total'          => 'Toplam',
    ],
    'en' => [
        'title'          => 'Effort Analysis Report',
        'col_company'    => 'Company',
        'col_date'       => 'Date',
        'col_requester'  => 'Requester',
        'col_technician' => 'Technician',
        'col_ticket_id'  => 'Ticket ID',
        'col_ticket'     => 'Ticket Subject',
        'col_cat'        => 'Category',
        'col_role'       => 'Role',
        'col_hours'      => 'Hours',
        'col_minutes'    => 'Minutes',
        'col_duration'   => 'Duration',
        'role_main'      => 'Main',
        'role_sup'       => 'Assistant',
        'total'          => 'Total',
    ]
];
if (!isset($labels[$lang])) $lang = 'tr';
$L = $labels[$lang];

// Fetch Entity
$entity = new Entity();
if (!$entity->getFromDB($entity_id)) die('Invalid entity');

$is_root    = ($entity_id == 0);
$entity_ids = array_values(getSonsOf('glpi_entities', $entity_id));
if (!in_array($entity_id, $entity_ids)) $entity_ids[] = $entity_id;
$is_multi   = (count($entity_ids) > 1);

if ($filter_ent_id > 0 && in_array($filter_ent_id, $entity_ids)) {
    $sons = array_values(getSonsOf('glpi_entities', $filter_ent_id));
    if (!in_array($filter_ent_id, $sons)) $sons[] = $filter_ent_id;
    $entity_ids = $sons;
    $is_multi   = (count($entity_ids) > 1);
}

// Build WHERE
$where = ['t.entities_id' => $entity_ids];
if ($period == 'month') {
    $where['e.date_creation'] = ['>=', date('Y-m-01 00:00:00')];
} elseif ($period == 'prev_month') {
    $where['e.date_creation'] = [
        '>=' => date('Y-m-01 00:00:00', strtotime('first day of last month')),
        '<=' => date('Y-m-t 23:59:59', strtotime('last day of last month'))
    ];
} elseif ($period == 'custom') {
    $where['e.date_creation'] = [
        '>=' => $date_start . ' 00:00:00',
        '<=' => $date_end . ' 23:59:59'
    ];
}
if ($filter_user_id > 0) $where['e.users_id'] = $filter_user_id;
if ($filter_cat_id  > 0) $where['t.itilcategories_id'] = $filter_cat_id;

// Fetch data
$iterator = $DB->request([
    'SELECT' => [
        new QueryExpression('SUM(e.duration_hours) AS duration_hours'),
        new QueryExpression('MAX(e.date_creation) AS date_creation'),
        'e.is_main_user',
        'e.users_id',
        'u.name AS user_name',
        'u.realname AS user_realname',
        'u.firstname AS user_firstname',
        't.id AS ticket_id',
        't.name AS ticket_name',
        'c.completename AS category_name',
        'ent.name AS entity_name'
    ],
    'FROM'      => 'glpi_plugin_efforttracker_efforts AS e',
    'LEFT JOIN' => [
        'glpi_users AS u'          => ['ON' => ['u'   => 'id', 'e' => 'users_id']],
        'glpi_tickets AS t'        => ['ON' => ['t'   => 'id', 'e' => 'tickets_id']],
        'glpi_itilcategories AS c' => ['ON' => ['c'   => 'id', 't' => 'itilcategories_id']],
        'glpi_entities AS ent'     => ['ON' => ['ent' => 'id', 't' => 'entities_id']]
    ],
    'WHERE' => $where,
    'GROUPBY' => [
        't.id', 
        'e.users_id', 
        'e.is_main_user', 
        'u.name', 
        'u.realname', 
        'u.firstname', 
        't.name', 
        'c.completename', 
        'ent.name'
    ],
    'ORDER' => 'date_creation ASC'
]);

$entries = [];
$total_dur = 0.0;
$ticket_ids_list = [];
foreach ($iterator as $row) {
    $entries[] = $row;
    $total_dur += (float)$row['duration_hours'];
    $ticket_ids_list[] = $row['ticket_id'];
}

// Requester map
$requester_map = [];
if (!empty($ticket_ids_list)) {
    $req_iter = $DB->request([
        'SELECT'    => ['tu.tickets_id', 'tu.users_id', 'tu.alternative_email', 'u2.name', 'u2.realname', 'u2.firstname'],
        'FROM'      => 'glpi_tickets_users AS tu',
        'LEFT JOIN' => ['glpi_users AS u2' => ['ON' => ['u2' => 'id', 'tu' => 'users_id']]],
        'WHERE'     => ['tu.tickets_id' => array_unique($ticket_ids_list), 'tu.type' => 1],
    ]);
    foreach ($req_iter as $r) {
        $tid = $r['tickets_id'];
        if (!isset($requester_map[$tid])) {
            $name = formatUserName(0, $r['name'], $r['realname'], $r['firstname']);
            if (empty(trim($name)) && !empty($r['alternative_email'])) {
                $name = $r['alternative_email'];
            }
            $requester_map[$tid] = $name ?: '-';
        }
    }
}

// Load PhpSpreadsheet
require_once(GLPI_ROOT . '/vendor/autoload.php');

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle($is_root ? 'Tum Sirketler' : $entity->fields['name']);

// ---- HEADER ROW ----
$headers = [];
if ($is_multi)  $headers[] = $L['col_company'];
$headers[] = $L['col_date'];
$headers[] = $L['col_requester'];
$headers[] = $L['col_technician'];
$headers[] = $L['Ticket ID'] ?? 'Bilet ID';
$headers[] = $L['col_ticket'];
$headers[] = $L['col_cat'];
$headers[] = $L['col_role'];
$headers[] = $L['col_hours'];
$headers[] = $L['col_minutes'];
$headers[] = $L['col_duration'];

$col = 1;
foreach ($headers as $header) {
    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
    $sheet->setCellValue($colLetter . '1', $header);
    $col++;
}

// Style header
$lastHeaderCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
$headerRange = 'A1:' . $lastHeaderCol . '1';
$sheet->getStyle($headerRange)->applyFromArray([
    'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2C3E50']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'AAAAAA']]]
]);
$sheet->getRowDimension(1)->setRowHeight(20);

// ---- DATA ROWS ----
$rowNum = 2;
foreach ($entries as $row) {
    $dur     = (float)$row['duration_hours'];
    $minutes = (int)(($dur - floor($dur)) * 60);
    $hours   = (int)floor($dur);

    $tech_name  = formatUserName(0, $row['user_name'], $row['user_realname'], $row['user_firstname']);
    $req_name   = $requester_map[$row['ticket_id']] ?? '-';
    $role_label = $row['is_main_user'] ? $L['role_main'] : $L['role_sup'];
    $date_str   = date('d-m-Y H:i', strtotime($row['date_creation']));
    $dur_str    = $hours . 's ' . ($minutes > 0 ? $minutes . 'dk' : '');

    $rowData = [];
    if ($is_multi)    $rowData[] = $row['entity_name'] ?? '-';
    $rowData[] = $date_str;
    $rowData[] = $req_name;
    $rowData[] = $tech_name;
    $rowData[] = $row['ticket_id'];
    $rowData[] = strip_tags($row['ticket_name']);
    $rowData[] = $row['category_name'] ?: '-';
    $rowData[] = $role_label;
    $rowData[] = $hours;
    $rowData[] = $minutes;
    $rowData[] = trim($dur_str);

    $col = 1;
    foreach ($rowData as $val) {
        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
        $sheet->setCellValue($colLetter . $rowNum, $val);
        $col++;
    }

    // Alternating row color
    $bg = ($rowNum % 2 == 0) ? 'EBF5FB' : 'FFFFFF';
    $sheet->getStyle('A'.$rowNum.':'.$lastHeaderCol.$rowNum)->applyFromArray([
        'fill'    => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]]
    ]);

    $rowNum++;
}

// ---- TOTAL ROW ----
$totalMins     = (int)(($total_dur - floor($total_dur)) * 60);
$totalHours    = (int)floor($total_dur);
$totalDurStr   = $totalHours . 's ' . ($totalMins > 0 ? $totalMins . 'dk' : '');
$totalCols     = count($headers);
$labelColIdx   = $totalCols - 2; // hours col index
$durationColIdx = $totalCols;

// Write label spanning remaining cols
$mergeEnd = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($totalCols - 3);
$hoursCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($totalCols - 2);
$minsCol  = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($totalCols - 1);
$durCol   = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($totalCols);

$sheet->setCellValue('A' . $rowNum, $L['total']);
$sheet->mergeCells('A'.$rowNum.':'.$mergeEnd.$rowNum);
$sheet->setCellValue($hoursCol . $rowNum, $totalHours);
$sheet->setCellValue($minsCol . $rowNum, $totalMins);
$sheet->setCellValue($durCol . $rowNum, trim($totalDurStr));

$sheet->getStyle('A'.$rowNum.':'.$durCol.$rowNum)->applyFromArray([
    'font'      => ['bold' => true],
    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D5E8D4']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '888888']]]
]);

// Auto-size columns
foreach (range(1, count($headers)) as $colIdx) {
    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
    $sheet->getColumnDimension($colLetter)->setAutoSize(true);
}

// Output
if (ob_get_contents()) ob_end_clean();

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
$fname = 'EforAnalizi_'.$entity_id.'_'.date('YmdHis').'_'.strtoupper($lang).'.xlsx';
header('Content-Disposition: attachment; filename="'.$fname.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
