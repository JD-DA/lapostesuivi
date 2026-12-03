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
 * 2.2.1: an order is delivered only on the events DI0 and DI1, the other final shipments are delivery incidents.
 * Create the order state "Delivery incident" and select it in the configuration.
 *
 * @param LaPosteSuivi $module
 * @return bool
 */
function upgrade_module_2_2_1($module)
{
    return LaPosteSuiviOrderState::installIncidentState();
}
