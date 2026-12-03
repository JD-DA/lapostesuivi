<?php

use PHPUnit\Framework\TestCase;

class ApiRequestTest extends TestCase
{
    public function testValidRequest()
    {
        $request = new LaPosteSuiviApiRequest('8K00009775862', 'en_GB', '10.0.0.1');

        $this->assertSame('8K00009775862', $request->getId());
        $this->assertSame('en_GB', $request->getLang());
        $this->assertSame('10.0.0.1', $request->getIpAddress());
    }

    public function testInvalidIpFallsBackToAValidOne()
    {
        $request = new LaPosteSuiviApiRequest('8K00009775862', 'fr_FR', 'not an ip');

        $this->assertNotFalse(filter_var($request->getIpAddress(), FILTER_VALIDATE_IP));
    }

    /**
     * @dataProvider invalidTrackingNumbers
     */
    public function testInvalidTrackingNumberIsRefused($tracking_number)
    {
        $this->expectException(InvalidArgumentException::class);

        new LaPosteSuiviApiRequest($tracking_number);
    }

    public function invalidTrackingNumbers()
    {
        return array(
            'too short' => array('8K000097'),
            'too long' => array('8K0000977586212345'),
            'not a string' => array(12345678901),
            'empty' => array(''),
        );
    }

    public function testUnsupportedLanguageIsRefused()
    {
        $this->expectException(InvalidArgumentException::class);

        new LaPosteSuiviApiRequest('8K00009775862', 'pt_PT');
    }
}
