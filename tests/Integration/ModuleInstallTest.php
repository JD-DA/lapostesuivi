<?php

require_once __DIR__.'/IntegrationTestCase.php';

class ModuleInstallTest extends IntegrationTestCase
{
    public function testModuleIsEnabled()
    {
        $this->assertTrue((bool)Module::isEnabled('lapostesuivi'));
        $this->assertInstanceOf('LaPosteSuivi', Module::getInstanceByName('lapostesuivi'));
    }

    public function testHooksAreRegistered()
    {
        $module = Module::getInstanceByName('lapostesuivi');

        foreach (array(
            'actionOrderGridDefinitionModifier',
            'actionOrderGridQueryBuilderModifier',
            'displayAdminOrderTabLink',
            'displayAdminOrderTabContent',
            'displayOrderDetail',
        ) as $hook_name) {
            $this->assertTrue((bool)$module->isRegisteredInHook($hook_name), $hook_name.' is not registered.');
        }

        foreach (array('displayAdminOrder', 'actionAdminOrdersListingFieldsModifier') as $hook_name) {
            $this->assertFalse((bool)$module->isRegisteredInHook($hook_name), $hook_name.' must no longer be registered.');
        }
    }

    public function testInstallCreatesTableTabAndToken()
    {
        $this->assertNotFalse(Db::getInstance()->executeS('SELECT 1 FROM `'._DB_PREFIX_.'lapostesuivi` LIMIT 1'));
        $this->assertGreaterThan(0, (int)Tab::getIdFromClassName('AdminOrdersLaPosteSuivi'));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string)Configuration::get('LPS_TOKEN'));
    }

    public function testCronUrlUsesTheFrontController()
    {
        $url = LaPosteSuiviTools::getCronUrl();

        $this->assertStringContainsString('lapostesuivi', $url);
        $this->assertStringContainsString('cron', $url);
        $this->assertStringContainsString('token='.Configuration::get('LPS_TOKEN'), $url);
        $this->assertStringNotContainsString('functions/', $url);
    }

    public function testInstallCreatesTheDeliveryIncidentOrderState()
    {
        $id_order_state = (int)Configuration::get('LPS_INCIDENT_ORDER_STATE');
        $order_state = new OrderState($id_order_state);

        $this->assertTrue(Validate::isLoadedObject($order_state));
        $this->assertSame('lapostesuivi', $order_state->module_name);
        $this->assertFalse((bool)$order_state->deleted);
        $this->assertFalse((bool)$order_state->send_email);
        $this->assertNotEquals((int)Configuration::get('PS_OS_DELIVERED'), $id_order_state);
    }

    public function testIncidentStateIsCreatedOnlyOnce()
    {
        $count = function () {
            return (int)Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `'._DB_PREFIX_.'order_state` WHERE `module_name` = "lapostesuivi" AND `deleted` = 0'
            );
        };
        $before = $count();

        // Upgrade script on a shop that already has the state, then on a shop where the setting was lost.
        $this->assertTrue(LaPosteSuiviOrderState::installIncidentState());
        Configuration::updateValue('LPS_INCIDENT_ORDER_STATE', '');
        $this->assertTrue(LaPosteSuiviOrderState::installIncidentState());

        $this->assertSame(1, $before);
        $this->assertSame(1, $count());
    }

    public function testMerchantChoiceIsKeptByTheUpgrade()
    {
        Configuration::updateValue('LPS_INCIDENT_ORDER_STATE', 0);
        $this->assertTrue(LaPosteSuiviOrderState::installIncidentState());
        $this->assertSame('0', (string)Configuration::get('LPS_INCIDENT_ORDER_STATE'));

        Configuration::updateValue('LPS_INCIDENT_ORDER_STATE', (int)Configuration::get('PS_OS_ERROR'));
        $this->assertTrue(LaPosteSuiviOrderState::installIncidentState());
        $this->assertSame((int)Configuration::get('PS_OS_ERROR'), (int)Configuration::get('LPS_INCIDENT_ORDER_STATE'));
    }
}
