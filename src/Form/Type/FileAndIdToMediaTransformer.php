<?php

namespace Hgabka\MediaBundle\Form\Type;

use Hgabka\MediaBundle\Entity\Media;
use Symfony\Component\Form\Exception\TransformationFailedException;

class FileAndIdToMediaTransformer extends AbstractFileUploadTransformer
{
    protected function reverseTransformStored(mixed $value): ?Media
    {
        if (empty($value['id'])) {
            return null;
        }

        if (!empty($value['ent']) && $value['ent']->getId() === (int) $value['id']) {
            $this->currentValueContainer->setCurrentValue($value['ent']);

            return $value['ent'];
        }

        if (!($entity = $this->objectManager->getRepository(Media::class)->find($value['id']))) {
            throw new TransformationFailedException(sprintf('The entity with key "%s" could not be found', $value['id']));
        }

        $this->currentValueContainer->setCurrentValue($entity);

        return $entity;
    }
}
