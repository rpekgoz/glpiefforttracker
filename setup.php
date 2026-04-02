<?php
define('PLUGIN_EFFORTTRACKER_VERSION', '1.0.0');
define("PLUGIN_EFFORTTRACKER_MIN_GLPI", "10.0.0");
define("PLUGIN_EFFORTTRACKER_MAX_GLPI", "11.0.99");

function plugin_init_efforttracker() {
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS['csrf_compliant']['efforttracker'] = true;

    if (Session::getLoginUserID()) {
        Plugin::registerClass('PluginEfforttrackerEffort');
        Plugin::registerClass('PluginEfforttrackerSolution');
        Plugin::registerClass('PluginEfforttrackerEntity', ['addtabon' => 'Entity']);
        Plugin::registerClass('PluginEfforttrackerTicket',  ['addtabon' => 'Ticket']);

        $PLUGIN_HOOKS['post_item_form']['efforttracker'] = [
            'PluginEfforttrackerSolution',
            'displayEffortForm',
        ];

        // pre_item_add for validations
        $PLUGIN_HOOKS['pre_item_add']['efforttracker'] = [
            'ITILSolution' => ['PluginEfforttrackerSolution', 'validateEfforts'],
            'ITILFollowup' => ['PluginEfforttrackerSolution', 'validateEfforts'],
        ];

        // item_add for saving plugin specific data
        $PLUGIN_HOOKS['item_add']['efforttracker'] = [
            'ITILSolution' => ['PluginEfforttrackerSolution', 'saveEfforts'],
            'ITILFollowup' => ['PluginEfforttrackerSolution', 'saveEfforts'],
        ];
    }
}

function plugin_version_efforttracker() {
    return [
        'name'           => 'Ultron ITSM Effort Tracker',
        'version'        => PLUGIN_EFFORTTRACKER_VERSION,
        'author'         => 'Ultron Bilişim',
        'license'        => 'GPLv3',
        'homepage'       => '',
        'requirements'   => [
            'glpi' => [
                'min' => PLUGIN_EFFORTTRACKER_MIN_GLPI,
                'max' => PLUGIN_EFFORTTRACKER_MAX_GLPI,
            ],
        ],
    ];
}

function plugin_efforttracker_check_prerequisites() {
    if (version_compare(GLPI_VERSION, PLUGIN_EFFORTTRACKER_MIN_GLPI, 'lt')) {
        echo "This plugin requires GLPI >= " . PLUGIN_EFFORTTRACKER_MIN_GLPI;
        return false;
    }
    return true;
}

function plugin_efforttracker_check_config() {
    return true;
}
