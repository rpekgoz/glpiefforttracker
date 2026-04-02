<?php
function plugin_efforttracker_install() {
    global $DB;

    $migration = new Migration(PLUGIN_EFFORTTRACKER_VERSION);
    $table = 'glpi_plugin_efforttracker_efforts';

    if (!$DB->tableExists($table)) {
        $query = "CREATE TABLE `$table` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `items_id` int(11) NOT NULL DEFAULT '0' COMMENT 'ITILSolution ID',
            `itemtype` varchar(100) NOT NULL DEFAULT 'ITILSolution',
            `tickets_id` int(11) NOT NULL DEFAULT '0',
            `users_id` int(11) NOT NULL DEFAULT '0',
            `duration_hours` decimal(6,2) NOT NULL DEFAULT '0.00',
            `date_creation` timestamp NULL DEFAULT NULL,
            `is_main_user` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            KEY `items_id` (`items_id`),
            KEY `itemtype` (`itemtype`),
            KEY `tickets_id` (`tickets_id`),
            KEY `users_id` (`users_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $DB->doQuery($query);
    }

    return true;
}

function plugin_efforttracker_uninstall() {
    global $DB;
    $table = 'glpi_plugin_efforttracker_efforts';
    if ($DB->tableExists($table)) {
        $migration = new Migration(PLUGIN_EFFORTTRACKER_VERSION);
        $migration->dropTable($table);
    }
    return true;
}
