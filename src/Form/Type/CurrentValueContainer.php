<?php

namespace Hgabka\MediaBundle\Form\Type;

/**
 * CurrentValueContainer.
 */
class CurrentValueContainer
{
    /**
     * @var object
     */
    private $currentValue;

    /**
     * @return object
     */
    public function getCurrentValue(): ?object
    {
        return $this->currentValue;
    }

    /**
     * @param object $currentValue
     */
    public function setCurrentValue($currentValue): void
    {
        $this->currentValue = $currentValue;
    }
}
