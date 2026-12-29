<?php

namespace Hgabka\MediaBundle\Tests\Entity;

use Hgabka\MediaBundle\Entity\Folder;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class FolderImageTest extends TestCase
{
    public function testTheImageRootAndItsSubfolders(): void
    {
        $images = new Folder()->setInternalName('imageroot');
        $sub = new Folder()->setParent(new Folder()->setParent($images));

        $this->assertTrue($images->isImageFolder());
        $this->assertTrue($sub->isImageFolder());
        $this->assertFalse(new Folder()->setInternalName('fileroot')->isImageFolder());
    }
}
