<?php

namespace Hgabka\MediaBundle\Tests\Entity;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\EventListener\DeletedByListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * @coversNothing
 */
class DeletedByListenerTest extends TestCase
{
    /**
     * @return iterable<array{?string, string}>
     */
    public static function names(): iterable
    {
        yield ['Kiss Anna', 'Kiss Anna'];
        yield [' ', 'anna'];
        yield [null, 'anna'];
    }

    #[DataProvider('names')]
    public function testTheNameOfTheUserIsRecorded(?string $name, string $expected): void
    {
        $user = new class($name) implements UserInterface {
            public function __construct(private readonly ?string $name)
            {
            }

            public function getName(): ?string
            {
                return $this->name;
            }

            public function getRoles(): array
            {
                return [];
            }

            public function getUserIdentifier(): string
            {
                return 'anna';
            }
        };
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'admin'));
        $media = new Media()->setDeleted(true);
        $changeSet = ['deleted' => [false, true]];

        new DeletedByListener($tokens)->preUpdate(new PreUpdateEventArgs($media, $this->createStub(EntityManagerInterface::class), $changeSet));

        $this->assertSame($expected, $media->getDeletedBy());
    }
}
