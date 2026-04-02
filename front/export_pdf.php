<?php
include("../../../inc/includes.php");
Session::checkLoginUser();
global $DB;

$entity_id = $_GET['entity_id'] ?? 0;
$filters = $_SESSION['efforttracker_filters'][$entity_id] ?? [];
$period         = $filters['period'] ?? 'all';
$date_start     = $filters['date_start'] ?? date('Y-m-01');
$date_end       = $filters['date_end'] ?? date('Y-m-t');
$filter_user_id = $filters['filter_user_id'] ?? 0;
$filter_cat_id  = $filters['filter_cat_id'] ?? 0;
$filter_ent_id  = $filters['filter_ent_id'] ?? 0;
$lang           = $filters['pdf_lang'] ?? 'tr';

// Language Dictionary
$t = [
    'tr' => [
        'title'         => 'EFOR ANALİZ RAPORU',
        'company'       => 'Şirket: ',
        'unauth'        => 'Yetkisiz veya geçersiz Şirket (Entity) ID',
        'all_time'      => 'Tüm Zamanlar',
        'this_month'    => 'Bu Ay',
        'prev_month'    => 'Geçen Ay',
        'between'       => ' İle ',
        'between_to'    => ' Arası',
        'tech'          => 'Teknisyen: ',
        'cat'           => 'Kategori: ',
        'total'         => 'Filtrelenmiş Toplam Efor: ',
        'chart_title'   => '1. İstatistiksel Bar Grafikleri (Teknisyen / Kategori)',
        'chart_user'    => 'Teknisyen (Kullanıcı) Dağılımı',
        'chart_cat'     => 'Kategori Dağılımı',
        'no_data_chart' => 'Bu filtrelere uygun hiç kayıt bulunamadığı için grafik üretilmedi.',
        'table_title'   => '2. Detaylı Efor Tablosu',
        'col_date'      => 'Tarih',
        'col_company'   => 'Şirket',
        'col_requester' => 'Talep Eden',
        'col_user'      => 'Teknisyen',
        'col_ticket'    => 'Bilet Konusu',
        'col_cat'       => 'Kategori',
        'col_role'      => 'Rol',
        'col_duration'  => 'Süre',
        'role_main'     => 'Ana',
        'role_sup'      => 'Yrd.',
        'overall_total' => 'Toplam Gerçekleşen Süre :'
    ],
    'en' => [
        'title'         => 'EFFORT ANALYSIS REPORT',
        'company'       => 'Company: ',
        'unauth'        => 'Unauthorized or invalid Entity ID',
        'all_time'      => 'All Time',
        'this_month'    => 'This Month',
        'prev_month'    => 'Previous Month',
        'between'       => ' to ',
        'between_to'    => '',
        'tech'          => 'Technician: ',
        'cat'           => 'Category: ',
        'total'         => 'Filtered Total Effort: ',
        'chart_title'   => '1. Statistical Bar Charts (Technician / Category)',
        'chart_user'    => 'Technician Distribution',
        'chart_cat'     => 'Category Distribution',
        'no_data_chart' => 'No records found matching filters, charts omitted.',
        'table_title'   => '2. Detailed Effort Table',
        'col_date'      => 'Date',
        'col_company'   => 'Company',
        'col_requester' => 'Requester',
        'col_user'      => 'Technician',
        'col_ticket'    => 'Ticket Subject',
        'col_cat'       => 'Category',
        'col_role'      => 'Role',
        'col_duration'  => 'Duration',
        'role_main'     => 'Main',
        'role_sup'      => 'Asst.',
        'overall_total' => 'Overall Total Duration :'
    ]
];

if (!isset($t[$lang])) $lang = 'tr';
$text = $t[$lang];

function formatDurationPdf(float $decimal_hours, string $lang): string {
    $total_minutes = (int)($decimal_hours * 60);
    $hours = (int)($total_minutes / 60);
    $mins  = $total_minutes % 60;
    if ($lang === 'en') {
        if ($hours > 0 && $mins > 0) return $hours . 'h ' . $mins . 'min';
        if ($hours > 0)              return $hours . 'h';
        return $mins . 'min';
    }
    if ($hours > 0 && $mins > 0) return $hours . 's ' . $mins . 'dk';
    if ($hours > 0)              return $hours . 's';
    return $mins . 'dk';
}

// Fetch Entity
$entity = new Entity();
if (!$entity->getFromDB($entity_id)) {
    die($text['unauth']);
}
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

$entity_name = $is_root
    ? ($lang === 'en' ? 'All Companies (Cumulative)' : 'Tüm Şirketler (Kümülatif)')
    : $entity->fields['name'];

// Build WHERE
$where = ['t.entities_id' => $entity_ids];
$period_text = $text['all_time'];

if ($period == 'month') {
    $where['e.date_creation'] = ['>=', date('Y-m-01 00:00:00')];
    $period_text = $text['this_month'] . ' (' . date('m/Y') . ')';
} elseif ($period == 'prev_month') {
    $where['e.date_creation'] = [
        '>=' => date('Y-m-01 00:00:00', strtotime('first day of last month')),
        '<=' => date('Y-m-t 23:59:59', strtotime('last day of last month'))
    ];
    $period_text = $text['prev_month'] . ' (' . date('m/Y', strtotime('first day of last month')) . ')';
} elseif ($period == 'custom') {
    $where['e.date_creation'] = [
        '>=' => $date_start . ' 00:00:00',
        '<=' => $date_end . ' 23:59:59'
    ];
    $period_text = $date_start . $text['between'] . $date_end . $text['between_to'];
}

if ($filter_user_id > 0) {
    $where['e.users_id'] = $filter_user_id;
    $u = new User();
    if ($u->getFromDB($filter_user_id)) {
        $period_text .= " | " . $text['tech'] . $u->fields['name'];
    }
}
if ($filter_cat_id > 0) {
    $where['t.itilcategories_id'] = $filter_cat_id;
    $c = new ITILCategory();
    if ($c->getFromDB($filter_cat_id)) {
        $period_text .= " | " . $text['cat'] . $c->fields['completename'];
    }
}

// Fetch all filtered rows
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
    'ORDER' => 'date_creation DESC'
]);

$entries        = [];
$total_duration = 0.0;
$user_durations = [];
$cat_durations  = [];
$ticket_ids_list = [];

foreach ($iterator as $row) {
    $dur = (float)$row['duration_hours'];
    $total_duration += $dur;
    $entries[] = $row;
    $ticket_ids_list[] = $row['ticket_id'];

    $u_name = formatUserName(0, $row['user_name'], $row['user_realname'], $row['user_firstname']);
    if (!isset($user_durations[$u_name])) $user_durations[$u_name] = 0;
    $user_durations[$u_name] += $dur;

    $c_name = $row['category_name'] ?: '-';
    if (!isset($cat_durations[$c_name])) $cat_durations[$c_name] = 0;
    $cat_durations[$c_name] += $dur;
}

arsort($user_durations);
arsort($cat_durations);

// Fetch requesters for all tickets (type=1)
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

// Load TCPDF
if (file_exists(GLPI_ROOT . '/vendor/autoload.php')) {
    require_once(GLPI_ROOT . '/vendor/autoload.php');
} elseif (file_exists(GLPI_ROOT . '/vendor/tecnickcom/tcpdf/tcpdf.php')) {
    require_once(GLPI_ROOT . '/vendor/tecnickcom/tcpdf/tcpdf.php');
}

class EffortTrackerPDF extends \TCPDF {
    public function __construct($orientation='P', $unit='mm', $format='A4', $unicode=true, $encoding='UTF-8', $diskcache=false, $pdfa=false) {
        parent::__construct($orientation, $unit, $format, $unicode, $encoding, $diskcache, $pdfa);
    }
    public function Header() {
        if ($this->getPage() > 1) {
            $this->SetY(8);
            $this->SetFont('dejavusans', 'I', 7);
            $this->SetTextColor(100, 100, 100);
            $this->Cell(0, 8, 'Ultron ITSM Effort Tracker', 0, 0, 'R');
            $this->Line(10, 15, $this->getPageWidth()-10, 15);
        }
    }
    public function Footer() {
        if ($this->getPage() > 1) {
            $this->SetY(-12);
            $this->SetFont('dejavusans', 'I', 7);
            $this->SetTextColor(100, 100, 100);
            $this->Cell(0, 8, 'Page '.$this->getAliasNumPage().'/'.$this->getAliasNbPages(), 0, false, 'C', 0, '', 0, false, 'T', 'M');
        }
    }
}

$font = 'dejavusans';

// *** LANDSCAPE for wider table ***
$pdf = new EffortTrackerPDF('L', PDF_UNIT, 'A4', true, 'UTF-8', false);
$pdf->SetCreator('Ultron ITSM Effort Tracker');
$pdf->SetAuthor($_SESSION['glpiname'] ?? 'Admin');
$pdf->SetTitle($text['title']);
$pdf->SetMargins(10, 16, 10);
$pdf->SetHeaderMargin(8);
$pdf->SetFooterMargin(12);
$pdf->SetAutoPageBreak(true, 16);
$pdf->setPrintHeader(true);
$pdf->setPrintFooter(true);

// PAGE 1: COVER
$pdf->AddPage();
$pdf->SetFillColor(35, 50, 75);
$pdf->Rect(0, 0, $pdf->getPageWidth(), $pdf->getPageHeight(), 'F');
$pdf->SetDrawColor(80, 120, 180);
$pdf->SetLineWidth(3);
$pdf->Line(20, 20, 100, 20);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetY(80);
$pdf->SetFont($font, 'B', 36);
$pdf->Cell(0, 18, $text['title'], 0, 1, 'L');
$pdf->SetFont($font, '', 18);
$pdf->SetTextColor(150, 200, 255);
$pdf->MultiCell(0, 12, $text['company'] . $entity_name, 0, 'L');
$pdf->SetY(160);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont($font, 'B', 14);
$pdf->Cell(0, 10, ($lang == 'en' ? 'Report Details' : 'Rapor Detayları'), 0, 1, 'L');
$pdf->SetLineWidth(0.5);
$pdf->Line(10, 172, 140, 172);
$pdf->Ln(5);
$pdf->SetFont($font, '', 12);
$pdf->Cell(50, 8, ($lang == 'en' ? 'Date:' : 'Tarih:'), 0, 0, 'L');
$pdf->Cell(0, 8, date('d/m/Y H:i'), 0, 1, 'L');
$pdf->Cell(50, 8, "Periyod / Filtre:", 0, 0, 'L');
$pdf->MultiCell(0, 8, $period_text, 0, 'L');
$pdf->SetY(210);
$pdf->SetFillColor(52, 152, 219);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont($font, 'B', 14);
$pdf->Cell(0, 15, "  " . $text['total'] . formatDurationPdf($total_duration, $lang) . "  ", 0, 1, 'L', true);

// PAGE 2: CHARTS
$pdf->AddPage();
$pdf->SetTextColor(50, 50, 50);
$pdf->SetFont($font, 'B', 16);
$pdf->Cell(0, 12, $text['chart_title'], 0, 1, 'L', false, '', 1);
$pdf->Ln(4);

if ($total_duration == 0) {
    $pdf->SetFont($font, '', 10);
    $pdf->Cell(0, 10, $text['no_data_chart'], 0, 1, 'L');
} else {
    $pdf->SetFont($font, 'B', 12);
    $pdf->SetTextColor(52, 152, 219);
    $pdf->Cell(0, 9, $text['chart_user'], 0, 1, 'L');
    $pdf->SetFont($font, '', 9);
    $pdf->SetTextColor(60, 60, 60);
    $html_tr = '<table cellpadding="4" cellspacing="0" border="0" width="100%">';
    foreach ($user_durations as $u => $v) {
        if ($v == 0) continue;
        $pct   = round(($v / $total_duration) * 100, 1);
        $w_pct = max(1, $pct);
        $html_tr .= '<tr>
            <td width="25%" align="right"><strong>'.$u.'</strong></td>
            <td width="15%">'.formatDurationPdf($v, $lang).' ('.$pct.'%)</td>
            <td width="60%"><table width="'.$w_pct.'%" border="0" cellpadding="0" cellspacing="0"><tr><td bgcolor="#3498db" height="12"></td></tr></table></td>
        </tr>';
    }
    $html_tr .= '</table>';
    $pdf->writeHTML($html_tr, true, false, false, false, '');
    $pdf->Ln(10);

    $pdf->SetFont($font, 'B', 12);
    $pdf->SetTextColor(230, 126, 34);
    $pdf->Cell(0, 9, $text['chart_cat'], 0, 1, 'L');
    $pdf->SetFont($font, '', 9);
    $pdf->SetTextColor(60, 60, 60);
    $cat_tr = '<table cellpadding="4" cellspacing="0" border="0" width="100%">';
    foreach ($cat_durations as $c => $v) {
        if ($v == 0) continue;
        $pct   = round(($v / $total_duration) * 100, 1);
        $w_pct = max(1, $pct);
        $cat_tr .= '<tr>
            <td width="25%" align="right"><strong>'.$c.'</strong></td>
            <td width="15%">'.formatDurationPdf($v, $lang).' ('.$pct.'%)</td>
            <td width="60%"><table width="'.$w_pct.'%" border="0" cellpadding="0" cellspacing="0"><tr><td bgcolor="#e67e22" height="12"></td></tr></table></td>
        </tr>';
    }
    $cat_tr .= '</table>';
    $pdf->writeHTML($cat_tr, true, false, false, false, '');
}

// PAGE 3: DETAIL TABLE
$pdf->AddPage();
$pdf->SetFont($font, 'B', 16);
$pdf->SetTextColor(40, 40, 40);
$pdf->Cell(0, 12, $text['table_title'], 0, 1, 'L');
$pdf->Ln(3);

if (count($entries) == 0) {
    $pdf->SetFont($font, '', 10);
    $pdf->Cell(0, 10, 'Kayıt bulunamadı.', 0, 1, 'L');
} else {
    // A4 Landscape usable width ~277mm. Divide into columns that sum to 100%.
    // Columns: [Company?] Date | Requester | Technician | Ticket | Category | Role | Duration
    if ($is_multi) {
        // 8 columns
        $w = ['ent'=>'11%','date'=>'10%','req'=>'12%','usr'=>'13%','tkt'=>'20%','cat'=>'16%','rol'=>'8%','dur'=>'10%'];
    } else {
        // 7 columns
        $w = ['ent'=>'0%','date'=>'12%','req'=>'13%','usr'=>'14%','tkt'=>'22%','cat'=>'18%','rol'=>'9%','dur'=>'12%'];
    }

    $pdf->SetFont($font, '', 7);
    $ent_h = $is_multi ? '<th width="'.$w['ent'].'">'.$text['col_company'].'</th>' : '';
    $tbl = '<table border="1" cellpadding="3" cellspacing="0" width="100%">
        <thead>
            <tr style="background-color:#444444; color:#ffffff; font-weight:bold; font-size:7px;">
                '.$ent_h.'
                <th width="'.$w['date'].'" align="center">'.$text['col_date'].'</th>
                <th width="'.$w['req'].'">'.$text['col_requester'].'</th>
                <th width="'.$w['usr'].'">'.$text['col_user'].'</th>
                <th width="'.$w['tkt'].'">'.$text['col_ticket'].'</th>
                <th width="'.$w['cat'].'">'.$text['col_cat'].'</th>
                <th width="'.$w['rol'].'" align="center">'.$text['col_role'].'</th>
                <th width="'.$w['dur'].'" align="right">'.$text['col_duration'].'</th>
            </tr>
        </thead>
        <tbody>';

    $bg = false;
    foreach ($entries as $row) {
        $u_display  = formatUserName(0, $row['user_name'], $row['user_realname'], $row['user_firstname']);
        $r_display  = $row['is_main_user'] ? $text['role_main'] : $text['role_sup'];
        $req_name   = $requester_map[$row['ticket_id']] ?? '-';
        $t_name     = strip_tags($row['ticket_name']);
        if (mb_strlen($t_name) > 40) $t_name = mb_substr($t_name, 0, 38) . '…';
        $c_name     = $row['category_name'] ?: '-';
        $ent_name   = $row['entity_name'] ?? '-';
        $date_f     = date('d-m-y H:i', strtotime($row['date_creation']));
        $bg_col     = $bg ? 'background-color:#f5f5f5;' : '';
        $ent_cell   = $is_multi ? '<td width="'.$w['ent'].'">'.$ent_name.'</td>' : '';

        $tbl .= '<tr style="'.$bg_col.'">
            '.$ent_cell.'
            <td width="'.$w['date'].'" align="center">'.$date_f.'</td>
            <td width="'.$w['req'].'">'.$req_name.'</td>
            <td width="'.$w['usr'].'">'.$u_display.'</td>
            <td width="'.$w['tkt'].'"><strong>#'.$row['ticket_id'].'</strong> - '.$t_name.'</td>
            <td width="'.$w['cat'].'">'.$c_name.'</td>
            <td width="'.$w['rol'].'" align="center">'.$r_display.'</td>
            <td width="'.$w['dur'].'" align="right"><strong>'.formatDurationPdf((float)$row['duration_hours'], $lang).'</strong></td>
        </tr>';
        $bg = !$bg;
    }

    $colspan_total = $is_multi ? 8 : 7;
    $tbl .= '</tbody>
             <tfoot>
                <tr style="background-color:#e8e8e8; font-weight:bold;">
                    <td colspan="'.($colspan_total - 1).'" align="right">'.$text['overall_total'].'</td>
                    <td width="'.$w['dur'].'" align="right">'.formatDurationPdf($total_duration, $lang).'</td>
                </tr>
             </tfoot>
             </table>';

    $pdf->writeHTML($tbl, true, false, false, false, '');
}

if (ob_get_contents()) ob_end_clean();
$pdf->Output('EforAnalizi_'.$entity_id.'_'.date('YmdHis').'_'.strtoupper($lang).'.pdf', 'I');
