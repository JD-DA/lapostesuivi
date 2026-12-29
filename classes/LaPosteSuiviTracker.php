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
 * Class LaPosteSuiviTracker
 *
 * Runs the tracking of the orders (cron task) and refreshes a single tracking number.
 * Every call goes through the La Poste "Suivi" API v2.
 */
class LaPosteSuiviTracker
{

    /** Minimum time between two runs of the cron task, in seconds. */
    const MIN_INTERVAL = 300;

    /**
     * Lock the tracking so two cron tasks never run at the same time.
     *
     * @return resource|false The lock to give to releaseLock(), false when another run holds it.
     */
    public static function acquireLock()
    {
        $dir = defined('_PS_CACHE_DIR_') && is_dir(_PS_CACHE_DIR_) && is_writable(_PS_CACHE_DIR_) ?
            _PS_CACHE_DIR_ : sys_get_temp_dir();
        $handle = @fopen(rtrim($dir, '/\\').'/lapostesuivi-cron.lock', 'c');

        // Without a lock file the tracking still runs, the minimum interval between two runs remains.
        if (!$handle) {
            return true;
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return false;
        }

        return $handle;
    }

    /**
     * @param resource|bool $lock
     */
    public static function releaseLock($lock)
    {
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @var string[] */
    protected $log = array();

    /**
     * @return string[]
     */
    public function getLog()
    {
        return $this->log;
    }

    /**
     * @param string $message
     */
    protected function log($message)
    {
        $this->log[] = $message;
    }

    /**
     * Track every order that needs to be tracked and update their order state.
     *
     * @return bool False if the tracking could not run at all.
     */
    public function run()
    {
        $this->log('Tracking started on: '.date('c'));

        LaPosteSuiviTools::cleanOldEntryInDb();

        $id_order_state_shipped = (int)Configuration::get('LPS_SHIPPED_ORDER_STATE');
        $id_order_state_delivered = (int)Configuration::get('LPS_DELIVERED_ORDER_STATE');
        if (!$id_order_state_shipped || !$id_order_state_delivered) {
            $this->log('Tracking cancelled: module configuration is not complete, order states need to be set.');

            return false;
        }

        $id_order_state_incident = self::getIncidentOrderState();

        $id_employee = $this->getEmployeeId();

        $orders = LaPosteSuiviWebService::getOrdersToTrack();
        if (!count($orders)) {
            $this->log('No order to track.');
            $this->log('Tracking ended on: '.date('c'));

            return true;
        }

        // Batches of 10 requests, at most one batch per second (API limit) and 30 seconds per batch.
        @set_time_limit(max(300, (int)ceil(count($orders) / 10) * 35));

        $requests = array();
        foreach ($orders as $id_order => $tracking_number) {
            try {
                $requests[$id_order] = new LaPosteSuiviApiRequest($tracking_number);
            } catch (InvalidArgumentException $exception) {
                $this->log('> Order #'.(int)$id_order.' skipped, invalid tracking number "'.$tracking_number.'".');
            }
        }

        try {
            $responses = LaPosteSuiviWebService::callMultipleV2($requests);
        } catch (Exception $exception) {
            $this->log('FATAL ERROR: '.$exception->getMessage());

            return false;
        }

        $this->processResponses(
            $orders,
            $responses,
            $id_order_state_shipped,
            $id_order_state_delivered,
            $id_employee,
            $id_order_state_incident
        );

        $this->log('');
        $this->log('Tracking ended on: '.date('c'));

        return true;
    }

    /**
     * Update the orders from the API responses.
     *
     * @param array $orders id_order => tracking number
     * @param LaPosteSuiviApiResponse[] $responses id_order => response
     * @param int $id_order_state_shipped
     * @param int $id_order_state_delivered
     * @param int $id_employee
     * @param int $id_order_state_incident 0 to leave the order state unchanged on a delivery incident
     */
    public function processResponses(
        array $orders,
        array $responses,
        $id_order_state_shipped,
        $id_order_state_delivered,
        $id_employee,
        $id_order_state_incident = 0
    ) {
        foreach ($responses as $id_order => $response) {
            if (!isset($orders[$id_order])) {
                continue;
            }

            $this->log('');
            $this->log('> Order #'.(int)$id_order.' - tracking number '.$orders[$id_order]);

            try {
                $this->handleResponse(
                    (int)$id_order,
                    $orders[$id_order],
                    $response,
                    $id_order_state_shipped,
                    $id_order_state_delivered,
                    $id_employee,
                    (int)$id_order_state_incident
                );
            } catch (Exception $exception) {
                // One failing order must not stop the tracking of the others.
                $this->log('  ERROR: '.$exception->getMessage());
            } catch (Error $error) {
                $this->log('  ERROR: '.$error->getMessage());
            }
        }
    }

    /**
     * @param int $id_order
     * @param string $tracking_number
     * @param LaPosteSuiviApiResponse $response
     * @param int $id_order_state_shipped
     * @param int $id_order_state_delivered
     * @param int $id_employee
     * @param int $id_order_state_incident
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    protected function handleResponse(
        $id_order,
        $tracking_number,
        LaPosteSuiviApiResponse $response,
        $id_order_state_shipped,
        $id_order_state_delivered,
        $id_employee,
        $id_order_state_incident = 0
    ) {
        if (!$response->isSuccessful()) {
            $this->log(sprintf(
                '  Skipped: %s - %s',
                $response->getReturnCode(),
                $response->getReturnMessage()
            ));

            return;
        }

        $event = $response->getLastEvent();
        $this->log('  '.$event->getDate()->format('d/m/Y').' - '.$event->getCode().' - '.$event->getLabel());

        self::saveResponse($response, $tracking_number);

        $order = new LaPosteSuiviOrder($id_order);
        if (!Validate::isLoadedObject($order)) {
            $this->log('  Unable to load the order, its state cannot be changed.');

            return;
        }

        $current_state = (int)$order->current_state;

        // Never go back: a delivered order stays delivered.
        if ($current_state == $id_order_state_delivered) {
            $this->log('  Order already delivered, nothing to do.');

            return;
        }

        $status = $response->getDeliveryStatus();

        if ($status == LaPosteSuiviApiResponse::STATUS_INCIDENT) {
            $this->log('  Delivery incident: the shipment is '.
                ($response->isFinal() ? 'marked as final by La Poste' : 'blocked').
                ' but it has not been delivered to the recipient.');
        }

        if ($status == LaPosteSuiviApiResponse::STATUS_DELIVERED) {
            $new_state = $id_order_state_delivered;
        } elseif ($status == LaPosteSuiviApiResponse::STATUS_INCIDENT && $id_order_state_incident) {
            if ($current_state == $id_order_state_incident) {
                $this->log('  Order already in the delivery incident state, nothing to do.');

                return;
            }

            $new_state = $id_order_state_incident;
        } elseif ($id_order_state_incident && $current_state == $id_order_state_incident) {
            // The merchant follows up the incident: only a delivery takes the order out of this state.
            $this->log('  Order state unchanged (delivery incident).');

            return;
        } elseif ($current_state != $id_order_state_shipped && !$this->hasBeenInState($id_order, $id_order_state_shipped)) {
            $new_state = $id_order_state_shipped;
        } else {
            $this->log('  Order state unchanged.');

            return;
        }

        // Generating the invoice of the new state needs a currency. A front controller has one, a script may not.
        $context = Context::getContext();
        if (!isset($context->currency) || !Validate::isLoadedObject($context->currency)) {
            $context->currency = new Currency((int)$order->id_currency);
        }

        $email_sent = $order->setCurrentState($new_state, $id_employee);

        // setCurrentState() returns the result of the email, check the state itself.
        $order = new LaPosteSuiviOrder($id_order);
        if ((int)$order->current_state != $new_state) {
            $this->log('  ERROR: unable to change the order state to #'.$new_state.'.');
        } elseif (!$email_sent) {
            $this->log('  Order state changed to #'.$new_state.' (the email to the customer could not be sent).');
        } else {
            $this->log('  Order state changed to #'.$new_state.'.');
        }
    }

    /**
     * Refresh the tracking of a single tracking number and return the saved tracking.
     *
     * @param string $tracking_number
     * @return LaPosteSuiviWebService
     * @throws Exception
     */
    public static function refresh($tracking_number)
    {
        $response = LaPosteSuiviWebService::callV2(new LaPosteSuiviApiRequest($tracking_number));

        if ($response && $response->isSuccessful()) {
            self::saveResponse($response, $tracking_number);
        }

        return LaPosteSuiviWebService::getInstanceFromTrackingNumber($tracking_number);
    }

    /**
     * @param LaPosteSuiviApiResponse $response
     * @param string|null $tracking_number The number the merchant typed, used as key in database.
     * @return bool
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public static function saveResponse(LaPosteSuiviApiResponse $response, $tracking_number = null)
    {
        $event = $response->getLastEvent();
        if (!$event) {
            return false;
        }

        $code = $tracking_number ?: $response->getIdShip();

        $tracking = LaPosteSuiviWebService::getInstanceFromTrackingNumber($code);
        $tracking->code = $code;
        $tracking->type = 'Colis';
        $tracking->status = $event->getCode();
        $tracking->message = Tools::substr($event->getLabel(), 0, 255);
        $tracking->link = $response->getTrackingUrl();
        $tracking->date = $event->getDate()->format('Y-m-d');

        return $tracking->save();
    }

    /**
     * @param int $id_order
     * @param int $id_order_state
     * @return bool
     */
    protected function hasBeenInState($id_order, $id_order_state)
    {
        return (bool)Db::getInstance()->getValue(
            'SELECT `id_order_history`
            FROM `'._DB_PREFIX_.'order_history`
            WHERE `id_order` = '.(int)$id_order.'
            AND `id_order_state` = '.(int)$id_order_state
        );
    }

    /**
     * Order state to set on a delivery incident, 0 when the module must leave the order state unchanged.
     *
     * @return int
     */
    public static function getIncidentOrderState()
    {
        $id_order_state = (int)Configuration::get('LPS_INCIDENT_ORDER_STATE');

        return $id_order_state && LaPosteSuiviOrderState::isUsable($id_order_state) ? $id_order_state : 0;
    }

    /**
     * @return int
     */
    protected function getEmployeeId()
    {
        $id_employee = (int)Configuration::get('LPS_EMPLOYEE_ID');
        if ($id_employee && Validate::isLoadedObject(new Employee($id_employee))) {
            return $id_employee;
        }

        // If invalid employee then fetch any active employee
        return (int)Db::getInstance()->getValue(
            'SELECT `id_employee`
            FROM `'._DB_PREFIX_.'employee`
            WHERE `active` = 1
            ORDER BY `id_employee`'
        );
    }
}
