<?php

namespace Hgabka\MediaBundle\Form\Type;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\MediaManager;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Exception\UnexpectedTypeException;

use function is_object;

/**
 * The common part of the transformers of the media widgets that can upload a file: an uploaded file becomes a new media.
 *
 * @implements DataTransformerInterface<null|Media, array<string, mixed>|string>
 */
abstract class AbstractFileUploadTransformer implements DataTransformerInterface
{
    protected ?string $mediaName;

    protected ?MediaManager $mediaManager = null;

    public function __construct(
        protected readonly EntityManagerInterface $objectManager,
        protected readonly CurrentValueContainer $currentValueContainer,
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
     * @throws RuntimeException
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

        return $this->reverseTransformStored($value);
    }

    /**
     * Transforms the value that holds no uploaded file.
     *
     * @throws TransformationFailedException when the media item cannot be loaded/found
     */
    abstract protected function reverseTransformStored(mixed $value): ?Media;
}
