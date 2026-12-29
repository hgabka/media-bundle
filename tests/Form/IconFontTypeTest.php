<?php

namespace Hgabka\MediaBundle\Tests\Form;

use Hgabka\MediaBundle\Form\Type\IconFontType;
use Hgabka\MediaBundle\Helper\IconFont\DefaultIconFontLoader;
use Hgabka\MediaBundle\Helper\IconFont\IconFontManager;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

// the mock event dispatcher of Symfony's TypeTestCase has no expectations by design
/**
 * @coversNothing
 */
#[AllowMockObjectsWithoutExpectations]
class IconFontTypeTest extends TypeTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/hg_icontype_' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0o777, true);
        file_put_contents($this->dir . '/icons.css', '.icon-a:before{content:"x"}');

        parent::setUp();
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/icons.css');
        @rmdir($this->dir);

        parent::tearDown();
    }

    public function testItIsATextFieldHoldingTheIconClass(): void
    {
        $form = $this->factory->create(IconFontType::class, null, ['loader_data' => ['css' => 'icons.css']]);
        $form->submit('icon-a');

        $this->assertTrue($form->isSynchronized());
        $this->assertSame('icon-a', $form->getData());
        $this->assertSame(TextType::class, $form->getConfig()->getType()->getParent()->getInnerType()::class);
    }

    public function testTheViewGetsTheLoaderAndItsData(): void
    {
        $view = $this->factory->create(IconFontType::class, 'icon-a', ['loader_data' => ['css' => 'icons.css']])->createView();

        $this->assertSame('/icons.css', $view->vars['loader_object']->getCssLink());
        $this->assertNull($view->vars['loader']);
        $this->assertSame('{"css":"icons.css"}', $view->vars['loader_data']);
        $this->assertContains('iconfont', $view->vars['block_prefixes']);
    }

    public function testInvalidLoaderDataFailsWhenTheFormIsBuilt(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->factory->create(IconFontType::class, null, ['loader_data' => ['css' => 'missing.css']]);
    }

    protected function getExtensions(): array
    {
        $manager = new IconFontManager();
        $manager->setDefaultLoader(new DefaultIconFontLoader($this->dir));

        return [new PreloadedExtension([new IconFontType($manager)], [])];
    }
}
