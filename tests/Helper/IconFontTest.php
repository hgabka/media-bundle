<?php

namespace Hgabka\MediaBundle\Tests\Helper;

use Hgabka\MediaBundle\DependencyInjection\Compiler\MediaHandlerCompilerPass;
use Hgabka\MediaBundle\Helper\IconFont\DefaultIconFontLoader;
use Hgabka\MediaBundle\Helper\IconFont\IconFontLoaderInterface;
use Hgabka\MediaBundle\Helper\IconFont\IconFontManager;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\MissingOptionsException;

/**
 * @coversNothing
 */
class IconFontTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/hg_icon_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/public/fonts', 0o777, true);
        file_put_contents($this->dir . '/public/fonts/icons.css', <<<'CSS'
            .icon-home:before { content: "\e900"; }
            .icon-user::before{content:"\e901"}
            .icon-home:before { content: "\e900"; }
            .icon-mail:before
            {
                content: "\e902";
            }
            .icon-base { font-family: icons; }
            .not-an-icon:hover { color: red; }
            CSS);
        file_put_contents($this->dir . '/secret.css', '.secret:before { content: "x"; }');
    }

    protected function tearDown(): void
    {
        foreach ([$this->dir . '/public/fonts/icons.css', $this->dir . '/secret.css'] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir . '/public/fonts');
        @rmdir($this->dir . '/public');
        @rmdir($this->dir);
    }

    public function testTheIconsAreTheBeforeRulesOfTheCss(): void
    {
        $this->assertSame(['icon-home', 'icon-user', 'icon-mail'], $this->loader()->getCssClasses());
    }

    public function testTheCssLinkIsRootRelative(): void
    {
        $this->assertSame('/fonts/icons.css', $this->loader(['css' => '/fonts/icons.css'])->getCssLink());
    }

    public function testTheCssOptionIsRequired(): void
    {
        $this->expectException(MissingOptionsException::class);

        $this->loader([]);
    }

    public function testOnlyCssFilesAreAccepted(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->loader(['css' => 'fonts/icons.txt']);
    }

    public function testAMissingFileIsRejected(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->loader(['css' => 'fonts/nope.css']);
    }

    public function testTheCssCannotBeOutsideThePublicDirectory(): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessageMatches('/outside of the public directory/');

        $this->loader(['css' => '../secret.css']);
    }

    public function testTheLoaderNeedsItsDataBeforeUse(): void
    {
        $this->expectException(MissingOptionsException::class);

        new DefaultIconFontLoader($this->dir . '/public')->getCssLink();
    }

    public function testTheManagerFindsLoadersByServiceIdAndFallsBackToTheDefault(): void
    {
        $default = $this->createStub(IconFontLoaderInterface::class);
        $other = $this->createStub(IconFontLoaderInterface::class);
        $manager = new IconFontManager();
        $manager->setDefaultLoader($default);
        $manager->addLoader($other, 'app.loader');

        $this->assertSame($other, $manager->getLoader('app.loader'));
        $this->assertSame($other, $manager->resolveLoader('app.loader'));
        $this->assertSame($default, $manager->resolveLoader(null));
        $this->assertSame($default, $manager->resolveLoader(''));
        $this->assertSame(['app.loader' => $other], $manager->getLoaders());
    }

    public function testAnUnknownLoaderOrAMissingDefaultIsRejected(): void
    {
        $manager = new IconFontManager();

        $this->expectException(InvalidArgumentException::class);

        try {
            $manager->resolveLoader('nope');
        } catch (InvalidArgumentException) {
            $manager->resolveLoader(null);
        }
    }

    public function testTaggedLoadersAreRegisteredInTheManager(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('hgabka_media.icon_font_manager', new Definition(IconFontManager::class));
        $container->setDefinition('app.icons', new Definition(DefaultIconFontLoader::class, ['/x'])->addTag('hgabka_media.icon_font.loader'));

        new MediaHandlerCompilerPass()->process($container);

        $calls = $container->getDefinition('hgabka_media.icon_font_manager')->getMethodCalls();
        $this->assertSame('addLoader', $calls[0][0]);
        $this->assertSame('app.icons', (string) $calls[0][1][0]);
        $this->assertSame('app.icons', $calls[0][1][1]);
    }

    private function loader(array $data = ['css' => 'fonts/icons.css']): DefaultIconFontLoader
    {
        $loader = new DefaultIconFontLoader($this->dir . '/public');
        $loader->setData($data);

        return $loader;
    }
}
