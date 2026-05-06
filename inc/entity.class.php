<?php
use Glpi\Application\View\TemplateRenderer;

class PluginEfforttrackerEntity extends CommonDBTM {
    public static function getTypeName($nb = 0) {
        return _n('Effort Tracker Raporu', 'Effort Tracker Raporları', $nb, 'efforttracker');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0) {
        if ($item->getType() == 'Entity') {
            return __('Efor Raporu', 'efforttracker');
        }
        return '';
    }

    public static function getIcon() {
        return 'ti ti-clock';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0) {
        if ($item->getType() == 'Entity') {
            self::showForEntity($item);
        }
        return true;
    }

    /**
     * Format decimal hours to "Xs Ydak" without rounding.
     * e.g. 1.5 -> "1s 30dk", 2.0 -> "2s", 0.25 -> "15dk"
     */
    private static function formatDuration(float $decimal_hours): string {
        $total_minutes = (int)($decimal_hours * 60); // exact, no rounding
        $hours = (int)($total_minutes / 60);
        $mins  = $total_minutes % 60;
        if ($hours > 0 && $mins > 0) return $hours . 's ' . $mins . 'dk';
        if ($hours > 0)              return $hours . 's';
        return $mins . 'dk';
    }

    /**
     * Get all descendant entity IDs (including self) using GLPI's built-in tree helper.
     * For root (id=0) this returns ALL entity IDs in the system.
     */
    private static function getEntityIds(int $entity_id): array {
        $sons = getSonsOf('glpi_entities', $entity_id);
        $ids = array_values($sons);
        // Always include self
        if (!in_array($entity_id, $ids)) {
            $ids[] = $entity_id;
        }
        return $ids;
    }

    public static function showForEntity(Entity $entity) {
        global $DB, $CFG_GLPI;

        $entity_id  = $entity->getID();
        $entity_ids = self::getEntityIds($entity_id); // recursive: self + all children
        $is_root    = ($entity_id == 0);
        $is_multi   = (count($entity_ids) > 1); // show Entity column when spanning multiple

        $filters = $_SESSION['efforttracker_filters'][$entity_id] ?? [];
        $period         = $filters['period'] ?? 'all';
        $date_start     = $filters['date_start'] ?? date('Y-m-01');
        $date_end       = $filters['date_end'] ?? date('Y-m-t');
        $filter_user_id = $filters['filter_user_id'] ?? 0;
        $filter_cat_id  = $filters['filter_cat_id'] ?? 0;
        $filter_ent_id  = $filters['filter_ent_id'] ?? 0;
        $pdf_lang       = $filters['pdf_lang'] ?? 'tr';

        $form_action = $CFG_GLPI['root_doc'] . '/plugins/efforttracker/front/set_filter.php';

        // If user filtered to a specific sub-entity, narrow $entity_ids
        $active_entity_ids = $entity_ids;
        if ($filter_ent_id > 0 && in_array($filter_ent_id, $entity_ids)) {
            $active_entity_ids = self::getEntityIds($filter_ent_id);
        }

        // --- Unique Users for Dropdown ---
        $user_options = "<option value='0'>Tüm Teknisyenler</option>";
        $u_req = $DB->request([
            'SELECT'   => ['u.id', 'u.name', 'u.realname', 'u.firstname'],
            'DISTINCT' => true,
            'FROM'     => 'glpi_plugin_efforttracker_efforts AS e',
            'LEFT JOIN' => [
                'glpi_users AS u'   => ['ON' => ['u' => 'id', 'e' => 'users_id']],
                'glpi_tickets AS t' => ['ON' => ['t' => 'id', 'e' => 'tickets_id']]
            ],
            'WHERE' => ['t.entities_id' => $entity_ids]
        ]);
        foreach ($u_req as $u) {
            $name = formatUserName($u['id'], $u['name'], $u['realname'], $u['firstname']);
            $sel  = ($filter_user_id == $u['id']) ? "selected" : "";
            $user_options .= "<option value='{$u['id']}' $sel>$name</option>";
        }

        // --- Unique Categories for Dropdown ---
        $cat_options = "<option value='0'>Tüm Kategoriler</option>";
        $c_req = $DB->request([
            'SELECT'   => ['c.id', 'c.completename'],
            'DISTINCT' => true,
            'FROM'     => 'glpi_plugin_efforttracker_efforts AS e',
            'LEFT JOIN' => [
                'glpi_tickets AS t'        => ['ON' => ['t' => 'id', 'e' => 'tickets_id']],
                'glpi_itilcategories AS c' => ['ON' => ['c' => 'id', 't' => 'itilcategories_id']]
            ],
            'WHERE' => ['t.entities_id' => $entity_ids, 'NOT' => ['t.itilcategories_id' => 0]]
        ]);
        foreach ($c_req as $c) {
            $sel = ($filter_cat_id == $c['id']) ? "selected" : "";
            $cat_options .= "<option value='{$c['id']}' $sel>{$c['completename']}</option>";
        }

        // --- Sub-Entity filter (only shown on multi-entity views) ---
        $ent_options = "<option value='0'>Tüm Alt Şirketler</option>";
        if ($is_multi) {
            foreach ($entity_ids as $eid) {
                if ($eid == 0) continue; // skip root itself
                $e = new Entity();
                if ($e->getFromDB($eid)) {
                    $sel = ($filter_ent_id == $eid) ? "selected" : "";
                    $ent_name = htmlspecialchars($e->fields['name']);
                    $ent_options .= "<option value='$eid' $sel>$ent_name</option>";
                }
            }
        }

        echo "<div class='center' style='font-family: Arial, sans-serif;'>";

        // Sub-heading showing scope
        $scope_label = $is_root ? '🌐 Tüm Şirketler (Kümülatif Rapor)' : htmlspecialchars($entity->fields['name']);
        echo "<div style='margin-bottom:10px; font-size:16px; font-weight:bold; color:#2c3e50;'>$scope_label</div>";

        // JS for custom date toggle
        echo "<script>
        function toggleCustomDates() {
            var period = document.getElementById('period_sel').value;
            document.getElementById('custom_dates').style.display = (period == 'custom') ? 'inline-block' : 'none';
        }
        </script>";

        echo "<form method='GET' action='$form_action'>";
        echo "<input type='hidden' name='id' value='$entity_id'>";
        if (isset($_GET['_glpi_tab'])) {
            echo "<input type='hidden' name='_glpi_tab' value='" . $_GET['_glpi_tab'] . "'>";
        }

        echo "<div style='display:flex; justify-content:space-between; align-items:center; background:#f5f7fa; padding:15px; border-radius:6px; border:1px solid #e1e4e8; margin-bottom:20px;'>";
        echo "<div style='display:flex; flex-wrap:wrap; gap:10px; align-items:center;'>";

        $p_all    = ($period == 'all')        ? 'selected' : '';
        $p_month  = ($period == 'month')      ? 'selected' : '';
        $p_prev   = ($period == 'prev_month') ? 'selected' : '';
        $p_custom = ($period == 'custom')     ? 'selected' : '';

        echo "<select id='period_sel' name='period' class='form-control' style='width:auto;' onchange='toggleCustomDates()'>
                <option value='all' $p_all>Tüm Zamanlar</option>
                <option value='month' $p_month>Bu Ay</option>
                <option value='prev_month' $p_prev>Geçen Ay</option>
                <option value='custom' $p_custom>Özel Tarih Aralığı</option>
              </select>";

        $custom_display = ($period == 'custom') ? "inline-block" : "none";
        echo "<div id='custom_dates' style='display:$custom_display; gap:5px;'>";
        echo "<input type='date' name='date_start' class='form-control' value='$date_start' style='width:auto; display:inline-block;'> - ";
        echo "<input type='date' name='date_end' class='form-control' value='$date_end' style='width:auto; display:inline-block;'>";
        echo "</div>";

        echo "<select name='filter_user_id' class='form-control' style='width:auto;'>$user_options</select>";
        echo "<select name='filter_cat_id' class='form-control' style='width:auto;'>$cat_options</select>";

        if ($is_multi) {
            echo "<select name='filter_ent_id' class='form-control' style='width:auto;'>$ent_options</select>";
        }

        echo "<select name='pdf_lang' class='form-control' style='width:auto;'>";
        echo "<option value='tr' " . ($pdf_lang == 'tr' ? 'selected' : '') . ">PDF: Türkçe</option>";
        echo "<option value='en' " . ($pdf_lang == 'en' ? 'selected' : '') . ">PDF: English</option>";
        echo "</select>";

        echo "<button type='submit' class='btn btn-primary'><i class='fas fa-filter'></i> Uygula</button>";
        echo "</div>";

        // Export buttons
        $export_url      = $CFG_GLPI['root_doc'] . "/plugins/efforttracker/front/export_pdf.php?entity_id=$entity_id";
        $export_xlsx_url = $CFG_GLPI['root_doc'] . "/plugins/efforttracker/front/export_xlsx.php?entity_id=$entity_id";
        echo "<div style='display:flex; gap:8px;'>";
        echo "<a href='$export_url' target='_blank' class='btn' style='background-color:#d32f2f; color:white; border-color:#d32f2f;'><i class='fas fa-file-pdf'></i> PDF Dışa Aktar</a>";
        echo "<a href='$export_xlsx_url' target='_blank' class='btn' style='background-color:#1d6f42; color:white; border-color:#1d6f42;'><i class='fas fa-file-excel'></i> Excel (XLSX)</a>";
        echo "</div>";
        echo "</div>";
        echo "</form>";

        // --- Build WHERE clause ---
        $where = ['t.entities_id' => $active_entity_ids];

        if ($period == 'month') {
            $where[] = ['e.date_creation' => ['>=', date('Y-m-01 00:00:00')]];
            $where[] = ['e.date_creation' => ['<=', date('Y-m-t 23:59:59')]];
        } elseif ($period == 'prev_month') {
            $where[] = ['e.date_creation' => ['>=', date('Y-m-01 00:00:00', strtotime('first day of last month'))]];
            $where[] = ['e.date_creation' => ['<=', date('Y-m-t 23:59:59', strtotime('last day of last month'))]];
        } elseif ($period == 'custom') {
            $where[] = ['e.date_creation' => ['>=', $date_start . ' 00:00:00']];
            $where[] = ['e.date_creation' => ['<=', $date_end . ' 23:59:59']];
        }

        if ($filter_user_id > 0) $where['e.users_id'] = $filter_user_id;
        if ($filter_cat_id  > 0) $where['t.itilcategories_id'] = $filter_cat_id;

        // --- FETCH DATA ---
        $select = [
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
        ];

        $iterator = $DB->request([
            'SELECT'  => $select,
            'FROM'    => 'glpi_plugin_efforttracker_efforts AS e',
            'LEFT JOIN' => [
                'glpi_users AS u'          => ['ON' => ['u'   => 'id', 'e' => 'users_id']],
                'glpi_tickets AS t'        => ['ON' => ['t'   => 'id', 'e' => 'tickets_id']],
                'glpi_itilcategories AS c' => ['ON' => ['c'   => 'id', 't' => 'itilcategories_id']],
                'glpi_entities AS ent'     => ['ON' => ['ent' => 'id', 't' => 'entities_id']]
            ],
            'WHERE'  => $where,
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
            'ORDER'  => 'date_creation DESC'
        ]);

        $total_duration = 0.0;
        $entries = [];
        $ticket_ids_list = [];
        foreach ($iterator as $row) {
            $total_duration += (float)$row['duration_hours'];
            $entries[] = $row;
            $ticket_ids_list[] = $row['ticket_id'];
        }

        // --- Fetch Requesters (type=1) ---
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

        // --- TABLE ---
        echo "<table class='tab_cadre_fixehov'>";
        echo "<tr class='noHover'>
                <th>Tarih</th>
                " . ($is_multi ? "<th>Şirket</th>" : "") . "
                <th>Talep Eden</th>
                <th>Teknisyen (Kullanıcı)</th>
                <th>Bilet Konusu / ID</th>
                <th>Kategori</th>
                <th>Rol</th>
                <th>Harcanan Süre</th>
              </tr>";

        $colspan = $is_multi ? 7 : 6;

        if (count($entries)) {
            foreach ($entries as $row) {
                $user_display = formatUserName(0, $row['user_name'], $row['user_realname'], $row['user_firstname']);
                $ticket_link  = "<a href='../../front/ticket.form.php?id=" . $row['ticket_id'] . "' target='_blank'>#" . $row['ticket_id'] . " - " . htmlspecialchars($row['ticket_name']) . "</a>";
                $role_display = $row['is_main_user'] ? "Ana Çözümcü" : "Ek Kişi (Yrd.)";
                $ent_name     = htmlspecialchars($row['entity_name'] ?? '-');
                $req_name     = htmlspecialchars($requester_map[$row['ticket_id']] ?? '-');

                echo "<tr class='tab_bg_1'>";
                echo "<td>" . Html::convDateTime($row['date_creation']) . "</td>";
                if ($is_multi) echo "<td><span style='background:#3498db;color:#fff;padding:2px 6px;border-radius:8px;font-size:11px;'>$ent_name</span></td>";
                echo "<td>$req_name</td>";
                echo "<td>" . $user_display . "</td>";
                echo "<td>" . $ticket_link . "</td>";
                echo "<td>" . ($row['category_name'] ?: '-') . "</td>";
                echo "<td>" . $role_display . "</td>";
                echo "<td><strong>" . self::formatDuration((float)$row['duration_hours']) . "</strong></td>";
                echo "</tr>";
            }
        } else {
            echo "<tr class='tab_bg_1'><td colspan='$colspan' class='center'>Belirtilen filtrelere uyan efor kaydı bulunamadı.</td></tr>";
        }

        echo "</table>";

        echo "<div style='margin-top: 20px; padding: 15px; background-color: #dff0d8; border: 1px solid #d6e9c6; color: #3c763d; border-radius: 4px; font-size: 16px; font-weight: bold; text-align: right;'>";
        echo "Filtrelenmiş Toplam Efor: " . self::formatDuration($total_duration);
        echo "</div>";
        echo "</div>";
    }
}
