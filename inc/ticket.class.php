<?php

class PluginEfforttrackerTicket extends CommonGLPI {

    public static function getTypeName($nb = 0) {
        return 'Efor';
    }

    /**
     * Tell GLPI this class adds a tab to Ticket items.
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0) {
        if ($item instanceof Ticket) {
            global $DB;

            // Count efforts for this ticket for the badge number
            $iterator = $DB->request([
                'COUNT'  => 'total',
                'FROM'   => 'glpi_plugin_efforttracker_efforts',
                'WHERE'  => ['tickets_id' => $item->getID()]
            ]);
            $count = 0;
            foreach ($iterator as $row) {
                $count = $row['total'];
            }

            return self::createTabEntry(
                'Efor',
                $count,
                $item::getType()
            );
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0) {
        if ($item instanceof Ticket) {
            self::showEffortsForTicket($item);
        }
        return true;
    }

    /**
     * Format decimal hours to "Xs Ydak" without rounding.
     */
    private static function formatDuration(float $decimal_hours): string {
        $total_minutes = (int)($decimal_hours * 60); // exact, no rounding
        $hours = (int)($total_minutes / 60);
        $mins  = $total_minutes % 60;
        if ($hours > 0 && $mins > 0) return $hours . 's ' . $mins . 'dk';
        if ($hours > 0)              return $hours . 's';
        return $mins . 'dk';
    }

    public static function showEffortsForTicket(Ticket $ticket) {
        global $DB, $CFG_GLPI;

        $ticket_id = $ticket->getID();

        $iterator = $DB->request([
            'SELECT' => [
                'e.id',
                'e.duration_hours',
                'e.date_creation',
                'e.is_main_user',
                'u.name AS user_name',
                'u.realname AS user_realname',
                'u.firstname AS user_firstname',
            ],
            'FROM'       => 'glpi_plugin_efforttracker_efforts AS e',
            'LEFT JOIN'  => [
                'glpi_users AS u' => [
                    'ON' => ['u' => 'id', 'e' => 'users_id']
                ]
            ],
            'WHERE'  => ['e.tickets_id' => $ticket_id],
            'ORDER'  => 'e.date_creation DESC'
        ]);

        $efforts = [];
        $total = 0.0;
        foreach ($iterator as $row) {
            $efforts[] = $row;
            $total += (float)$row['duration_hours'];
        }

        echo '<div style="padding: 15px;">';

        if (count($efforts) === 0) {
            echo '<div style="text-align:center; padding: 30px; color: #888; font-style: italic;">';
            echo '<i class="fas fa-clock" style="font-size:30px; margin-bottom:10px; display:block;"></i>';
            echo 'Bu bilate ait henüz efor kaydı bulunamadı.';
            echo '</div>';
        } else {
            echo '<table class="tab_cadre_fixehov" style="width:100%;">';
            echo '<thead>';
            echo '<tr class="headerRow">';
            echo '<th>Tarih</th>';
            echo '<th>Teknisyen</th>';
            echo '<th style="text-align:center;">Rol</th>';
            echo '<th style="text-align:right;">Süre</th>';
            echo '<th style="text-align:center;">İşlemler</th>';
            echo '</tr>';
            echo '</thead>';
            echo '<tbody>';

            $odd = true;
            foreach ($efforts as $row) {
                $user_display = formatUserName(
                    0,
                    $row['user_name'],
                    $row['user_realname'],
                    $row['user_firstname']
                );
                $role = $row['is_main_user'] ? 'Ana Teknisyen' : 'Yardımcı';
                $role_badge_color = $row['is_main_user'] ? '#27ae60' : '#e67e22';

                $current_hours = (int)$row['duration_hours'];
                $current_mins  = round(($row['duration_hours'] - $current_hours) * 60);
                if ($current_mins >= 60) { $current_hours++; $current_mins = 0; }

                $dur_str = self::formatDuration((float)$row['duration_hours']);
                $date_str = date('d-m-Y H:i', strtotime($row['date_creation']));
                $row_class = $odd ? 'tab_bg_1' : 'tab_bg_2';
                $odd = !$odd;

                echo '<tr class="' . $row_class . '" id="effort_row_' . $row['id'] . '">';
                echo '<td>' . htmlspecialchars($date_str) . '</td>';
                echo '<td><i class="fas fa-user" style="margin-right:5px; color:#3498db;"></i>' . htmlspecialchars($user_display) . '</td>';
                echo '<td style="text-align:center;">';
                echo '<span style="background:' . $role_badge_color . '; color:#fff; padding: 2px 8px; border-radius: 10px; font-size:11px;">' . $role . '</span>';
                echo '</td>';
                
                // --- Duration Cell (Editable) ---
                echo '<td style="text-align:right; font-weight:bold;" class="effort-dur-cell" id="dur_val_' . $row['id'] . '" 
                          data-hours="' . $current_hours . '" data-mins="' . $current_mins . '">';
                echo htmlspecialchars($dur_str);
                echo '</td>';

                // --- Actions Cell ---
                echo '<td style="text-align:center;" class="effort-actions-cell">';
                
                $can_edit = ($row['users_id'] == Session::getLoginUserID());
                if (!$can_edit) {
                    if (Session::haveRight("config", UPDATE)) {
                        $can_edit = true;
                    } else {
                        $p_id = $_SESSION['glpiactiveprofile']['id'] ?? 0;
                        if ($p_id == 7 || $p_id == 6) { // Supervisor or Technician
                            $can_edit = true;
                        }
                    }
                }

                if ($can_edit) {
                    echo '<a href="javascript:void(0);" class="effort-inline-edit" data-id="' . $row["id"] . '" title="Düzelt" style="color:#2c3e50;"><i class="fas fa-edit"></i></a>';
                } else {
                    echo '&nbsp;';
                }
                echo '</td>';
                echo '</tr>';
            }

            echo '</tbody>';
            echo '<tfoot>';
            echo '<tr style="background:#f0f0f0; font-weight:bold;">';
            echo '<td colspan="3" style="text-align:right; padding: 8px 10px;">Toplam Harcanan Efor:</td>';
            $total_str = self::formatDuration($total);
            echo '<td style="text-align:right; padding: 8px 10px; color:#2980b9;">' . $total_str . '</td>';
            echo '<td>&nbsp;</td>';
            echo '</tr>';
            echo '</tfoot>';
            echo '</table>';

            // Inline Edit Script
            echo '<script>
            $(function() {
                var root_doc = "' . $CFG_GLPI["root_doc"] . '";
                
                // Use event delegation for click
                $(document).off("click", ".effort-inline-edit").on("click", ".effort-inline-edit", function(e) {
                    e.preventDefault();
                    var id = $(this).data("id");
                    var $row = $("#effort_row_" + id);
                    var $durCell = $row.find(".effort-dur-cell");
                    var $actCell = $row.find(".effort-actions-cell");
                    
                    var h = $durCell.data("hours");
                    var m = $durCell.data("mins");
                    
                    // Replace duration with inputs
                    var html = "<div style=\"display:flex; gap:5px; justify-content:flex-end; align-items:center;\">" +
                               "<input type=\"number\" style=\"width:50px; text-align:center;\" class=\"effort-h-in\" value=\"" + h + "\" min=\"0\">" +
                               "<span>s</span>" +
                               "<select class=\"effort-m-in\" style=\"width:60px;\">" +
                               "<option value=\"0\" " + (m==0?"selected":"") + ">00</option>" +
                               "<option value=\"1\" " + (m==1?"selected":"") + ">01</option>" +
                               "<option value=\"5\" " + (m==5?"selected":"") + ">05</option>" +
                               "<option value=\"15\" " + (m==15?"selected":"") + ">15</option>" +
                               "<option value=\"30\" " + (m==30?"selected":"") + ">30</option>" +
                               "<option value=\"45\" " + (m==45?"selected":"") + ">45</option>" +
                               "</select><span>dk</span></div>";
                    $durCell.html(html);
                    
                    // Replace action with Save/Cancel
                    var acts = "<a href=\"javascript:void(0);\" class=\"effort-inline-save\" data-id=\"" + id + "\" title=\"Kaydet\" style=\"color:#27ae60; margin-right:10px;\"><i class=\"fas fa-check-circle\"></i></a>" +
                               "<a href=\"javascript:void(0);\" class=\"effort-inline-cancel\" data-id=\"" + id + "\" title=\"Vazgeç\" style=\"color:#e74c3c;\"><i class=\"fas fa-times-circle\"></i></a>";
                    $actCell.html(acts);
                });
                
                // Cancel Action
                $(document).off("click", ".effort-inline-cancel").on("click", ".effort-inline-cancel", function(e) {
                    // Just reload the current tab (easiest way to restore values)
                    if ($(".tab_content_active").find(".reload_link").length) {
                        $(".tab_content_active").find(".reload_link").click();
                    } else {
                        location.reload();
                    }
                });
                
                // Save Action
                $(document).off("click", ".effort-inline-save").on("click", ".effort-inline-save", function(e) {
                    var id = $(this).data("id");
                    var h = $("#effort_row_" + id).find(".effort-h-in").val();
                    var m = $("#effort_row_" + id).find(".effort-m-in").val();
                    
                    $.post(root_doc + "/plugins/efforttracker/front/edit_effort.php", {
                        action: "save",
                        id: id,
                        hours: h,
                        minutes: m
                    }, function(response) {
                        if (response.trim() === "SUCCESS") {
                            // Reload to see the total update
                            if ($(".tab_content_active").find(".reload_link").length) {
                                $(".tab_content_active").find(".reload_link").click();
                            } else {
                                location.reload();
                            }
                        } else {
                            alert(response);
                        }
                    });
                });
            });
            </script>';
        }

        echo '</div>';
    }
}
