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
 * Class LaPosteSuiviOrderState
 */
class LaPosteSuiviOrderState extends OrderState
{

    /**
     * Only returns order states marked as "shipped", suitable for tracking.
     *
     * @param int $id_lang
     * @return array
     */
    public static function getOrderStatesShipped($id_lang)
    {
        $order_states = array();

        foreach (OrderState::getOrderStates($id_lang) as $order_state) {
            if ($order_state['paid'] == 1 && $order_state['shipped'] == 1 && $order_state['template'] != 'refund') {
                $order_states[] = $order_state;
            }
        }

        return $order_states;
    }

    /**
     * Create the order state "Delivery incident" if the module has none yet, and select it in the configuration.
     * An order state chosen by the merchant (or "no change", 0) is kept.
     *
     * @return bool
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public static function installIncidentState()
    {
        $configured = Configuration::get('LPS_INCIDENT_ORDER_STATE');
        if ($configured !== false && (string)$configured === '0') {
            return true;
        }

        if ((int)$configured && self::isUsable((int)$configured)) {
            return true;
        }

        $id_order_state = self::findIncidentState();
        if (!$id_order_state) {
            $order_state = new OrderState();
            $order_state->name = array();
            foreach (Language::getLanguages(false) as $language) {
                $order_state->name[(int)$language['id_lang']] = $language['iso_code'] == 'fr' ?
                    'Incident de livraison' :
                    'Delivery incident';
            }
            $order_state->color = '#E67E22';
            $order_state->module_name = 'lapostesuivi';
            $order_state->send_email = false;
            $order_state->invoice = true;
            $order_state->logable = true;
            $order_state->paid = true;
            $order_state->shipped = true;
            $order_state->delivery = true;
            $order_state->hidden = false;
            $order_state->unremovable = false;
            $order_state->deleted = false;

            if (!$order_state->add()) {
                return false;
            }

            $id_order_state = (int)$order_state->id;
            self::copyIcon($id_order_state);
        }

        return Configuration::updateValue('LPS_INCIDENT_ORDER_STATE', $id_order_state);
    }

    /**
     * Order state "Delivery incident" created by a previous installation of the module.
     *
     * @return int
     */
    protected static function findIncidentState()
    {
        return (int)Db::getInstance()->getValue(
            'SELECT `id_order_state`
            FROM `'._DB_PREFIX_.'order_state`
            WHERE `module_name` = "lapostesuivi"
            AND `deleted` = 0
            ORDER BY `id_order_state`'
        );
    }

    /**
     * @param int $id_order_state
     * @return bool
     */
    public static function isUsable($id_order_state)
    {
        $order_state = new OrderState((int)$id_order_state);

        return Validate::isLoadedObject($order_state) && !$order_state->deleted;
    }

    /**
     * The order list shows img/os/{id}.gif next to the state.
     *
     * @param int $id_order_state
     */
    protected static function copyIcon($id_order_state)
    {
        if (!defined('_PS_ORDER_STATE_IMG_DIR_')) {
            return;
        }

        $source = _PS_MODULE_DIR_.'lapostesuivi/views/img/incident.gif';
        $target = _PS_ORDER_STATE_IMG_DIR_.(int)$id_order_state.'.gif';

        if (is_file($source) && !is_file($target) && is_writable(dirname($target))) {
            @copy($source, $target);
        }
    }
}
