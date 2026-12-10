<?php

namespace Hgabka\MediaBundle\Helper\Media;

use Hgabka\MediaBundle\Entity\Media;

/**
 * The form helper of a media handler: the form data object wrapping the edited media.
 */
interface MediaHelperInterface
{
    public function getMedia(): Media;
}
