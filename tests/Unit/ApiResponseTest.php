<?php

use PHPUnit\Framework\TestCase;

/**
 * Parsing of the La Poste "Suivi" API v2 answers.
 */
class ApiResponseTest extends TestCase
{
    /**
     * @param string $name
     * @param int $http_code
     * @return LaPosteSuiviApiResponse
     */
    private function fixture($name, $http_code = 200)
    {
        return LaPosteSuiviApiResponse::fromHttp(
            file_get_contents(LPS_TESTS_FIXTURES_DIR.'/'.$name.'.json'),
            $http_code
        );
    }

    public function testFinalShipmentFromSandbox()
    {
        $response = $this->fixture('sandbox-final');

        $this->assertFalse($response->hasError());
        $this->assertTrue($response->isSuccessful());
        // Final for La Poste (customs duties refused), last event ET3: not delivered, a delivery incident.
        $this->assertTrue($response->isFinal());
        $this->assertFalse($response->isDelivered());
        $this->assertTrue($response->hasIncident());
        $this->assertSame(LaPosteSuiviApiResponse::STATUS_INCIDENT, $response->getDeliveryStatus());
        $this->assertSame('8K00009775862', $response->getIdShip());
        $this->assertSame('8K00009775862', $response->getShipment()->getIdShip());
        $this->assertSame('ET3', $response->getLastEvent()->getCode());
        $this->assertSame('2021-11-27', $response->getLastEvent()->getDate()->format('Y-m-d'));
        $this->assertSame('https://www.laposte.fr/outils/suivre-vos-envois?code=8K00009775862', $response->getTrackingUrl());
        $this->assertCount(5, $response->getShipment()->getTimeline());
        $this->assertCount(2, $response->getShipment()->getEvent());
        $this->assertSame('FR', $response->getShipment()->getContextData()->getArrivalCountry());
        $this->assertFalse($response->getPlannedDeliveryDate());
    }

    public function testShipmentInProgressFromSandbox()
    {
        $response = $this->fixture('sandbox-in-progress');

        $this->assertTrue($response->isSuccessful());
        $this->assertFalse($response->isDelivered());
        $this->assertFalse($response->hasIncident());
        $this->assertSame(LaPosteSuiviApiResponse::STATUS_IN_PROGRESS, $response->getDeliveryStatus());
        $this->assertSame('DR1', $response->getCurrentEvent()->getCode());
        $this->assertSame('LU680211095FR', $response->getIdShip());
    }

    public function testUnknownTrackingNumberFromSandbox()
    {
        $response = $this->fixture('sandbox-not-found', 404);

        $this->assertTrue($response->hasError());
        $this->assertFalse($response->isSuccessful());
        $this->assertFalse($response->isDelivered());
        $this->assertFalse($response->hasIncident());
        $this->assertSame(104, $response->getReturnCode());
        $this->assertNotEmpty($response->getReturnMessage());
        $this->assertNull($response->getShipment());
        $this->assertNull($response->getLastEvent());
        $this->assertFalse($response->getPlannedDeliveryDate());
        $this->assertStringContainsString('RB658828494MQ', $response->getTrackingUrl());
    }

    public function testNewKeysOfTheApiAreIgnored()
    {
        $response = $this->fixture('future-api');

        $this->assertTrue($response->isSuccessful());
        $this->assertTrue($response->isDelivered());
        $this->assertSame('DI1', $response->getLastEvent()->getCode());
        $this->assertCount(3, $response->getShipment()->getEvent());
        $this->assertCount(2, $response->getShipment()->getTimeline(), 'A timeline row that is not an object is skipped.');
        $this->assertSame('2026-11-28', $response->getPlannedDeliveryDate()->format('Y-m-d'));
        $this->assertSame('2026-11-26', $response->getShipment()->getEntryDate()->format('Y-m-d'));
        $this->assertSame('2026-11-28', $response->getShipment()->getDeliveryDate()->format('Y-m-d'));
        $this->assertSame(array('name' => 'Bureau de poste', 'type' => 'BPR'), $response->getShipment()->getContextData()->getRemovalPoint());
    }

    public function testValuesOfAnUnexpectedTypeDoNotBreakTheParsing()
    {
        $response = $this->fixture('malformed-api');

        $this->assertSame(200, $response->getReturnCode());
        $this->assertTrue($response->isSuccessful());
        $this->assertFalse($response->isDelivered(), '"false" as a string is not a final state.');
        $this->assertNull($response->getShipment()->getEntryDate(), 'An invalid date is stored as null.');
        $this->assertSame(array(), $response->getShipment()->getTimeline());
        $this->assertCount(2, $response->getShipment()->getEvent());
        $this->assertSame('ET2', $response->getLastEvent()->getCode(), 'Events without a valid date are ignored.');
        $this->assertInstanceOf('LaPosteSuiviApiContextData', $response->getShipment()->getContextData());
        $this->assertSame('6A12345678902', $response->getIdShip());
    }

    public function testLastEventIsTheMostRecentWhateverTheOrder()
    {
        $response = LaPosteSuiviApiResponse::fromHttp(json_encode(array(
            'returnCode' => 200,
            'shipment' => array(
                'idShip' => '6A12345678903',
                'event' => array(
                    array('code' => 'PC1', 'date' => '2026-11-26T08:00:00+01:00'),
                    array('code' => 'DI1', 'date' => '2026-11-28T11:42:00+01:00'),
                    array('code' => 'ET1', 'date' => '2026-11-27T08:00:00+01:00'),
                ),
            ),
        )), 200);

        $this->assertSame('DI1', $response->getLastEvent()->getCode());
    }

    /**
     * @dataProvider invalidBodies
     */
    public function testInvalidBodyGivesAnErrorResponse($body, $http_code, $error, $expected_code)
    {
        $response = LaPosteSuiviApiResponse::fromHttp($body, $http_code, $error);

        $this->assertTrue($response->hasError());
        $this->assertFalse($response->isSuccessful());
        $this->assertSame($expected_code, $response->getReturnCode());
        $this->assertNotEmpty($response->getReturnMessage());
        $this->assertNull($response->getLastEvent());
    }

    public function invalidBodies()
    {
        return array(
            'transfer error' => array(false, 0, 'cURL error: Timeout was reached', 0),
            'empty body' => array('', 502, '', 502),
            'html error page' => array('<html><body>Service Unavailable</body></html>', 503, '', 503),
            'json scalar' => array('"maintenance"', 500, '', 500),
        );
    }

    public function testShipmentWithoutEventIsNotSuccessful()
    {
        $response = LaPosteSuiviApiResponse::fromHttp('{"returnCode":200,"shipment":{"idShip":"6A12345678904","event":[]}}', 200);

        $this->assertFalse($response->hasError());
        $this->assertFalse($response->isSuccessful());
        $this->assertNull($response->getLastEvent());
    }

    public function testPartialContentIsNotAnError()
    {
        $response = LaPosteSuiviApiResponse::fromHttp('{"returnCode":207,"shipment":{"idShip":"6A12345678905","event":[{"code":"ET1","date":"2026-11-27T08:00:00+01:00"}]}}', 207);

        $this->assertTrue($response->isSuccessful());
    }

    /**
     * @param string $code Code of the last event
     * @param bool $is_final
     * @return LaPosteSuiviApiResponse
     */
    private function shipmentEndingWith($code, $is_final)
    {
        return LaPosteSuiviApiResponse::fromHttp(json_encode(array(
            'returnCode' => 200,
            'shipment' => array(
                'idShip' => '6A12345678906',
                'isFinal' => $is_final,
                'event' => array(
                    array('code' => $code, 'date' => '2026-11-28T11:42:00+01:00'),
                    array('code' => 'PC1', 'date' => '2026-11-26T08:00:00+01:00'),
                ),
            ),
        )), 200);
    }

    /**
     * @dataProvider deliveryStatuses
     */
    public function testDeliveryStatusDependsOnTheLastEvent($code, $is_final, $expected)
    {
        $response = $this->shipmentEndingWith($code, $is_final);

        $this->assertSame($expected, $response->getDeliveryStatus());
        $this->assertSame($expected == LaPosteSuiviApiResponse::STATUS_DELIVERED, $response->isDelivered());
        $this->assertSame($expected == LaPosteSuiviApiResponse::STATUS_INCIDENT, $response->hasIncident());
    }

    public function deliveryStatuses()
    {
        $delivered = LaPosteSuiviApiResponse::STATUS_DELIVERED;
        $incident = LaPosteSuiviApiResponse::STATUS_INCIDENT;
        $in_progress = LaPosteSuiviApiResponse::STATUS_IN_PROGRESS;

        return array(
            'DI1 final' => array('DI1', true, $delivered),
            'DI1 not final yet' => array('DI1', false, $delivered),
            'DI0 delivered in a batch' => array('DI0', true, $delivered),
            'lower case code' => array('di1', true, $delivered),
            'DI2 delivered to the sender' => array('DI2', true, $incident),
            'RE1 returned to the sender' => array('RE1', false, $incident),
            'RE1 final' => array('RE1', true, $incident),
            'ND1 not deliverable' => array('ND1', false, $incident),
            'DO3 held in customs' => array('DO3', false, $incident),
            'ET3 final (customs duties refused)' => array('ET3', true, $incident),
            'DI3 delayed but final' => array('DI3', true, $incident),
            'ET3 in progress' => array('ET3', false, $in_progress),
            'MD2 out for delivery' => array('MD2', false, $in_progress),
            'AG1 waiting at the post office' => array('AG1', false, $in_progress),
            'DO1 entering customs' => array('DO1', false, $in_progress),
            'PB1 problem in progress' => array('PB1', false, $in_progress),
        );
    }

    public function testDeliveryAfterAnIncidentIsDelivered()
    {
        $response = LaPosteSuiviApiResponse::fromHttp(json_encode(array(
            'returnCode' => 200,
            'shipment' => array(
                'idShip' => '6A12345678907',
                'isFinal' => true,
                'event' => array(
                    array('code' => 'DI1', 'date' => '2026-11-30T10:00:00+01:00'),
                    array('code' => 'ND1', 'date' => '2026-11-28T10:00:00+01:00'),
                ),
            ),
        )), 200);

        $this->assertTrue($response->isDelivered());
        $this->assertFalse($response->hasIncident());
    }
}
