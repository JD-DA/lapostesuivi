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
 * Class LaPosteSuiviEmployee
 *
 * Up to version 2.1, the module created an active SuperAdmin account (no-reply-XXXX@lapostesuivi.fr) to change the
 * order states. Since 2.2 the merchant picks an existing employee in the configuration; this class only cleans up
 * that legacy account.
 */
class LaPosteSuiviEmployee extends Employee implements LaPosteSuiviConstantInterface
{

    const LEGACY_EMAIL_PATTERN = 'no-reply-%@lapostesuivi.fr';

    /**
     * @return int[]
     */
    protected static function getLegacyAccountIds()
    {
        return array_map('intval', LaPosteSuiviTools::arrayColumn((array)Db::getInstance()->executeS(
            'SELECT `id_employee`
            FROM `'._DB_PREFIX_.'employee`
            WHERE `email` LIKE "'.pSQL(self::LEGACY_EMAIL_PATTERN).'"'
        ), 'id_employee'));
    }

    /**
     * Disable the legacy account (upgrade) so nobody can log in with it, and stop using it for the cron task.
     *
     * @return bool
     */
    public static function disableLegacyAccount()
    {
        $ids = self::getLegacyAccountIds();
        if (!count($ids)) {
            return true;
        }

        if (in_array((int)Configuration::get('LPS_EMPLOYEE_ID'), $ids)) {
            Configuration::updateValue('LPS_EMPLOYEE_ID', 0);
        }

        return Db::getInstance()->update(
            'employee',
            array('active' => 0),
            '`id_employee` IN ('.implode(', ', $ids).')'
        );
    }

    /**
     * Delete the legacy account (uninstall).
     *
     * @return bool
     */
    public static function remove()
    {
        $success = true;

        foreach (self::getLegacyAccountIds() as $id_employee) {
            try {
                $employee = new Employee($id_employee);
                if (Validate::isLoadedObject($employee)) {
                    $success &= $employee->delete();
                }
            } catch (Exception $exception) {
                PrestaShopLogger::addLog('La Poste Suivi: '.$exception->getMessage(), 2);
            }
        }

        return (bool)$success;
    }
}
