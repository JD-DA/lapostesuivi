<?php

require_once __DIR__.'/IntegrationTestCase.php';

/**
 * Hardening of version 2.2.3: token renewal, default excluded states, tracking numbers with spaces.
 */
class SecurityTest extends IntegrationTestCase
{
    public function testNewTokenReplacesTheOldOne()
    {
        $old_token = (string)Configuration::get('LPS_TOKEN');

        $this->assertTrue(LaPosteSuiviTools::regenerateToken());

        $new_token = (string)Configuration::get('LPS_TOKEN');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $new_token);
        $this->assertNotSame($old_token, $new_token);
        $this->assertStringContainsString('token='.$new_token, LaPosteSuiviTools::getCronUrl());
    }

    public function testNewTokenUpdatesTheCronjobsTask()
    {
        if (!Db::getInstance()->executeS('SHOW TABLES LIKE "'._DB_PREFIX_.'cronjobs"')) {
            $this->markTestSkipped('The cronjobs module is not installed.');
        }

        $db = Db::getInstance();
        $db->insert('cronjobs', array(
            'description' => 'La Poste Suivi',
            'task' => pSQL(urlencode(LaPosteSuiviTools::getCronUrl())),
            'hour' => 0,
            'day' => -1,
            'month' => -1,
            'day_of_week' => -1,
            'one_shot' => 0,
            'active' => 1,
            'id_shop' => (int)Context::getContext()->shop->id,
            'id_shop_group' => (int)Context::getContext()->shop->id_shop_group,
        ));
        $id_cronjob = (int)$db->Insert_ID();

        try {
            LaPosteSuiviTools::regenerateToken();

            $task = urldecode((string)$db->getValue(
                'SELECT `task` FROM `'._DB_PREFIX_.'cronjobs` WHERE `id_cronjob` = '.$id_cronjob
            ));
            $this->assertStringContainsString('token='.Configuration::get('LPS_TOKEN'), $task);
        } finally {
            $db->delete('cronjobs', '`id_cronjob` = '.$id_cronjob);
        }
    }

    public function testCancelledRefundedAndPaymentErrorAreExcludedByDefault()
    {
        $states = LaPosteSuiviTools::getDefaultExcludedStates();

        $this->assertContains((int)Configuration::get('PS_OS_CANCELED'), $states);
        $this->assertContains((int)Configuration::get('PS_OS_REFUND'), $states);
        $this->assertContains((int)Configuration::get('PS_OS_ERROR'), $states);
    }

    public function testUpgradeExcludesTheDefaultStatesOnlyWhenNoneIsSet()
    {
        require_once _PS_MODULE_DIR_.'lapostesuivi/upgrade/upgrade-2.2.3.php';
        $module = Module::getInstanceByName('lapostesuivi');

        Configuration::updateValue('LPS_SELECTED_STATUS', serialize(array()));
        $this->assertTrue(upgrade_module_2_2_3($module));
        $this->assertEquals(
            LaPosteSuiviTools::getDefaultExcludedStates(),
            Tools::unSerialize(Configuration::get('LPS_SELECTED_STATUS'))
        );

        $merchant_choice = array((int)Configuration::get('PS_OS_CANCELED'));
        Configuration::updateValue('LPS_SELECTED_STATUS', serialize($merchant_choice));
        $this->assertTrue(upgrade_module_2_2_3($module));
        $this->assertEquals($merchant_choice, Tools::unSerialize(Configuration::get('LPS_SELECTED_STATUS')));
    }

    public function testTrackingNumberTypedWithSpacesIsFoundEverywhere()
    {
        $this->prepareOrder('8K 0000 9775 862', (int)Configuration::get('PS_OS_SHIPPING'));

        $orders = LaPosteSuiviWebService::getOrdersToTrack();
        $this->assertSame('8K00009775862', $orders[self::$id_order]);

        $order = new LaPosteSuiviOrder(self::$id_order);
        $this->assertSame('8K00009775862', $order->getOrderTrackingNumber());
    }

    public function testUnsafeLinkIsNeverSaved()
    {
        $tracking = new LaPosteSuiviWebService();
        $tracking->code = '8K00009775862';
        $tracking->type = 'Colis';
        $tracking->status = 'DI1';
        $tracking->message = 'Test';
        $tracking->link = 'javascript:alert(1)';
        $tracking->date = date('Y-m-d');
        $this->assertTrue($tracking->save());

        $saved = new LaPosteSuiviWebService((int)$tracking->id);
        $this->assertStringStartsWith('https://www.laposte.fr/', $saved->link);

        $tracking->delete();
    }
}
