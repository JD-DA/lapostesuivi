<?php

require_once __DIR__.'/IntegrationTestCase.php';

/**
 * Calls the cron task through the web server, like a real cron job.
 */
class CronControllerTest extends IntegrationTestCase
{
    /**
     * @param array $params
     * @return array [http code, body]
     */
    private function get(array $params)
    {
        $url = 'http://127.0.0.1/index.php?'.http_build_query(array_merge(
            array('fc' => 'module', 'module' => 'lapostesuivi', 'controller' => 'cron'),
            $params
        ));

        $curl = curl_init($url);
        curl_setopt_array($curl, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTPHEADER => array('Host: '.Configuration::get('PS_SHOP_DOMAIN')),
            CURLOPT_PROXY => '',
        ));
        $body = (string)curl_exec($curl);
        $http_code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

        return array($http_code, $body);
    }

    public function testWrongTokenIsRefused()
    {
        list($http_code, $body) = $this->get(array('token' => 'wrong'));

        $this->assertSame(403, $http_code, $body);
        $this->assertStringContainsString('Wrong token', $body);
    }

    public function testMissingTokenIsRefused()
    {
        list($http_code) = $this->get(array());

        $this->assertSame(403, $http_code);
    }

    public function testCronRunsWithoutOrderToTrack()
    {
        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_SHIPPING'));
        Configuration::updateValue('LPS_SELECTED_CARRIERS', '');

        list($http_code, $body) = $this->get(array('token' => Configuration::get('LPS_TOKEN')));

        $this->assertSame(200, $http_code, $body);
        $this->assertStringContainsString('No order to track.', $body);
        $this->assertStringContainsString('Tracking ended on', $body);
    }

    public function testCronDoesNotRunTwiceWithinFiveMinutes()
    {
        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_SHIPPING'));
        Configuration::updateValue('LPS_SELECTED_CARRIERS', '');

        list($http_code, $body) = $this->get(array('token' => Configuration::get('LPS_TOKEN')));
        $this->assertSame(200, $http_code, $body);

        Configuration::loadConfiguration();
        $this->assertGreaterThan(0, (int)Configuration::getGlobalValue('LPS_CRON_LAST_RUN'));

        list($http_code, $body) = $this->get(array('token' => Configuration::get('LPS_TOKEN')));
        $this->assertSame(429, $http_code, $body);
        $this->assertStringContainsString('less than 5 minutes ago', $body);
    }

    public function testWrongTokenDoesNotBlockTheNextRun()
    {
        $this->get(array('token' => 'wrong'));

        // Written by the web server, read it again from the database.
        Configuration::loadConfiguration();
        $this->assertSame(0, (int)Configuration::getGlobalValue('LPS_CRON_LAST_RUN'));
    }

    /**
     * Calls the real API. Without a valid key (CI) the order is skipped with an error code, which must not break the
     * cron task.
     */
    public function testCronTracksAnOrderThroughTheApi()
    {
        $this->prepareOrder('8K00009775862', (int)Configuration::get('PS_OS_SHIPPING'));
        if (!Configuration::get('LPS_X_OKAPI_KEY')) {
            Configuration::updateValue('LPS_X_OKAPI_KEY', str_repeat('0', 64));
        }

        list($http_code, $body) = $this->get(array('token' => Configuration::get('LPS_TOKEN')));

        $this->assertSame(200, $http_code, $body);
        $this->assertStringContainsString('> Order #'.self::$id_order.' - tracking number 8K00009775862', $body);
        $this->assertStringContainsString('Tracking ended on', $body);
        $this->assertStringNotContainsString('Fatal', $body);
    }
}
