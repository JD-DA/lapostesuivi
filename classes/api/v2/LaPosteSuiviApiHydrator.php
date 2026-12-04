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
 * Class LaPosteSuiviApiHydrator
 *
 * Fills the API objects from the decoded JSON of the La Poste "Suivi" API v2.
 * It must never break on a change of the API: unknown keys are ignored, values of an unexpected type are skipped and
 * a value refused by a setter leaves the property empty instead of stopping the tracking.
 */
class LaPosteSuiviApiHydrator
{

    /**
     * Call set<Key>() on $object for each key of $data that has a setter.
     *
     * @param object $object
     * @param mixed $data
     * @return object $object
     */
    public static function hydrate($object, $data)
    {
        if (!is_array($data)) {
            return $object;
        }

        foreach ($data as $parameter => $value) {
            if (!is_string($parameter) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $parameter)) {
                continue;
            }

            $setter = 'set'.ucfirst($parameter);
            if (!is_callable(array($object, $setter))) {
                continue;
            }

            try {
                $object->{$setter}($value);
            } catch (Exception $exception) {
                continue;
            } catch (TypeError $error) {
                continue;
            }
        }

        return $object;
    }

    /**
     * Build one object of $class_name per row of $rows. Rows that are not objects in the JSON are skipped.
     *
     * @param string $class_name
     * @param mixed $rows
     * @return array
     */
    public static function hydrateList($class_name, $rows)
    {
        $objects = array();

        if (!is_array($rows)) {
            return $objects;
        }

        foreach ($rows as $row) {
            if (is_array($row)) {
                $objects[] = self::hydrate(new $class_name(), $row);
            }
        }

        return $objects;
    }

    /**
     * @param mixed $value Date string from the API, or a DateTime
     * @return DateTime|null Null when the value is empty or not a valid date
     */
    public static function toDateTime($value)
    {
        if ($value instanceof DateTime) {
            return $value;
        }

        if (!is_string($value) || !strlen(trim($value))) {
            return null;
        }

        try {
            return new DateTime($value);
        } catch (Exception $exception) {
            return null;
        }
    }
}
