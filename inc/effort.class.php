<?php
class PluginEfforttrackerEffort extends CommonDBTM {
    public static function getTypeName($nb = 0) {
        return _n('Tracker Effort', 'Tracker Efforts', $nb, 'efforttracker');
    }
}
