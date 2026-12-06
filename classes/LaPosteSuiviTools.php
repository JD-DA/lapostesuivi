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
 * Class LaPosteSuiviTools
 */
class LaPosteSuiviTools
{

    /**
     * Implementation of array_column, only available since PHP 5.5.0.
     *
     * @see http://php.net/manual/en/function.array-column.php
     * @param array $array
     * @param mixed $column_name
     * @return array
     */
    public static function arrayColumn($array, $column_name)
    {
        if (function_exists('array_column')) {
            return array_column($array, $column_name);
        }

        return array_map(
            array(__CLASS__, 'arrayColumnCallback'),
            $array,
            array_fill(0, count($array), $column_name)
        );
    }

    /**
     * @param array $element
     * @param mixed $column_name
     * @return mixed
     */
    private static function arrayColumnCallback($element, $column_name)
    {
        return $element[$column_name];
    }

    /**
     * Random token protecting the cron task URL.
     *
     * @return string
     */
    public static function generateToken()
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * When the tracking range is reached, it starts over, which means old tracking number will be used again for new
     * orders. Then no need to keep them, deleted after 2 month.
     *
     * @return bool
     */
    public static function cleanOldEntryInDb()
    {
        return Db::getInstance()->delete(
            'lapostesuivi',
            '`date` < DATE_ADD(NOW(), INTERVAL - 94 DAY)'
        );
    }

    /**
     * @param Carrier $carrier
     * @return bool
     */
    public static function isCarrierSelected(Carrier $carrier)
    {
        $selected_carriers_references = (array)Tools::unSerialize(Configuration::get('LPS_SELECTED_CARRIERS'));
        if (!is_array($selected_carriers_references) || !count($selected_carriers_references)) {
            return false;
        }

        return array_search($carrier->id_reference, $selected_carriers_references) !== false;
    }

    /**
     * URL of the tracking cron task (module front controller).
     *
     * @param array $params Extra parameters
     * @param int|null $id_shop Shop of the URL, the current one by default
     * @return string
     */
    public static function getCronUrl(array $params = array(), $id_shop = null)
    {
        return Context::getContext()->link->getModuleLink(
            'lapostesuivi',
            'cron',
            array_merge(array('token' => Configuration::get('LPS_TOKEN')), $params),
            null,
            null,
            $id_shop ? (int)$id_shop : null
        );
    }

    /**
     * Replace the token of the cron task URL, when it may have leaked. The task of the "Cronjobs" module gets the new
     * URL, any other cron task must be updated by hand.
     *
     * @return bool
     */
    public static function regenerateToken()
    {
        if (!Configuration::updateGlobalValue('LPS_TOKEN', self::generateToken())) {
            return false;
        }

        if (!Db::getInstance()->executeS('SHOW TABLES LIKE "'._DB_PREFIX_.'cronjobs"')) {
            return true;
        }

        $success = true;
        $tasks = Db::getInstance()->executeS(
            'SELECT `id_cronjob`, `id_shop`
            FROM `'._DB_PREFIX_.'cronjobs`
            WHERE `task` LIKE "%'.pSQL(urlencode('lapostesuivi')).'%"'
        );
        foreach ((array)$tasks as $task) {
            $success &= Db::getInstance()->update(
                'cronjobs',
                array('task' => pSQL(urlencode(self::getCronUrl(array(), (int)$task['id_shop'])))),
                '`id_cronjob` = '.(int)$task['id_cronjob']
            );
        }

        return (bool)$success;
    }

    /**
     * Order states that are never tracked by default: an order cancelled or refunded after its shipment keeps its
     * tracking number, the module must not set it "Shipped" or "Delivered".
     *
     * @return int[]
     */
    public static function getDefaultExcludedStates()
    {
        $states = array();
        foreach (array('PS_OS_CANCELED', 'PS_OS_REFUND', 'PS_OS_ERROR') as $key) {
            if ((int)Configuration::get($key)) {
                $states[] = (int)Configuration::get($key);
            }
        }

        return $states;
    }

    /**
     * Tracking number without the spaces the merchant may type ("8K 0000 9775 862").
     *
     * @param string|null $tracking_number
     * @return string
     */
    public static function normalizeTrackingNumber($tracking_number)
    {
        return preg_replace('/\s+/', '', (string)$tracking_number);
    }

    /**
     * Tracking link to display: only a http(s) URL returned by the API, else the La Poste tracking page.
     *
     * @param string|null $link
     * @param string $tracking_number
     * @return string
     */
    public static function sanitizeTrackingLink($link, $tracking_number)
    {
        $link = trim((string)$link);
        if ($link !== '' && preg_match('#^https?://[^\s"\'<>]+$#i', $link)) {
            return $link;
        }

        return 'https://www.laposte.fr/outils/suivre-vos-envois?code='.urlencode((string)$tracking_number);
    }

    /**
     * Currently active overrides with path.
     *
     * @return array
     */
    public static function getOverrides()
    {
        $overrides = array();

        if (!Configuration::get('PS_DISABLE_OVERRIDES') && is_dir(_PS_OVERRIDE_DIR_)) {
            $recursive_director_iterator = new RecursiveDirectoryIterator(_PS_OVERRIDE_DIR_);
            $recursive_iterator_iterator = new RecursiveIteratorIterator(
                $recursive_director_iterator,
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($recursive_iterator_iterator as $file) {
                /** @var $file SplFileInfo */
                if ($file->isDir() || $file->getExtension() != 'php' || $file->getBasename() == 'index.php') {
                    continue;
                }

                $overrides[] = str_replace(array(_PS_ROOT_DIR_, '\\'), array('', '/'), $file->getRealpath());
            }
        }

        return $overrides;
    }

    /**
     * Languages of the PDF documentation (documentation/src/lapostesuivi-<iso>.tex).
     */
    public static $documentation_languages = array('fr', 'en', 'es', 'de');

    /**
     * Links to the PDF documentation, the language of the employee first (English when it has no documentation).
     *
     * The PDF files are generated when a release is built and shipped in its zip. A module installed from the source
     * code has none: the links then point to the files attached to the latest release on GitHub.
     *
     * @param string $local_path absolute path of the module, with a trailing slash
     * @param string $module_uri URI of the module, with a trailing slash
     * @param string $iso_code language of the employee
     * @return array iso code => URL
     */
    public static function getDocumentationLinks($local_path, $module_uri, $iso_code)
    {
        $iso_code = strtolower((string)$iso_code);
        $first = in_array($iso_code, self::$documentation_languages) ? $iso_code : 'en';
        $languages = array_unique(array_merge(array($first), self::$documentation_languages));

        $links = array();
        foreach ($languages as $language) {
            $file = 'lapostesuivi-'.$language.'.pdf';
            if (is_file($local_path.'documentation/'.$file)) {
                $links[$language] = $module_uri.'documentation/'.$file;
            } else {
                $links[$language] = LaPosteSuiviConstantInterface::REPOSITORY_URL.'/releases/latest/download/'.$file;
            }
        }

        return $links;
    }
}
