<?php

namespace Hgabka\MediaBundle\Tests\Entity;

use Hgabka\MediaBundle\Entity\Media;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class MediaAltTest extends TestCase
{
    public function testEveryLanguageHasItsOwnText(): void
    {
        $media = new Media()->setAlt(' Kutya ', 'hu')->setAlt('Dog', 'en');

        $this->assertSame('Kutya', $media->getAlt('hu'));
        $this->assertSame('Dog', $media->getAlt('en'));
        $this->assertNull($media->setCurrentLocale('de')->getAlt());
    }

    public function testNoTranslationIsMadeForNothing(): void
    {
        $media = new Media()->setAlt('', 'en')->setAlt(null, 'de');
        $media->getAlt('fr');

        $this->assertCount(0, $media->getTranslations());
        $this->assertNull($media->getAlt());
    }

    public function testTheTextCanBeRemoved(): void
    {
        $media = new Media()->setAlt('Dog', 'en')->setAlt('', 'en');

        $this->assertNull($media->getAlt('en'));
    }
}
