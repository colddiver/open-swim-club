<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * Reading a field the entity's table does not have is a warning while debug is on.
 *
 * An entity answers null for any name at all, so a misspelt property reads as "empty" and the
 * page quietly leaves something out. With this, the test suite and `smoke_test --debug` name the
 * line. Only names the entity does not hold are checked, so the cost is one array lookup on the
 * common path, and nothing at all with debug off. See {@see KnownFields} for what counts as known.
 */
trait ChecksFieldNamesTrait
{
    /**
     * `$entity->field`. Since CakePHP 5.4 this goes through getRequiredOrFail(), not get(), so it
     * needs its own check: the most common read of all would otherwise never be seen.
     *
     * @inheritDoc
     */
    public function &__get(string $field): mixed
    {
        if (!array_key_exists($field, $this->_fields)) {
            KnownFields::check($this, $field);
        }

        return $this->getRequiredOrFail($field, $this->requireFieldPresence);
    }

    /**
     * @inheritDoc
     */
    public function &get(string $field): mixed
    {
        if (!array_key_exists($field, $this->_fields)) {
            KnownFields::check($this, $field);
        }

        return parent::get($field);
    }

    /**
     * @inheritDoc
     */
    public function has(array|string $field): bool
    {
        foreach ((array)$field as $name) {
            if (!array_key_exists($name, $this->_fields)) {
                KnownFields::check($this, $name);
            }
        }

        return parent::has($field);
    }
}
