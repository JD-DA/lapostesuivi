<?php
/**
 * @author    debuss-a <alexandre@common-services.com>
 * @copyright Copyright (c) 2018 Common-Services
 * @license   CC BY-SA 4.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
* In some cases you should not drop the tables.
* Maybe the merchant will just try to reset the module
* but does not want to loose all of the data associated to the module.
*/

$sql = array();

$sql[] = 'DROP TABLE IF EXISTS `'._DB_PREFIX_.'lapostesuivi`';

// The "cronjobs" module of PrestaShop is optional.
if (Db::getInstance()->executeS('SHOW TABLES LIKE "'._DB_PREFIX_.'cronjobs"')) {
    $sql[] = 'DELETE FROM `'._DB_PREFIX_.'cronjobs` WHERE `task` LIKE "%'.pSQL(urlencode('lapostesuivi')).'%"';
}

foreach ($sql as $query) {
    if (!Db::getInstance()->execute($query)) {
        return false;
    }
}
