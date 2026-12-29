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
 * Version 2.2.3: cancelled, refunded and payment error orders are not tracked when no order state was excluded yet.
 *
 * @param LaPosteSuivi $module
 * @return bool
 */
function upgrade_module_2_2_3($module)
{
    $excluded_states = Tools::unSerialize(Configuration::get('LPS_SELECTED_STATUS'));
    if (!is_array($excluded_states) || !count($excluded_states)) {
        Configuration::updateValue('LPS_SELECTED_STATUS', serialize(LaPosteSuiviTools::getDefaultExcludedStates()));
    }

    return true;
}
