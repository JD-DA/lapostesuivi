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
}
