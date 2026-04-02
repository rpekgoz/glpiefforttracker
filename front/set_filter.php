<?php
include("../../../inc/includes.php");
Session::checkLoginUser();

$entity_id = $_GET['id'] ?? 0;
$_SESSION['efforttracker_filters'][$entity_id] = [
    'period'         => $_GET['period'] ?? 'all',
    'date_start'     => $_GET['date_start'] ?? date('Y-m-01'),
    'date_end'       => $_GET['date_end'] ?? date('Y-m-t'),
    'filter_user_id' => $_GET['filter_user_id'] ?? 0,
    'filter_cat_id'  => $_GET['filter_cat_id'] ?? 0,
    'filter_ent_id'  => $_GET['filter_ent_id'] ?? 0,
    'pdf_lang'       => $_GET['pdf_lang'] ?? 'tr'
];

$tab = $_GET['_glpi_tab'] ?? 'PluginEfforttrackerEntity$1';
Html::redirect($CFG_GLPI['root_doc'] . '/front/entity.form.php?id=' . $entity_id . '&_glpi_tab=' . $tab);
