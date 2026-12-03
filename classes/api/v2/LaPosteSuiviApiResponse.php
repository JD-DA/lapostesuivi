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
 * Class LaPosteSuiviApiResponse
 */
class LaPosteSuiviApiResponse
{

    /** Outcome of the shipment, see getDeliveryStatus() */
    const STATUS_IN_PROGRESS = 'in_progress';
    const STATUS_DELIVERED = 'delivered';
    const STATUS_INCIDENT = 'incident';

    /**
     * Event codes of a shipment delivered to its recipient: DI0 (delivered in a batch) and DI1 (delivered).
     *
     * @var string[]
     */
    public static $delivered_event_codes = array('DI0', 'DI1');

    /**
     * Event codes of a shipment that will not reach its recipient without an action: returned to the sender (RE1),
     * not deliverable (ND1), held in customs (DO3), delivered back to the sender (DI2).
     *
     * @var string[]
     */
    public static $incident_event_codes = array('RE1', 'ND1', 'DO3', 'DI2');

    /** @var string */
    protected $lang;

    /** @var string */
    protected $scope;

    /** @var int */
    protected $return_code;

    /** @var string */
    protected $return_message;

    /** @var string */
    protected $id_ship;

    /** @var LaPosteSuiviApiShipment */
    protected $shipment;

    /**
     * @return string
     */
    public function getLang()
    {
        return $this->lang;
    }

    /**
     * @param string $lang
     */
    public function setLang($lang)
    {
        $this->lang = $lang;
    }

    /**
     * @return string
     */
    public function getScope()
    {
        return $this->scope;
    }

    /**
     * @param string $scope
     */
    public function setScope($scope)
    {
        $this->scope = $scope;
    }

    /**
     * @return int
     */
    public function getReturnCode()
    {
        return $this->return_code;
    }

    /**
     * @param int $return_code
     */
    public function setReturnCode($return_code)
    {
        $this->return_code = (int)$return_code;
    }

    /**
     * @return string
     */
    public function getReturnMessage()
    {
        return $this->return_message;
    }

    /**
     * @param $return_message
     */
    public function setReturnMessage($return_message)
    {
        $this->return_message = $return_message;
    }

    /**
     * @return string
     */
    public function getIdShip()
    {
        return $this->id_ship;
    }

    /**
     * @param string $id_ship
     */
    public function setIdShip($id_ship)
    {
        $this->id_ship = $id_ship;
    }

    /**
     * @return LaPosteSuiviApiShipment
     */
    public function getShipment()
    {
        return $this->shipment;
    }

    /**
     * @param array $data
     */
    public function setShipment($data)
    {
        $this->shipment = is_array($data) ?
            LaPosteSuiviApiHydrator::hydrate(new LaPosteSuiviApiShipment(), $data) :
            null;
    }

    /**
     * Build a response from a raw HTTP answer of the API.
     *
     * @param string|null $body JSON body
     * @param int $http_code
     * @param string $error Transfer error (cURL)
     * @return LaPosteSuiviApiResponse
     */
    public static function fromHttp($body, $http_code = 0, $error = '')
    {
        $response = new self();
        $data = json_decode((string)$body, true);

        if (!is_array($data)) {
            $response->setReturnCode($http_code ?: 0);
            $response->setReturnMessage($error ?: 'Invalid response from the API (HTTP '.(int)$http_code.').');

            return $response;
        }

        LaPosteSuiviApiHydrator::hydrate($response, $data);

        if (!$response->getReturnCode()) {
            $response->setReturnCode($http_code);
        }

        if (!$response->getIdShip() && $response->getShipment()) {
            $response->setIdShip($response->getShipment()->getIdShip());
        }

        return $response;
    }

    /**
     * @return bool
     */
    public function hasError()
    {
        return !in_array($this->return_code, [200, 207]);
    }

    /**
     * True when the API found the shipment and returned at least one event.
     *
     * @return bool
     */
    public function isSuccessful()
    {
        return !$this->hasError() && $this->getLastEvent() !== null;
    }

    /**
     * Most recent dated event. The API returns events newest first, the first one wins when two have the same date.
     *
     * @return LaPosteSuiviApiEvent|null
     */
    public function getLastEvent()
    {
        if (!$this->shipment instanceof LaPosteSuiviApiShipment) {
            return null;
        }

        $last_event = null;
        foreach ($this->shipment->getEvent() as $event) {
            if (!$event->getDate() instanceof DateTime) {
                continue;
            }

            if ($last_event === null || $event->getDate() > $last_event->getDate()) {
                $last_event = $event;
            }
        }

        return $last_event;
    }

    /**
     * True when the API says the tracking of the shipment is over. It is not a delivery: a shipment refused at customs
     * or returned to the sender is final too.
     *
     * @return bool
     */
    public function isFinal()
    {
        return $this->shipment instanceof LaPosteSuiviApiShipment && $this->shipment->isIsFinal();
    }

    /**
     * True only when the last event is a delivery to the recipient (DI0 or DI1).
     *
     * @return bool
     */
    public function isDelivered()
    {
        return $this->lastEventCodeIn(self::$delivered_event_codes);
    }

    /**
     * True when the shipment is not delivered and either its last event is an incident (RE1, ND1, DO3, DI2) or the
     * API marked it as final.
     *
     * @return bool
     */
    public function hasIncident()
    {
        if (!$this->getLastEvent() || $this->isDelivered()) {
            return false;
        }

        return $this->isFinal() || $this->lastEventCodeIn(self::$incident_event_codes);
    }

    /**
     * @return string One of the STATUS_* constants
     */
    public function getDeliveryStatus()
    {
        if ($this->isDelivered()) {
            return self::STATUS_DELIVERED;
        }

        return $this->hasIncident() ? self::STATUS_INCIDENT : self::STATUS_IN_PROGRESS;
    }

    /**
     * @param string[] $codes
     * @return bool
     */
    protected function lastEventCodeIn(array $codes)
    {
        $event = $this->getLastEvent();

        return $event !== null && in_array(strtoupper(trim((string)$event->getCode())), $codes, true);
    }

    /**
     * @return string
     */
    public function getTrackingUrl()
    {
        if ($this->shipment instanceof LaPosteSuiviApiShipment && $this->shipment->getUrl()) {
            return $this->shipment->getUrl();
        }

        return sprintf(
            'https://www.laposte.fr/outils/suivre-vos-envois?code=%s',
            urlencode($this->shipment instanceof LaPosteSuiviApiShipment ? $this->shipment->getIdShip() : $this->id_ship)
        );
    }

    /**
     * @return bool|DateTime
     */
    public function getPlannedDeliveryDate()
    {
        if (!$this->shipment instanceof LaPosteSuiviApiShipment) {
            return false;
        }

        foreach ($this->shipment->getTimeline() as $timeline) {
            if ($timeline->getId() == 5 && $timeline->getDate() instanceof DateTime) {
                return $timeline->getDate();
            }
        }

        return false;
    }

    /**
     * @return LaPosteSuiviApiEvent
     */
    public function getCurrentEvent()
    {
        return $this->getLastEvent();
    }
}
