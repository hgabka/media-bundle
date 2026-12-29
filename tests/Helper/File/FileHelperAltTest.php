<?php

namespace Hgabka\MediaBundle\Tests\Helper\File;

use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\File\FileHelper;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class FileHelperAltTest extends TestCase
{
    public function testTheTabsAreWrittenBackWithoutTouchingTheOtherTexts(): void
    {
        $media = new Media()->setName('Név', 'hu')->setAlt('Régi', 'hu')->setAlt('Old', 'en');
        $helper = new FileHelper($media, '/uploads/');

        $alts = $helper->getAlts();
        $alts->get('hu')->setAlt('Új');
        $alts->remove('en');
        $helper->setAlts($alts);

        $this->assertSame('Új', $media->getAlt('hu'));
        $this->assertNull($media->getAlt('en'));
        $this->assertSame('Név', $media->getName('hu'));
    }
}
