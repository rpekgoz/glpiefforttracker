<?php
use Glpi\Application\View\TemplateRenderer;

class PluginEfforttrackerSolution extends CommonDBTM {
    
    public static function displayEffortForm($params) {
        $item = $params['item'];

        if (!($item instanceof ITILSolution) && !($item instanceof ITILFollowup)) {
            return;
        }

        if (!$item->isNewItem()) {
            return; // Sadece yeni cözum eklenirken gösterilir
        }

        // Parent item (Ticket usually)
        $ticket = null;
        if (array_key_exists('item', $params['options']) && $params['options']['item'] instanceof Ticket) {
            $ticket = $params['options']['item'];
        }

        if ($ticket === null) {
            return;
        }

        global $DB;
        $users = [];
        $iterator = $DB->request([
            'SELECT' => ['id', 'name', 'realname', 'firstname'],
            'FROM'   => 'glpi_users',
            'WHERE'  => ['is_deleted' => 0, 'is_active' => 1]
        ]);
        foreach ($iterator as $user) {
            $displayName = formatUserName($user['id'], $user['name'], $user['realname'], $user['firstname']);
            $users[$user['id']] = $displayName;
        }

        TemplateRenderer::getInstance()->display('@efforttracker/form.html.twig', [
            'rand'       => mt_rand(),
            'users'      => $users,
            'ticket_id'  => $ticket->getID()
        ]);
    }

    public static function validateEfforts(CommonDBTM $item) {
        if (!($item instanceof ITILSolution) && !($item instanceof ITILFollowup)) {
            return;
        }

        if (!isset($_POST['plugin_efforttracker_my_hours'])) {
            return; // Normal (eklentisiz) kayit gelmisse atla, ama formu ekledigimiz icin normalde hep gelir
        }

        $myHours = (int)($_POST['plugin_efforttracker_my_hours'] ?? 0);
        $myMinutes = (int)($_POST['plugin_efforttracker_my_minutes'] ?? 0);
        $myTime = $myHours + ($myMinutes / 60);

        if ($myTime <= 0) {
             Session::addMessageAfterRedirect(
                __('Efor süresi 0 olamaz! Lütfen Saat veya Dakika alanını doldurunuz.', 'efforttracker'),
                true,
                ERROR
            );
            // GLPI'da kaydı gerçekten durdurmak için input'u false yapmalıyız
            $item->input = false;
            return;
        }

        $count = (int)$_POST['plugin_efforttracker_user_count'];
        if ($count > 0) {
            for ($i = 1; $i <= $count; $i++) {
                if (empty($_POST['plugin_efforttracker_extra_user_'.$i])) {
                    Session::addMessageAfterRedirect(
                        sprintf(__('Lütfen Ek Kisi %d icin kullanici seciniz!', 'efforttracker'), $i),
                        true,
                        ERROR
                    );
                    $item->input = false;
                    return;
                }
                $e_hours = (int)($_POST['plugin_efforttracker_extra_hours_'.$i] ?? 0);
                $e_mins = (int)($_POST['plugin_efforttracker_extra_minutes_'.$i] ?? 0);
                if (($e_hours + $e_mins) <= 0) {
                    Session::addMessageAfterRedirect(
                        sprintf(__('Ek Kisi %d için efor süresi 0 olamaz! Saat veya Dakika giriniz.', 'efforttracker'), $i),
                        true,
                        ERROR
                    );
                    $item->input = false;
                    return;
                }
            }
        }
        
        return true;
    }

    public static function saveEfforts(CommonDBTM $item) {
        if (!($item instanceof ITILSolution) && !($item instanceof ITILFollowup)) {
            return;
        }

        if (!isset($_POST['plugin_efforttracker_my_hours'])) {
            return;
        }

        $effort = new PluginEfforttrackerEffort();
        $ticket_id = isset($_POST['plugin_efforttracker_ticket_id']) ? intval($_POST['plugin_efforttracker_ticket_id']) : 0;
        $items_id = $item->getID(); // Eklenen Cozumun ID'si

        $myHours = (int)($_POST['plugin_efforttracker_my_hours'] ?? 0);
        $myMinutes = (int)($_POST['plugin_efforttracker_my_minutes'] ?? 0);
        $myTime = $myHours + ($myMinutes / 60);

        // Kendi (giris yapan kisinin) suresini kaydet
        if ($myTime > 0) {
            $effort->add([
                'items_id'       => $items_id,
                'itemtype'       => get_class($item),
                'tickets_id'     => $ticket_id,
                'users_id'       => Session::getLoginUserID(),
                'duration_hours' => floatval($myTime),
                'date_creation'  => $_SESSION["glpi_currenttime"],
                'is_main_user'   => 1
            ]);
        }

        // Ekstra kisilerin (varsa) suresini kaydet
        $count = (int)$_POST['plugin_efforttracker_user_count'];
        for ($i = 1; $i <= $count; $i++) {
            $extra_user_id = intval($_POST['plugin_efforttracker_extra_user_'.$i]);
            $e_hours = (int)($_POST['plugin_efforttracker_extra_hours_'.$i] ?? 0);
            $e_mins = (int)($_POST['plugin_efforttracker_extra_minutes_'.$i] ?? 0);
            $extra_time = $e_hours + ($e_mins / 60);
            
            if ($extra_user_id > 0 && $extra_time > 0) {
                $effort->add([
                    'items_id'       => $items_id,
                    'itemtype'       => get_class($item),
                    'tickets_id'     => $ticket_id,
                    'users_id'       => $extra_user_id,
                    'duration_hours' => $extra_time,
                    'date_creation'  => $_SESSION["glpi_currenttime"],
                    'is_main_user'   => 0
                ]);
            }
        }
    }
}
