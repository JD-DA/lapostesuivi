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
 * Interface ColissimoBackOfficeConstantInterface
 */
interface LaPosteSuiviConstantInterface
{
    const ADD = 'a';
    const REMOVE = 'd';
    const UPDATE = 'u';

    /** Repository of this version of the module: source code, releases and bug reports. */
    const REPOSITORY_URL = 'https://github.com/JD-DA/lapostesuivi';
}
