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
 * 2.2.0: PrestaShop 8 and 9 compatibility.
 *
 * @param LaPosteSuivi $module
 * @return bool
 */
function upgrade_module_2_2_0($module)
{
    // The excluded order states were saved under a misspelled key.
    $excluded_states = Configuration::get('PLS_SELECTED_STATUS');
    if ($excluded_states !== false && !Configuration::get('LPS_SELECTED_STATUS')) {
        Configuration::updateValue('LPS_SELECTED_STATUS', $excluded_states);
    }
    Configuration::deleteByName('PLS_SELECTED_STATUS');

    // The cron task moved from functions/tracking.php to a module front controller.
    if (Db::getInstance()->executeS('SHOW TABLES LIKE "'._DB_PREFIX_.'cronjobs"')) {
        Db::getInstance()->update(
            'cronjobs',
            array('task' => pSQL(urlencode(LaPosteSuiviTools::getCronUrl()))),
            '`task` LIKE "%'.pSQL(urlencode('/lapostesuivi/functions/tracking.php')).'%"'
        );
    }

    // The module no longer creates its own SuperAdmin account: disable the one created by older versions.
    LaPosteSuiviEmployee::disableLegacyAccount();

    return $module->registerHooks();
}
