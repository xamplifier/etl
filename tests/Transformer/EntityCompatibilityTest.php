<?php

namespace Xamplifier\Etl\Test\Transformer;

use PHPUnit\Framework\TestCase;
use Xamplifier\Etl\Transformer\Entity;

class EntityCompatibilityTest extends TestCase
{
    public function testDynamicEtlFieldsRetainTheirPublicBehavior(): void
    {
        $entity = new Entity();
        $entity->setProperty('email', 'synthetic@example.test', 'Email', 'string');

        self::assertSame('synthetic@example.test', $entity->get('email'));
        self::assertSame('Email', $entity->getPropertyVariation('email'));
        self::assertSame(['email' => 'synthetic@example.test'], $entity->getProperties());
    }
}
