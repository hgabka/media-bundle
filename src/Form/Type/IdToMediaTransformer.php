<?php

namespace Hgabka\MediaBundle\Form\Type;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;
use Hgabka\MediaBundle\Entity\Media;
use InvalidArgumentException;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Exception\UnexpectedTypeException;

use function is_object;

/**
 * IdToMediaTransformer.
 */
class IdToMediaTransformer implements DataTransformerInterface
{
    private bool $protected = false;

    /**
     * @param ObjectManager         $objectManager         The object manager
     * @param CurrentValueContainer $currentValueContainer The current value container
     */
    public function __construct(
        private EntityManagerInterface $objectManager,
        private CurrentValueContainer $currentValueContainer,
    ) {
    }

    /**
     * @param Media $entity The value in the original representation
     *
     * @throws UnexpectedTypeException  when the argument is not an object
     * @throws InvalidArgumentException when the parameter is a collection
     *
     * @return mixed The value in the transformed representation
     */
    public function transform(mixed $entity): mixed
    {
        if (empty($entity)) {
            return '';
        }
        if (!is_object($entity)) {
            throw new UnexpectedTypeException($entity, 'object');
        }
        if ($entity instanceof Collection) {
            throw new InvalidArgumentException('Expected an object, but got a collection. Did you forget to pass "multiple=true" to an entity field?');
        }
        $this->currentValueContainer->setCurrentValue($entity);

        return [
            'ent' => $entity,
            'id' => $entity->getId(),
        ];
    }

    /**
     * @param string $key
     *
     * @throws UnexpectedTypeException       when the parameter is not numeric
     * @throws TransformationFailedException when the media item cannot be loaded/found
     *
     * @return Media
     */
    public function reverseTransform(mixed $key): mixed
    {
        if (empty($key)) {
            return null;
        }
        if (!is_numeric($key)) {
            throw new UnexpectedTypeException($key, 'numeric');
        }
        if (!($entity = $this->objectManager->getRepository(Media::class)->find($key))) {
            throw new TransformationFailedException(sprintf('The entity with key "%s" could not be found', $key));
        }
        $this->currentValueContainer->setCurrentValue($entity);

        return $entity;
    }
}
