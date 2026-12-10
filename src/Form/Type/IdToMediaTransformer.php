<?php

namespace Hgabka\MediaBundle\Form\Type;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Media;
use InvalidArgumentException;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Exception\UnexpectedTypeException;

use function is_object;

/**
 * IdToMediaTransformer.
 */
/**
 * @implements DataTransformerInterface<null|Media, array<string, mixed>|string>
 */
class IdToMediaTransformer implements DataTransformerInterface
{
    public function __construct(
        private readonly EntityManagerInterface $objectManager,
        private readonly CurrentValueContainer $currentValueContainer,
    ) {
    }

    /**
     * @param mixed $entity The value in the original representation (a Media or empty)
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
        if (!$entity instanceof Media) {
            throw new UnexpectedTypeException($entity, Media::class);
        }
        $this->currentValueContainer->setCurrentValue($entity);

        return [
            'ent' => $entity,
            'id' => $entity->getId(),
        ];
    }

    /**
     * @throws UnexpectedTypeException       when the parameter is not numeric
     * @throws TransformationFailedException when the media item cannot be loaded/found
     *
     * @return null|Media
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
