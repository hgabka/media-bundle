<?php

namespace Hgabka\MediaBundle\Form\Type;

use Hgabka\MediaBundle\Entity\Media;

class FileToMediaTransformer extends AbstractFileUploadTransformer
{
    protected function reverseTransformStored(mixed $value): ?Media
    {
        return empty($value['id']) ? null : ($value['ent'] ?? null);
    }
}
