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
 * Class LaPosteSuiviHooksHandler
 */
class LaPosteSuiviHooksHandler implements LaPosteSuiviConstantInterface
{

    /** @var LaPosteSuivi */
    protected $module;

    /** @var array */
    protected $hooks = array(
        'actionOrderGridDefinitionModifier',
        'actionOrderGridQueryBuilderModifier',
        'displayAdminOrderTabLink',
        'displayAdminOrderTabContent',
        'displayOrderDetail'
    );

    /** @var array Hooks of version 2.1 and older, removed on update */
    protected $legacy_hooks = array(
        'actionAdminOrdersListingFieldsModifier',
        'displayAdminOrder',
    );

    /**
     * LaPosteSuiviHooksHandler constructor.
     *
     * @param LaPosteSuivi $module
     */
    public function __construct(LaPosteSuivi $module)
    {
        $this->module = $module;
    }

    /**
     * @param string $string
     * @return string
     */
    public function l($string)
    {
        return $this->module->l($string, basename(__FILE__, '.php'));
    }

    /**
     * @return array
     */
    public function getHooks()
    {
        return $this->hooks;
    }

    /**
     * @param string $action
     * @return bool
     */
    public function setHooks($action = self::UPDATE)
    {
        if (in_array($action, array(self::REMOVE, self::UPDATE))) {
            foreach (array_merge($this->hooks, $this->legacy_hooks) as $expected_hook) {
                $this->module->unregisterHook($expected_hook);
            }
        }

        $pass = true;

        try {
            if (in_array($action, array(self::ADD, self::UPDATE))) {
                foreach ($this->hooks as $expected_hook) {
                    $pass &= $this->module->registerHook($expected_hook);
                }
            }
        } catch (PrestaShopException $prestashop_exception) {
            $this->module->addErrors(sprintf(
                '%s [%s] : %s',
                basename(__FILE__),
                __LINE__,
                $prestashop_exception->getMessage()
            ));

            return false;
        }

        return $pass;
    }

    /**
     * Add a "Tracking number" column to the order list (Symfony grid, PrestaShop 1.7.7+).
     *
     * @param array $params
     */
    public function actionOrderGridDefinitionModifier($params)
    {
        /** @var \PrestaShop\PrestaShop\Core\Grid\Definition\GridDefinitionInterface $definition */
        $definition = $params['definition'];
        $columns = $definition->getColumns();

        $column = new \PrestaShop\PrestaShop\Core\Grid\Column\Type\DataColumn('lps_tracking_number');
        $column->setName($this->l('Tracking number'));
        $column->setOptions(array(
            'field' => 'lps_tracking_number',
            'clickable' => false,
        ));

        try {
            $columns->addAfter('payment', $column);
        } catch (Exception $exception) {
            $columns->add($column);
        }
    }

    /**
     * Select the tracking number of the order, from its last order_carrier.
     *
     * @param array $params
     */
    public function actionOrderGridQueryBuilderModifier($params)
    {
        if (!isset($params['search_query_builder'])) {
            return;
        }

        /** @var \Doctrine\DBAL\Query\QueryBuilder $query_builder */
        $query_builder = $params['search_query_builder'];
        $query_builder->addSelect(
            '(SELECT lps_oc.`tracking_number`
            FROM `'._DB_PREFIX_.'order_carrier` lps_oc
            WHERE lps_oc.`id_order` = o.`id_order`
            ORDER BY lps_oc.`id_order_carrier` DESC
            LIMIT 1) AS `lps_tracking_number`'
        );
    }

    /**
     * Tab title on the order page.
     *
     * @param array $params
     * @return string
     */
    public function displayAdminOrderTabLink($params)
    {
        $tracking = $this->getAdminOrderTracking((int)$params['id_order']);
        if ($tracking === null) {
            return '';
        }

        Context::getContext()->smarty->assign('lps_tracking', $tracking);

        return Context::getContext()->smarty->fetch(
            $this->module->folder_path.'views/templates/admin/admin_order_tab_link.tpl'
        );
    }

    /**
     * Tab content on the order page.
     *
     * @param array $params
     * @return string
     */
    public function displayAdminOrderTabContent($params)
    {
        $tracking = $this->getAdminOrderTracking((int)$params['id_order']);
        if ($tracking === null) {
            return '';
        }

        Context::getContext()->smarty->assign('lps_tracking', $tracking);

        return Context::getContext()->smarty->fetch(
            $this->module->folder_path.'views/templates/admin/admin_order_tab_content.tpl'
        );
    }

    /** @var array id_order => LaPosteSuiviWebService|null, both order page hooks share the same tracking */
    protected $admin_order_trackings = array();

    /**
     * Tracking to display on the order page, refreshed from the API when older than 4 hours.
     *
     * @param int $id_order
     * @return LaPosteSuiviWebService|null Null when the order is not shipped with a selected carrier.
     */
    protected function getAdminOrderTracking($id_order)
    {
        if (array_key_exists($id_order, $this->admin_order_trackings)) {
            return $this->admin_order_trackings[$id_order];
        }

        $this->admin_order_trackings[$id_order] = null;

        $order = new LaPosteSuiviOrder($id_order);
        if (!Validate::isLoadedObject($order)) {
            return null;
        }

        $carrier = new Carrier($order->id_carrier);
        if (!Validate::isLoadedObject($carrier) || !LaPosteSuiviTools::isCarrierSelected($carrier)) {
            return null;
        }

        $tracking_number = $order->getOrderTrackingNumber();
        if (!$tracking_number) {
            return $this->admin_order_trackings[$id_order] = new LaPosteSuiviWebService();
        }

        $tracking = LaPosteSuiviWebService::getInstanceFromTrackingNumber($tracking_number);

        if ($tracking->needsRefresh()) {
            try {
                $tracking = LaPosteSuiviTracker::refresh($tracking_number);
            } catch (Exception $exception) {
                // Never break the order page because of the API, show the last known tracking instead.
                PrestaShopLogger::addLog('La Poste Suivi: '.$exception->getMessage(), 2, null, 'Order', (int)$order->id);
            }
        }

        if (Validate::isLoadedObject($tracking)) {
            if (!in_array($tracking->status, array_keys($this->module->status_code))) {
                foreach ($this->module->status_to_event_codes as $status => $codes) {
                    if (in_array($tracking->status, $codes)) {
                        $tracking->status = $status;
                        break;
                    }
                }
            }

            $tracking->status = isset($this->module->status_code[$tracking->status]) ?
                $this->module->status_code[$tracking->status] : $this->module->status_code['INCONNU'];

            // Rows saved by older versions were not checked.
            $tracking->link = LaPosteSuiviTools::sanitizeTrackingLink($tracking->link, $tracking_number);
        }

        return $this->admin_order_trackings[$id_order] = $tracking;
    }

    /**
     * Displayed on order detail on front office.
     *
     * @param array $params
     * @return bool
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function displayOrderDetail($params)
    {
        $order = new LaPosteSuiviOrder($params['order']->id);

        $tracking_number = $order->getOrderTrackingNumber();
        if (!$tracking_number) {
            return false;
        }

        $tracking = LaPosteSuiviWebService::getInstanceFromTrackingNumber($tracking_number);

        if (!Validate::isLoadedObject($tracking)) {
            return false;
        }

        $tracking->date = date('d-m-Y', strtotime($tracking->date));
        $tracking->link = LaPosteSuiviTools::sanitizeTrackingLink($tracking->link, $tracking->code);

        Context::getContext()->smarty->assign('lps_tracking', $tracking);

        return Context::getContext()->smarty->fetch(
            $this->module->folder_path.'views/templates/admin/order_details.tpl'
        );
    }
}
