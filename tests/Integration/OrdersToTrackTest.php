<?php

require_once __DIR__.'/IntegrationTestCase.php';

class OrdersToTrackTest extends IntegrationTestCase
{
    public function testOrderWithTrackingNumberIsTracked()
    {
        $this->prepareOrder('8K 0000 9775 862', (int)Configuration::get('PS_OS_SHIPPING'));

        $orders = LaPosteSuiviWebService::getOrdersToTrack();

        $this->assertArrayHasKey(self::$id_order, $orders);
        $this->assertSame('8K00009775862', $orders[self::$id_order], 'Spaces of the tracking number are removed.');
    }

    public function testOrderWithoutTrackingNumberIsNotTracked()
    {
        $this->prepareOrder('', (int)Configuration::get('PS_OS_SHIPPING'));

        $this->assertArrayNotHasKey(self::$id_order, LaPosteSuiviWebService::getOrdersToTrack());
    }

    public function testCarrierNotSelectedIsNotTracked()
    {
        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_SHIPPING'));
        Configuration::updateValue('LPS_SELECTED_CARRIERS', serialize(array(self::$id_carrier_reference + 1000)));

        $this->assertArrayNotHasKey(self::$id_order, LaPosteSuiviWebService::getOrdersToTrack());
    }

    public function testNoCarrierSelectedTracksNothing()
    {
        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_SHIPPING'));
        Configuration::updateValue('LPS_SELECTED_CARRIERS', '');

        $this->assertSame(array(), LaPosteSuiviWebService::getOrdersToTrack());
    }

    public function testDeliveredAndExcludedStatesAreNotTracked()
    {
        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_DELIVERED'));
        $this->assertArrayNotHasKey(self::$id_order, LaPosteSuiviWebService::getOrdersToTrack());

        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_CANCELED'));
        Configuration::updateValue('LPS_SELECTED_STATUS', serialize(array((int)Configuration::get('PS_OS_CANCELED'))));
        $this->assertArrayNotHasKey(self::$id_order, LaPosteSuiviWebService::getOrdersToTrack());
    }

    public function testOldOrderIsNotTracked()
    {
        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_SHIPPING'));
        Db::getInstance()->update(
            'orders',
            array('date_add' => date('Y-m-d H:i:s', strtotime('-30 days'))),
            '`id_order` = '.(int)self::$id_order
        );

        $this->assertArrayNotHasKey(self::$id_order, LaPosteSuiviWebService::getOrdersToTrack());
    }

    public function testMostRecentOrderCarrierWins()
    {
        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_SHIPPING'));

        $order_carrier = new OrderCarrier((int)Db::getInstance()->getValue(
            'SELECT `id_order_carrier` FROM `'._DB_PREFIX_.'order_carrier` WHERE `id_order` = '.(int)self::$id_order
        ));
        $order_carrier->id = null;
        $order_carrier->tracking_number = 'LU680211095FR';
        $order_carrier->add();

        try {
            $orders = LaPosteSuiviWebService::getOrdersToTrack();
            $this->assertSame('LU680211095FR', $orders[self::$id_order]);
        } finally {
            $order_carrier->delete();
        }
    }
}
