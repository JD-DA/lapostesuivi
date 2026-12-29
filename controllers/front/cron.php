<?php
/**
 * @author    debuss-a <alexandre@common-services.com>
 * @copyright Copyright (c) 2018 Common-Services
 * @license   CC BY-SA 4.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__).'/../../bootstrap/autoload.php';

/**
 * Cron task entry point, replaces functions/tracking.php and functions/cronjobs.php.
 *
 * - index.php?fc=module&module=lapostesuivi&controller=cron&token=XXX                       Track the orders
 * - index.php?fc=module&module=lapostesuivi&controller=cron&token=XXX&action=installCronjob   Register in "Cronjobs"
 *
 * A front controller loads a full PrestaShop context (shop, currency, Symfony container), which changing an order
 * state needs, and it is not blocked by the modules/.htaccess of PrestaShop 9.
 */
class LaPosteSuiviCronModuleFrontController extends ModuleFrontController
{

    /** @var bool */
    public $ajax = true;

    /** @var bool */
    public $ssl = false;

    /**
     * The cron task must run even when the shop is in maintenance mode, the token protects it.
     */
    protected function displayMaintenancePage()
    {
    }

    public function postProcess()
    {
        $token = (string)Configuration::get('LPS_TOKEN');
        if (!$token || !hash_equals($token, (string)Tools::getValue('token'))) {
            header('HTTP/1.1 403 Forbidden');
            $this->ajaxRender('Wrong token, tracking is therefore not allowed.');

            exit;
        }

        if (Tools::getValue('action') == 'installCronjob') {
            $this->installCronjob();

            exit;
        }

        // Debug mode shows the PHP errors of the cron task only, never on the pages of the shop.
        if (Configuration::get('LPS_DEBUG') && !_PS_MODE_DEV_) {
            @ini_set('display_errors', 'on');
            @error_reporting(E_ALL);
        }

        // Someone who knows the token must not be able to run the tracking in a loop (API quota, server load).
        $last_run = (int)Configuration::getGlobalValue('LPS_CRON_LAST_RUN');
        $wait = $last_run + LaPosteSuiviTracker::MIN_INTERVAL - time();
        if ($last_run && $wait > 0) {
            header('HTTP/1.1 429 Too Many Requests');
            header('Retry-After: '.$wait);
            header('Content-Type: text/plain; charset=utf-8');
            $this->ajaxRender(sprintf(
                "The tracking already ran less than %d minutes ago, try again in %d seconds.\n",
                LaPosteSuiviTracker::MIN_INTERVAL / 60,
                $wait
            ));

            exit;
        }

        // Two runs at the same time (Cronjobs module and a server cron task) could change an order state twice.
        $lock = LaPosteSuiviTracker::acquireLock();
        if (!$lock) {
            header('HTTP/1.1 409 Conflict');
            header('Content-Type: text/plain; charset=utf-8');
            $this->ajaxRender("The tracking is already running.\n");

            exit;
        }

        Configuration::updateGlobalValue('LPS_CRON_LAST_RUN', time());

        $tracker = new LaPosteSuiviTracker();
        $success = $tracker->run();

        LaPosteSuiviTracker::releaseLock($lock);

        if (!$success) {
            header('HTTP/1.1 500 Internal Server Error');
        }

        header('Content-Type: text/plain; charset=utf-8');
        $this->ajaxRender(implode("\n", $tracker->getLog())."\n");

        exit;
    }

    /**
     * Add the tracking task to the "Cronjobs" module of PrestaShop, every 4 hours.
     */
    protected function installCronjob()
    {
        header('Content-Type: application/json');

        if (!Module::isInstalled('cronjobs') || !Module::isEnabled('cronjobs')) {
            $this->ajaxRender(json_encode(array(
                'success' => false,
                'message' => 'The "cronjobs" module is not installed or not enabled.',
            )));

            return;
        }

        $id_shop = (int)$this->context->shop->id;
        $id_shop_group = (int)$this->context->shop->id_shop_group;
        $url = LaPosteSuiviTools::getCronUrl();

        $success = Db::getInstance()->delete(
            'cronjobs',
            '`task` LIKE "%'.pSQL(urlencode('lapostesuivi')).'%" AND `id_shop` = '.$id_shop
        );

        foreach (array(0, 4, 8, 12, 16, 20) as $hour) {
            $success &= Db::getInstance()->insert('cronjobs', array(
                'description' => 'La Poste Suivi',
                'task' => pSQL(urlencode($url)),
                'hour' => (int)$hour,
                'day' => -1,
                'month' => -1,
                'day_of_week' => -1,
                'updated_at' => null,
                'one_shot' => 0,
                'active' => 1,
                'id_shop' => $id_shop,
                'id_shop_group' => $id_shop_group,
            ), true);
        }

        $this->ajaxRender(json_encode(array(
            'success' => (bool)$success,
            'message' => $success ? '' : 'Unable to save the cron task.',
        )));
    }
}
