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
 * Class LaPosteSuiviApiShipment
 */
class LaPosteSuiviApiShipment
{

    /** @var string */
    protected $id_ship;

    /** @var string */
    protected $url_detail;

    /** @var int */
    protected $holder;

    /** @var string */
    protected $product;

    /** @var bool */
    protected $is_final;

    /** @var DateTime */
    protected $entry_date;

    /** @var DateTime */
    protected $delivery_date;

    /** @var LaPosteSuiviApiTimeline[] */
    protected $timeline;

    /** @var LaPosteSuiviApiEvent[] */
    protected $event;

    /** @var LaPosteSuiviApiContextData */
    protected $context_data;

    /** @var string */
    protected $url;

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
     * @return string
     */
    public function getUrlDetail()
    {
        return $this->url_detail;
    }

    /**
     * @param string $url_detail
     */
    public function setUrlDetail($url_detail)
    {
        $this->url_detail = $url_detail;
    }

    /**
     * @return int
     */
    public function getHolder()
    {
        return $this->holder;
    }

    /**
     * @param int $holder
     */
    public function setHolder($holder)
    {
        $this->holder = $holder;
    }

    /**
     * @return string
     */
    public function getProduct()
    {
        return $this->product;
    }

    /**
     * @param string $product
     */
    public function setProduct($product)
    {
        $this->product = $product;
    }

    /**
     * @return bool
     */
    public function isIsFinal()
    {
        return $this->is_final;
    }

    /**
     * @param bool $is_final
     */
    public function setIsFinal($is_final)
    {
        $this->is_final = filter_var($is_final, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return DateTime
     */
    public function getEntryDate()
    {
        return $this->entry_date;
    }

    /**
     * @param string|DateTime|null $entry_date Invalid dates are stored as null
     */
    public function setEntryDate($entry_date)
    {
        $this->entry_date = LaPosteSuiviApiHydrator::toDateTime($entry_date);
    }

    /**
     * @return DateTime
     */
    public function getDeliveryDate()
    {
        return $this->delivery_date;
    }

    /**
     * @param string|DateTime|null $delivery_date Invalid dates are stored as null
     */
    public function setDeliveryDate($delivery_date)
    {
        $this->delivery_date = LaPosteSuiviApiHydrator::toDateTime($delivery_date);
    }

    /**
     * @return LaPosteSuiviApiTimeline[]
     */
    public function getTimeline()
    {
        return is_array($this->timeline) ? $this->timeline : array();
    }

    /**
     * @param array $data
     */
    public function setTimeline($data)
    {
        $this->timeline = LaPosteSuiviApiHydrator::hydrateList('LaPosteSuiviApiTimeline', $data);
    }

    /**
     * @return LaPosteSuiviApiEvent[]
     */
    public function getEvent()
    {
        return is_array($this->event) ? $this->event : array();
    }

    /**
     * @param array $data
     */
    public function setEvent($data)
    {
        $this->event = LaPosteSuiviApiHydrator::hydrateList('LaPosteSuiviApiEvent', $data);
    }

    /**
     * @return LaPosteSuiviApiContextData
     */
    public function getContextData()
    {
        return $this->context_data;
    }

    /**
     * @param array $data
     */
    public function setContextData($data)
    {
        $this->context_data = LaPosteSuiviApiHydrator::hydrate(new LaPosteSuiviApiContextData(), $data);
    }

    /**
     * @return string
     */
    public function getUrl()
    {
        return $this->url;
    }

    /**
     * @param string $url
     */
    public function setUrl($url)
    {
        $this->url = $url;
    }
}
