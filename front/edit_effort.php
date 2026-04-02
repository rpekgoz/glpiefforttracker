<?php
include("../../../inc/includes.php");
Session::checkLoginUser();
global $DB;

$effort_id = isset($_REQUEST['id']) ? intval($_REQUEST['id']) : 0;
$action    = $_POST['action'] ?? '';

if ($effort_id <= 0) {
    die("Hata: Geçersiz Efor ID");
}

$effort = new PluginEfforttrackerEffort();
if (!$effort->getFromDB($effort_id)) {
    die("Hata: Kayıt bulunamadı");
}

// Security Check: Only the worker or a superadmin can edit
if ($effort->fields['users_id'] != Session::getLoginUserID() && !Session::haveRight("config", UPDATE)) {
    die("Hata: Bu kaydı düzenleme yetkiniz yok.");
}

// --- HANDLE POST: SAVE CHANGES ---
if ($action === 'save') {
    $hours = (int)($_POST['hours'] ?? 0);
    $mins  = (int)($_POST['minutes'] ?? 0);
    $total = floatval($hours + ($mins / 60));

    if ($total <= 0) {
        die("Hata: Efor süresi 0 olamaz.");
    }

    $res = $effort->update([
        'id'             => $effort_id,
        'duration_hours' => $total
    ]);
    
    if ($res) {
        echo "SUCCESS";
    } else {
        echo "Hata: Kayıt güncellenemedi.";
    }
    exit;
}

die("Hata: Geçersiz işlem.");
