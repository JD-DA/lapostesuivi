<?php
/**
 * @author    debuss-a <alexandre@common-services.com>
 * @copyright Copyright (c) 2018 Common-Services
 * @license   CC BY-SA 4.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Class LaPosteSuiviWebService
 */
class LaPosteSuiviWebService extends ObjectModel
{

    const ENDPOINT = 'https://api.laposte.fr';

    const USER_AGENT = 'Mozilla/5.0 (Windows; U; Windows NT 5.1; en-US; rv:1.8.1.1) Gecko/20061204 Firefox/2.0.0.1';

    const LANG_FR = 'fr_FR';
    const LANG_DE = 'de_DE';
    const LANG_EN = 'en_GB';
    const LANG_ES = 'es_ES';
    const LANG_IT = 'it_IT';
    const LANG_NL = 'nl_NL';

    public $id_lapostesuivi;
    public $code;
    public $type;
    public $status;
    public $message;
    public $link;
    public $date;
    public $date_add;
    public $date_upd;

    public $tracking_number;

    public static $definition = array(
        'table' => 'lapostesuivi',
        'primary' => 'id_lapostesuivi',
        'fields' => array(
            'code' => array('type' => self::TYPE_STRING),
            'type' => array('type' => self::TYPE_STRING),
            'status' => array('type' => self::TYPE_STRING),
            'message' => array('type' => self::TYPE_STRING),
            'link' => array('type' => self::TYPE_STRING),
            'date' => array('type' => self::TYPE_STRING),
            'date_add' => array('type' => self::TYPE_DATE, 'validate' => 'isDate', 'copy_post' => false),
            'date_upd' => array('type' => self::TYPE_DATE, 'validate' => 'isDate', 'copy_post' => false),
        )
    );

    /**
     * LaPosteSuiviWebService constructor.
     *
     * @param null $id_lapostesuivi
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function __construct($id_lapostesuivi = null)
    {
        parent::__construct($id_lapostesuivi);
    }

    /**
     * @param string $tracking_number
     * @return LaPosteSuiviWebService
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public static function getInstanceFromTrackingNumber($tracking_number)
    {
        $id_lapostesuivi = (int)Db::getInstance()->getValue(
            'SELECT `id_lapostesuivi`
            FROM `'._DB_PREFIX_.'lapostesuivi`
            WHERE `code` = "'.pSQL($tracking_number).'"'
        );

        if ($id_lapostesuivi) {
            return new self($id_lapostesuivi);
        }

        $tracking = new self();
        $tracking->code = $tracking_number;

        return $tracking;
    }

    /* -----------------------------------------------------------------------------------------------------------------
     | API V2 (the v1 API has been shut down by La Poste)
     ---------------------------------------------------------------------------------------------------------------- */

    /**
     * @param LaPosteSuiviApiRequest $request
     * @return LaPosteSuiviApiResponse|null
     * @throws Exception
     */
    public static function callV2($request)
    {
        $responses = self::callMultipleV2(array($request));

        return $responses ? reset($responses) : null;
    }

    /**
     * Call the API for each request, in parallel. A failing request returns a Response with an error return code,
     * it never stops the other ones.
     *
     * @param LaPosteSuiviApiRequest[] $requests
     * @return LaPosteSuiviApiResponse[] Same keys as $requests
     * @throws Exception When the API key is missing
     */
    public static function callMultipleV2($requests)
    {
        $x_okapi_key = Configuration::get('LPS_X_OKAPI_KEY');
        if (!$x_okapi_key) {
            throw new Exception('Missing X-Okapi-Key.');
        }

        if (!is_array($requests) || !count($requests)) {
            return array();
        }

        $results = array();

        // Small batches to stay polite with the API.
        foreach (array_chunk($requests, 10, true) as $chunk) {
            $multi_curl = array();
            $curl = curl_multi_init();

            foreach ($chunk as $id => $request) {
                $multi_curl[$id] = curl_init();

                curl_setopt_array($multi_curl[$id], array(
                    CURLOPT_USERAGENT => self::USER_AGENT,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_TIMEOUT => 30,
                    CURLOPT_URL => sprintf(
                        '%s/suivi/v2/idships/%s?lang=%s',
                        self::ENDPOINT,
                        rawurlencode($request->getId()),
                        $request->getLang()
                    ),
                    CURLOPT_HTTPHEADER => array(
                        'X-Okapi-Key: '.$x_okapi_key,
                        'Accept: application/json',
                        'X-Forwarded-For: '.$request->getIpAddress(),
                    ),
                ));

                curl_multi_add_handle($curl, $multi_curl[$id]);
            }

            do {
                $status = curl_multi_exec($curl, $running);
                if ($running) {
                    curl_multi_select($curl);
                }
            } while ($running && $status == CURLM_OK);

            // curl_error() is empty for handles run by curl_multi, read the transfer results instead.
            $errors = array();
            while ($info = curl_multi_info_read($curl)) {
                if ($info['result'] !== CURLE_OK) {
                    $errors[(int)array_search($info['handle'], $multi_curl, true)] = curl_strerror($info['result']);
                }
            }

            foreach ($multi_curl as $id => $ch) {
                $results[$id] = array(
                    'body' => curl_multi_getcontent($ch),
                    'http_code' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE),
                    'error' => isset($errors[$id]) ? 'cURL error: '.$errors[$id] : curl_error($ch),
                );

                curl_multi_remove_handle($curl, $ch);
                curl_close($ch);
            }

            curl_multi_close($curl);
        }

        $responses = array();

        foreach ($results as $id => $result) {
            $response = new LaPosteSuiviApiResponse();
            $data = json_decode((string)$result['body'], true);

            if (!is_array($data)) {
                $response->setReturnCode($result['http_code'] ?: 0);
                $response->setReturnMessage(
                    $result['error'] ?: 'Invalid response from the API (HTTP '.$result['http_code'].').'
                );
                $responses[$id] = $response;
                continue;
            }

            foreach ($data as $parameter => $value) {
                $setter = 'set'.ucfirst($parameter);
                if (method_exists($response, $setter)) {
                    $response->{$setter}($value);
                }
            }

            if (!$response->getReturnCode()) {
                $response->setReturnCode($result['http_code']);
            }

            if (!$response->getIdShip() && $response->getShipment()) {
                $response->setIdShip($response->getShipment()->getIdShip());
            }

            $responses[$id] = $response;
        }

        return $responses;
    }

    /**
     * True when this tracking number was never tracked, or not during the last X hours.
     *
     * @param int $hours
     * @return bool
     */
    public function needsRefresh($hours = 4)
    {
        if (!Validate::isLoadedObject($this)) {
            return true;
        }

        return strtotime($this->date_upd) < time() - max(1, (int)$hours) * 3600;
    }

    /**
     * Orders to track: placed with a selected carrier, recent enough, with a tracking number, and not in an
     * excluded or "delivered" order state.
     *
     * @return array id_order => tracking number
     * @throws PrestaShopDatabaseException
     */
    public static function getOrdersToTrack()
    {
        $carriers_references = Tools::unSerialize(Configuration::get('LPS_SELECTED_CARRIERS'));
        $deadline = (int)Configuration::get('LPS_TRACKING_DEADLINE');

        if (!is_array($carriers_references) || !count($carriers_references)) {
            return array();
        }

        $excluded_states = Tools::unSerialize(Configuration::get('LPS_SELECTED_STATUS'));
        $excluded_states = is_array($excluded_states) ? array_map('intval', $excluded_states) : array();
        if ((int)Configuration::get('LPS_DELIVERED_ORDER_STATE')) {
            $excluded_states[] = (int)Configuration::get('LPS_DELIVERED_ORDER_STATE');
        }

        // Since PrestaShop 1.7.7 the tracking number only lives in order_carrier (orders.shipping_number is gone
        // in PrestaShop 8). Keep the most recent order_carrier of each order.
        $rows = Db::getInstance()->executeS(
            'SELECT o.`id_order`, oc.`tracking_number`
            FROM `'._DB_PREFIX_.'orders` o
            INNER JOIN `'._DB_PREFIX_.'carrier` c ON (c.`id_carrier` = o.`id_carrier`)
            INNER JOIN `'._DB_PREFIX_.'order_carrier` oc ON (oc.`id_order_carrier` = (
                SELECT MAX(oc2.`id_order_carrier`)
                FROM `'._DB_PREFIX_.'order_carrier` oc2
                WHERE oc2.`id_order` = o.`id_order`
                AND oc2.`tracking_number` != ""
            ))
            WHERE c.`id_reference` IN ('.implode(', ', array_map('intval', $carriers_references)).')
            AND o.`date_add` > DATE_ADD(NOW(), INTERVAL - '.max(7, $deadline).' DAY)
            '.(count($excluded_states) ? 'AND o.`current_state` NOT IN ('.implode(', ', $excluded_states).')' : '').'
            '.Shop::addSqlRestriction(false, 'o').'
            ORDER BY o.`id_order`'
        );

        $orders = array();
        foreach ((array)$rows as $row) {
            $orders[(int)$row['id_order']] = str_replace(' ', '', $row['tracking_number']);
        }

        return $orders;
    }

    /**
     * Old tracking URL is not working anymore.
     * If it is returned by the web service then replace it by the new one.
     */
    protected function fixTrackingLink()
    {
        if (strpos($this->link, 'http://www.colissimo.fr/portail_colissimo/suivre.do?colispart=') !== false) {
            $this->link = str_replace(
                'http://www.colissimo.fr/portail_colissimo/suivre.do?colispart=',
                'https://www.laposte.fr/particulier/outils/suivre-vos-envois?code=',
                $this->link
            );
        }
    }

    /**
     * @see ObjectModel::add()
     * @param bool $auto_date
     * @param bool $null_values
     * @return bool
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function add($auto_date = true, $null_values = false)
    {
        $this->fixTrackingLink();

        return parent::add($auto_date, $null_values);
    }

    /**
     * @see ObjectModel::update()
     * @param bool $null_values
     * @return bool
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function update($null_values = false)
    {
        $this->fixTrackingLink();

        return parent::update($null_values);
    }
}
