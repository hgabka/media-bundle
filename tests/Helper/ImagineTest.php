<?php

namespace Hgabka\MediaBundle\Tests\Helper;

use Hgabka\MediaBundle\Helper\Imagine\CacheManager;
use Hgabka\MediaBundle\Helper\Imagine\ImagineController;
use Liip\ImagineBundle\Imagine\Cache\Signer;
use Liip\ImagineBundle\Imagine\Filter\FilterConfiguration;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * @coversNothing
 */
class ImagineTest extends TestCase
{
    /** @var list<array{string, array<string, mixed>, int}> */
    private array $generated = [];

    public function testTheExtensionOfAConvertingFilterIsChanged(): void
    {
        $manager = $this->cacheManager();

        $this->assertSame('/media/cache/resolve/to_png/photos/a.png', $manager->generateUrl('/photos/a.jpg', 'to_png'));
        $this->assertSame('photos/a.png', $this->generated[0][1]['path']);
    }

    public function testAFilterWithoutFormatKeepsThePath(): void
    {
        $this->assertSame('/media/cache/resolve/plain/photos/a.jpg', $this->cacheManager()->generateUrl('/photos/a.jpg', 'plain'));
    }

    public function testAFileInTheRootKeepsNoDotDirectory(): void
    {
        $this->cacheManager()->generateUrl('a.jpg', 'to_png');

        $this->assertSame('a.png', $this->generated[0][1]['path']);
    }

    public function testTheReferenceTypeIsPassedThrough(): void
    {
        $this->cacheManager()->generateUrl('a.jpg', 'plain', [], null, UrlGeneratorInterface::ABSOLUTE_PATH);

        $this->assertSame(UrlGeneratorInterface::ABSOLUTE_PATH, $this->generated[0][2]);
    }

    public function testTheBrowserPathCarriesTheOriginalExtension(): void
    {
        $manager = $this->cacheManager();

        $this->assertSame('/media/cache/resolve/to_png/photos/a.png?originalExtension=jpg', $manager->getBrowserPath('photos/a.jpg', 'to_png'));
        $this->assertSame('/media/cache/resolve/plain/photos/a.jpg', $manager->getBrowserPath('photos/a.jpg', 'plain'));
        $this->assertSame('/media/cache/resolve/plain/photos/noext', $manager->getBrowserPath('photos/noext', 'plain'));
    }

    public function testTheControllerRestoresTheOriginalExtension(): void
    {
        $restore = new ReflectionMethod(ImagineController::class, 'restoreOriginalExtension');

        $this->assertSame('photos/a.jpg', $restore->invoke($this->controller(), new Request(['originalExtension' => 'jpg']), 'photos/a.png'));
        $this->assertSame('a.jpg', $restore->invoke($this->controller(), new Request(['originalExtension' => 'jpg']), 'a.png'));
        $this->assertSame('photos/a.png', $restore->invoke($this->controller(), new Request(), 'photos/a.png'));
        // only letters are accepted as an extension
        $this->assertSame('photos/a.png', $restore->invoke($this->controller(), new Request(['originalExtension' => '123']), 'photos/a.png'));
    }

    private function cacheManager(): CacheManager
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('generate')->willReturnCallback(function (string $name, array $params, int $referenceType): string {
            $this->generated[] = [$name, $params, $referenceType];

            return '/media/cache/resolve/' . $params['filter'] . '/' . $params['path'];
        });

        // webp generation on: getBrowserPath() always builds the filter URL (no resolver/storage is needed)
        return new CacheManager(
            new FilterConfiguration(['to_png' => ['format' => 'png'], 'plain' => []]),
            $router,
            new Signer('secret'),
            new EventDispatcher(),
            null,
            true
        );
    }

    private function controller(): ImagineController
    {
        return new ReflectionClass(ImagineController::class)->newInstanceWithoutConstructor();
    }
}
