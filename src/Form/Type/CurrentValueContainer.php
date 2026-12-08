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

    public function getCurrentValue(): ?object
    {
        return $this->currentValue;
    }

    public function setCurrentValue(object $currentValue): void
    {
        $this->currentValue = $currentValue;
    }
}
