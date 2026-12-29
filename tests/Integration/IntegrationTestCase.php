<?php

use PHPUnit\Framework\TestCase;

/**
 * Base class of the tests that run inside an installed PrestaShop (see tests/README.md).
 */
abstract class IntegrationTestCase extends TestCase
{
    /** @var int */
    protected static $id_order;

    /** @var int */
    protected static $id_carrier_reference;

    protected function setUp(): void
    {
        if (!defined('_PS_ROOT_DIR_')) {
            $this->markTestSkipped('PS_ROOT_DIR is not set, integration tests need an installed PrestaShop.');
        }

        if (!Module::isInstalled('lapostesuivi')) {
            $this->fail('The module lapostesuivi is not installed in this PrestaShop.');
        }

        // Never send emails from the tests.
        Configuration::updateValue('PS_MAIL_METHOD', 3);

        // The cron task refuses to run twice within 5 minutes, the tests call it several times. The web server wrote
        // the value, this process may still have 0 in cache and updateValue() would then skip the write.
        Configuration::deleteByName('LPS_CRON_LAST_RUN');

        Configuration::updateValue('LPS_SHIPPED_ORDER_STATE', (int)Configuration::get('PS_OS_SHIPPING'));
        Configuration::updateValue('LPS_DELIVERED_ORDER_STATE', (int)Configuration::get('PS_OS_DELIVERED'));
        Configuration::updateValue('LPS_SELECTED_STATUS', serialize(array()));
        Configuration::updateValue('LPS_TRACKING_DEADLINE', 14);
        // The order state created by the module on installation, a test may set 0.
        Configuration::updateValue('LPS_INCIDENT_ORDER_STATE', '');
        LaPosteSuiviOrderState::installIncidentState();

        if (!self::$id_order) {
            // Demo order of the shop installation.
            self::$id_order = (int)Db::getInstance()->getValue(
                'SELECT `id_order` FROM `'._DB_PREFIX_.'orders` ORDER BY `id_order`'
            );
            if (!self::$id_order) {
                $this->markTestSkipped('No order in the shop, install PrestaShop with its demo data.');
            }

            $order = new Order(self::$id_order);
            self::$id_carrier_reference = (int)(new Carrier((int)$order->id_carrier))->id_reference;
        }
    }

    /**
     * Put the test order in a trackable situation: recent, with a tracking number, in the given state.
     *
     * @param string $tracking_number
     * @param int $id_order_state
     */
    protected function prepareOrder($tracking_number, $id_order_state)
    {
        $db = Db::getInstance();
        $id_order = (int)self::$id_order;

        $db->update('orders', array(
            'date_add' => date('Y-m-d H:i:s'),
            'current_state' => (int)$id_order_state,
        ), '`id_order` = '.$id_order);
        $db->delete('order_history', '`id_order` = '.$id_order);
        // Start without invoice, so changing the state generates it like on a new order.
        $db->execute(
            'DELETE oi, oit, oip
            FROM `'._DB_PREFIX_.'order_invoice` oi
            LEFT JOIN `'._DB_PREFIX_.'order_invoice_tax` oit ON (oit.`id_order_invoice` = oi.`id_order_invoice`)
            LEFT JOIN `'._DB_PREFIX_.'order_invoice_payment` oip ON (oip.`id_order_invoice` = oi.`id_order_invoice`)
            WHERE oi.`id_order` = '.$id_order
        );
        $db->update('orders', array('invoice_number' => 0, 'delivery_number' => 0), '`id_order` = '.$id_order);
        $db->update('order_carrier', array('tracking_number' => pSQL($tracking_number)), '`id_order` = '.$id_order);
        $db->delete('lapostesuivi');

        Configuration::updateValue('LPS_SELECTED_CARRIERS', serialize(array(self::$id_carrier_reference)));

        // The rows were changed directly in database, forget the objects PrestaShop keeps in memory.
        Cache::clean('objectmodel_*');
    }

    /**
     * @param string $name
     * @param int $http_code
     * @return LaPosteSuiviApiResponse
     */
    protected function fixture($name, $http_code = 200)
    {
        return LaPosteSuiviApiResponse::fromHttp(
            file_get_contents(LPS_TESTS_FIXTURES_DIR.'/'.$name.'.json'),
            $http_code
        );
    }

    /**
     * @return int
     */
    protected function currentState()
    {
        return (int)Db::getInstance()->getValue(
            'SELECT `current_state` FROM `'._DB_PREFIX_.'orders` WHERE `id_order` = '.(int)self::$id_order
        );
    }
}
