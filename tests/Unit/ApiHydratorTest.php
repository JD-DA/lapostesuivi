<?php

use PHPUnit\Framework\TestCase;

class ApiHydratorTest extends TestCase
{
    public function testSetterThatThrowsDoesNotStopTheOtherKeys()
    {
        $object = new LpsHydratorTestObject();

        LaPosteSuiviApiHydrator::hydrate($object, array('broken' => 'x', 'name' => 'ok', 'typed' => array('not an int')));

        $this->assertSame('ok', $object->name);
        $this->assertNull($object->typed);
    }

    public function testNonArrayDataIsIgnored()
    {
        $object = new LpsHydratorTestObject();

        $this->assertSame($object, LaPosteSuiviApiHydrator::hydrate($object, 'string'));
        $this->assertSame(array(), LaPosteSuiviApiHydrator::hydrateList('LpsHydratorTestObject', null));
    }

    public function testToDateTime()
    {
        $this->assertNull(LaPosteSuiviApiHydrator::toDateTime(null));
        $this->assertNull(LaPosteSuiviApiHydrator::toDateTime(''));
        $this->assertNull(LaPosteSuiviApiHydrator::toDateTime('garbage'));
        $this->assertNull(LaPosteSuiviApiHydrator::toDateTime(1700000000));
        $this->assertSame('2026-11-28 11:42', LaPosteSuiviApiHydrator::toDateTime('2026-11-28T11:42:00+01:00')->format('Y-m-d H:i'));
    }
}

class LpsHydratorTestObject
{
    public $name;
    public $typed;

    public function setBroken($value)
    {
        throw new RuntimeException('Refused');
    }

    public function setName($name)
    {
        $this->name = $name;
    }

    public function setTyped(int $typed)
    {
        $this->typed = $typed;
    }
}
