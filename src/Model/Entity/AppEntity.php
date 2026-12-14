<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * The application's entities extend this rather than CakePHP's `Entity`, so that a read of a field
 * that does not exist is reported while debug is on ({@see ChecksFieldNamesTrait}). `User` extends
 * the CakeDC entity instead and uses the trait directly; `audit_entity_fields` checks that every
 * entity has one or the other.
 */
abstract class AppEntity extends Entity
{
    use ChecksFieldNamesTrait;
}
