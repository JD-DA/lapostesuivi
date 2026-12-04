<?php
/**
 * @author    debuss-a <alexandre@common-services.com>
 * @copyright Copyright (c) 2018 Common-Services
 * @license   CC BY-SA 4.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

if (!function_exists('laPosteSuiviAutoLoader')) {
    /**
     * Load the classes of the module from a fixed class map.
     *
     * @param string $class_name
     */
    function laPosteSuiviAutoLoader($class_name)
    {
        static $class_map = array(
            'LaPosteSuiviConstantInterface' => 'interfaces/LaPosteSuiviConstantInterface.php',
            'LaPosteSuiviEmployee' => 'classes/LaPosteSuiviEmployee.php',
            'LaPosteSuiviOrder' => 'classes/LaPosteSuiviOrder.php',
            'LaPosteSuiviOrderState' => 'classes/LaPosteSuiviOrderState.php',
            'LaPosteSuiviTab' => 'classes/LaPosteSuiviTab.php',
            'LaPosteSuiviTools' => 'classes/LaPosteSuiviTools.php',
            'LaPosteSuiviTracker' => 'classes/LaPosteSuiviTracker.php',
            'LaPosteSuiviWebService' => 'classes/LaPosteSuiviWebService.php',
            'LaPosteSuiviHooksHandler' => 'classes/handlers/LaPosteSuiviHooksHandler.php',
            'LaPosteSuiviConfigurationHandler' => 'classes/handlers/LaPosteSuiviConfigurationHandler.php',
            'LaPosteSuiviApiContextData' => 'classes/api/v2/LaPosteSuiviApiContextData.php',
            'LaPosteSuiviApiHydrator' => 'classes/api/v2/LaPosteSuiviApiHydrator.php',
            'LaPosteSuiviApiEvent' => 'classes/api/v2/LaPosteSuiviApiEvent.php',
            'LaPosteSuiviApiRequest' => 'classes/api/v2/LaPosteSuiviApiRequest.php',
            'LaPosteSuiviApiResponse' => 'classes/api/v2/LaPosteSuiviApiResponse.php',
            'LaPosteSuiviApiShipment' => 'classes/api/v2/LaPosteSuiviApiShipment.php',
            'LaPosteSuiviApiTimeline' => 'classes/api/v2/LaPosteSuiviApiTimeline.php',
        );

        if (isset($class_map[$class_name])) {
            require_once dirname(dirname(__FILE__)).'/'.$class_map[$class_name];
        }
    }

    spl_autoload_register('laPosteSuiviAutoLoader');
}
