<?php

namespace Hgabka\MediaBundle\Form\Type;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\MediaManager;
use InvalidArgumentException;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Exception\UnexpectedTypeException;

use function is_object;

/**
 * @implements DataTransformerInterface<null|Media, array<string, mixed>|string>
 */
class FileAndIdToMediaTransformer implements DataTransformerInterface
{
    protected ?string $mediaName;

    private ?MediaManager $mediaManager = null;

    public function __construct(
        private readonly EntityManagerInterface $objectManager,
        private readonly CurrentValueContainer $currentValueContainer,
        MediaManager $manager,
        private readonly ?Folder $folder = null,
        ?string $mediaName = null,
        private readonly bool $protected = false,
    ) {
        $this->mediaManager = $manager;
        $this->mediaName = $mediaName;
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
            return [
                'id' => '',
            ];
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
    public function reverseTransform(mixed $value): mixed
    {
        if (!empty($value) && !empty($value['file'])) {
            if ($value['file']->isValid()) {
                $entity = $this->mediaManager->createNew($value['file']);
                if (null === $entity) {
                    throw new TransformationFailedException('The uploaded file cannot be handled');
                }
                $this->objectManager->persist($entity);
                if (!empty($this->mediaName)) {
                    $entity->setName($this->mediaName);
                }
                $entity->setFolder($this->folder);
                $entity->setProtected($this->protected);
                $this->currentValueContainer->setCurrentValue($entity);

                return $entity;
            }

            return $value['ent'] ?? null;
        }

        if (empty($value['id'])) {
            return null;
        }

        if (!empty($value['ent']) && $value['ent']->getId() === (int) $value['id']) {
            $this->currentValueContainer->setCurrentValue($value['ent']);

            return $value['ent'];
        }

        if (!($entity = $this->objectManager->getRepository(Media::class)->find($value['id']))) {
            throw new TransformationFailedException(sprintf('The entity with key "%s" could not be found', $value['id']));
        }

        $this->currentValueContainer->setCurrentValue($entity);

        return $entity;
    }
}
