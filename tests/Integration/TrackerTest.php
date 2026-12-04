<?php

require_once __DIR__.'/IntegrationTestCase.php';

class TrackerTest extends IntegrationTestCase
{
    /**
     * @param string $tracking_number
     * @param LaPosteSuiviApiResponse $response
     * @return LaPosteSuiviTracker
     */
    private function process($tracking_number, LaPosteSuiviApiResponse $response)
    {
        $tracker = new LaPosteSuiviTracker();
        $tracker->processResponses(
            array(self::$id_order => $tracking_number),
            array(self::$id_order => $response),
            (int)Configuration::get('LPS_SHIPPED_ORDER_STATE'),
            (int)Configuration::get('LPS_DELIVERED_ORDER_STATE'),
            1,
            LaPosteSuiviTracker::getIncidentOrderState()
        );

        return $tracker;
    }

    public function testFinalShipmentWithoutDeliveryIsAnIncident()
    {
        // Sandbox 8K00009775862: isFinal true but the last event is ET3, customs duties refused.
        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_SHIPPING'));
        $id_incident = (int)Configuration::get('LPS_INCIDENT_ORDER_STATE');
        $this->assertGreaterThan(0, $id_incident);

        $log = implode("\n", $this->process('8K00009775862', $this->fixture('sandbox-final'))->getLog());

        $this->assertSame($id_incident, $this->currentState(), $log);
        $this->assertNotSame((int)Configuration::get('PS_OS_DELIVERED'), $this->currentState());
        $this->assertStringContainsString('Delivery incident', $log);
        $this->assertStringContainsString('Order state changed', $log);

        $tracking = LaPosteSuiviWebService::getInstanceFromTrackingNumber('8K00009775862');
        $this->assertTrue(Validate::isLoadedObject($tracking));
        $this->assertSame('ET3', $tracking->status);
        $this->assertSame('2021-11-27', $tracking->date);
        $this->assertSame('https://www.laposte.fr/outils/suivre-vos-envois?code=8K00009775862', $tracking->link);
    }

    public function testIncidentIsNotSetTwice()
    {
        $id_incident = (int)Configuration::get('LPS_INCIDENT_ORDER_STATE');
        $this->prepareOrder('8K00009775862', $id_incident);

        $log = implode("\n", $this->process('8K00009775862', $this->fixture('sandbox-final'))->getLog());

        $this->assertSame($id_incident, $this->currentState());
        $this->assertStringContainsString('already in the delivery incident state', $log);
        $this->assertSame(0, (int)Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `'._DB_PREFIX_.'order_history` WHERE `id_order` = '.(int)self::$id_order
        ));
    }

    public function testDeliveryAfterAnIncidentMovesTheOrderToDelivered()
    {
        $this->prepareOrder('6A12345678901', (int)Configuration::get('LPS_INCIDENT_ORDER_STATE'));

        $log = implode("\n", $this->process('6A12345678901', $this->fixture('future-api'))->getLog());

        $this->assertSame((int)Configuration::get('PS_OS_DELIVERED'), $this->currentState(), $log);
    }

    public function testIncidentWithoutIncidentStateNeverMovesTheOrderToDelivered()
    {
        Configuration::updateValue('LPS_INCIDENT_ORDER_STATE', 0);
        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_PAYMENT'));

        $log = implode("\n", $this->process('8K00009775862', $this->fixture('sandbox-final'))->getLog());

        $this->assertSame((int)Configuration::get('PS_OS_SHIPPING'), $this->currentState(), $log);
        $this->assertStringContainsString('Delivery incident', $log);
    }

    public function testShipmentInProgressMovesTheOrderToShipped()
    {
        $this->prepareOrder('LU680211095FR', (int)Configuration::get('PS_OS_PAYMENT'));

        $log = implode("\n", $this->process('LU680211095FR', $this->fixture('sandbox-in-progress'))->getLog());

        $this->assertSame((int)Configuration::get('PS_OS_SHIPPING'), $this->currentState(), $log);
        $this->assertSame('DR1', LaPosteSuiviWebService::getInstanceFromTrackingNumber('LU680211095FR')->status);
    }

    public function testShippedOrderIsNotChangedAgain()
    {
        $this->prepareOrder('LU680211095FR', (int)Configuration::get('PS_OS_SHIPPING'));

        $log = implode("\n", $this->process('LU680211095FR', $this->fixture('sandbox-in-progress'))->getLog());

        $this->assertStringContainsString('Order state unchanged', $log);
        $this->assertSame(0, (int)Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `'._DB_PREFIX_.'order_history` WHERE `id_order` = '.(int)self::$id_order
        ));
    }

    public function testDeliveredOrderNeverGoesBack()
    {
        $this->prepareOrder('LU680211095FR', (int)Configuration::get('PS_OS_DELIVERED'));

        $log = implode("\n", $this->process('LU680211095FR', $this->fixture('sandbox-in-progress'))->getLog());

        $this->assertSame((int)Configuration::get('PS_OS_DELIVERED'), $this->currentState());
        $this->assertStringContainsString('already delivered', $log);
    }

    public function testUnknownTrackingNumberChangesNothing()
    {
        $this->prepareOrder('XX000000000FR', (int)Configuration::get('PS_OS_SHIPPING'));

        $log = implode("\n", $this->process('XX000000000FR', $this->fixture('sandbox-not-found', 404))->getLog());

        $this->assertSame((int)Configuration::get('PS_OS_SHIPPING'), $this->currentState());
        $this->assertStringContainsString('Skipped: 104', $log);
        $this->assertFalse(Validate::isLoadedObject(LaPosteSuiviWebService::getInstanceFromTrackingNumber('XX000000000FR')));
    }

    public function testFutureApiFormatStillUpdatesTheOrder()
    {
        $this->prepareOrder('6A12345678901', (int)Configuration::get('PS_OS_SHIPPING'));

        $log = implode("\n", $this->process('6A12345678901', $this->fixture('future-api'))->getLog());

        $this->assertSame((int)Configuration::get('PS_OS_DELIVERED'), $this->currentState(), $log);
        $this->assertSame('DI1', LaPosteSuiviWebService::getInstanceFromTrackingNumber('6A12345678901')->status);
    }

    public function testRunWithoutOrderToTrack()
    {
        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_SHIPPING'));
        Configuration::updateValue('LPS_SELECTED_CARRIERS', '');

        $tracker = new LaPosteSuiviTracker();

        $this->assertTrue($tracker->run());
        $this->assertContains('No order to track.', $tracker->getLog());
    }

    public function testRunStopsWhenOrderStatesAreNotConfigured()
    {
        Configuration::updateValue('LPS_DELIVERED_ORDER_STATE', 0);

        $tracker = new LaPosteSuiviTracker();

        $this->assertFalse($tracker->run());
    }
}
