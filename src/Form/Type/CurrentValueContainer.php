<?php

namespace Hgabka\MediaBundle\Form\Type;

/**
 * CurrentValueContainer.
 */
class CurrentValueContainer
{
    private ?object $currentValue = null;

    public function getCurrentValue(): ?object
    {
        return $this->currentValue;
    }

    public function setCurrentValue(object $currentValue): void
    {
        $this->currentValue = $currentValue;
    }
}
