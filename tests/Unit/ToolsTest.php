<?php

use PHPUnit\Framework\TestCase;

class ToolsTest extends TestCase
{
    public function testTrackingNumberWithoutSpaces()
    {
        $this->assertSame('8K00009775862', LaPosteSuiviTools::normalizeTrackingNumber(' 8K 0000 9775 862 '));
        $this->assertSame('LU680211095FR', LaPosteSuiviTools::normalizeTrackingNumber("LU680211095FR\n"));
        $this->assertSame('', LaPosteSuiviTools::normalizeTrackingNumber(null));
    }

    public function testHttpsLinkOfTheApiIsKept()
    {
        $link = 'https://www.laposte.fr/outils/suivre-vos-envois?code=8K00009775862';

        $this->assertSame($link, LaPosteSuiviTools::sanitizeTrackingLink($link, '8K00009775862'));
    }

    /**
     * @dataProvider unsafeLinks
     */
    public function testUnsafeLinkIsReplacedByTheLaPosteTrackingPage($link)
    {
        $this->assertSame(
            'https://www.laposte.fr/outils/suivre-vos-envois?code=8K00009775862',
            LaPosteSuiviTools::sanitizeTrackingLink($link, '8K00009775862')
        );
    }

    public function unsafeLinks()
    {
        return array(
            'empty' => array(''),
            'null' => array(null),
            'javascript' => array('javascript:alert(1)'),
            'data' => array('data:text/html,<script>alert(1)</script>'),
            'html in the URL' => array('https://example.com/"><script>'),
            'relative' => array('//example.com'),
        );
    }

    public function testTokenIsRandom()
    {
        $token = LaPosteSuiviTools::generateToken();

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $token);
        $this->assertNotSame($token, LaPosteSuiviTools::generateToken());
    }
}
