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
     * @return string
     */
    public static function getCronUrl(array $params = array())
    {
        return Context::getContext()->link->getModuleLink(
            'lapostesuivi',
            'cron',
            array_merge(array('token' => Configuration::get('LPS_TOKEN')), $params)
        );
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
