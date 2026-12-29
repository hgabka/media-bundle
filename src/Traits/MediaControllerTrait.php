<?php

namespace Hgabka\MediaBundle\Traits;

use Doctrine\Persistence\ManagerRegistry;
use Gaufrette\Exception\FileNotFound;
use Hgabka\MediaBundle\Admin\MediaAdmin;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\FolderManager;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\MediaBundle\Helper\RemoteAudio\RemoteAudioHandler;
use Hgabka\MediaBundle\Helper\RemoteSlide\RemoteSlideHandler;
use Hgabka\MediaBundle\Helper\RemoteVideo\RemoteVideoHandler;
use Hgabka\UtilsBundle\AdminList\FilterBuilder;
use Hgabka\UtilsBundle\AdminList\FilterType\FilterTypeInterface;
use Hgabka\UtilsBundle\AdminList\FilterType\ORM;
use Hgabka\UtilsBundle\AdminList\FilterType\ORM\AbstractORMFilterType;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use LogicException;
use Pagerfanta\Doctrine\ORM\QueryAdapter;
use Pagerfanta\Exception\LessThan1CurrentPageException;
use Pagerfanta\Exception\LessThan1MaxPerPageException;
use Pagerfanta\Exception\OutOfRangeCurrentPageException;
use Pagerfanta\Pagerfanta;
use Sonata\AdminBundle\Templating\TemplateRegistryInterface;
use SortDirection;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

trait MediaControllerTrait
{
    protected ?FilterBuilder $filterBuilder = null;

    /**
     * No native type: the property of the Sonata CRUDController it overrides has none.
     *
     * @var MediaAdmin
     */
    protected $admin;

    protected ?MediaManager $manager = null;

    protected ?HgabkaUtils $utils = null;

    protected FolderManager $folderManager;

    protected TranslatorInterface $translator;

    protected ?RequestStack $requestStack = null;

    protected ?ManagerRegistry $doctrine = null;

    private ?TemplateRegistryInterface $globalTemplateRegistry = null;

    /**
     * MediaControllerTrait constructor.
     */
    public function __construct(MediaAdmin $admin, MediaManager $manager, HgabkaUtils $utils, FolderManager $folderManager, TranslatorInterface $translator, RequestStack $requestStack, ManagerRegistry $doctrine)
    {
        $this->admin = $admin;
        $this->manager = $manager;
        $this->utils = $utils;
        $this->folderManager = $folderManager;
        $this->translator = $translator;
        $this->requestStack = $requestStack;
        $this->doctrine = $doctrine;
    }

    /**
     * @param FilterTypeInterface  $type    The filter type
     * @param array<string, mixed> $options
     */
    public function addFilter(
        string $columnName,
        ?FilterTypeInterface $type = null,
        ?string $filterName = null,
        array $options = [],
    ): static {
        $this->getFilterBuilder()->add($columnName, $type, $filterName, $options);

        return $this;
    }

    public function getFilterBuilder(): FilterBuilder
    {
        if (null === $this->filterBuilder) {
            $this->filterBuilder = new FilterBuilder();
        }

        return $this->filterBuilder;
    }

    /**
     * @throws LogicException when the controller was not created with the media admin
     */
    public function getAdmin(): MediaAdmin
    {
        if (!$this->admin instanceof MediaAdmin) {
            throw new LogicException('The media controllers need the media admin');
        }

        return $this->admin;
    }

    public function getManager(): MediaManager
    {
        return $this->manager;
    }

    public function getUtils(): HgabkaUtils
    {
        return $this->utils;
    }

    public function getFolderManager(): FolderManager
    {
        return $this->folderManager;
    }

    public function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }

    public function getRequestStack(): RequestStack
    {
        return $this->requestStack;
    }

    public function setTemplateRegistry(TemplateRegistryInterface $globalTemplateRegistry): void
    {
        $this->globalTemplateRegistry = $globalTemplateRegistry;
    }

    /**
     * @throws BadRequestException
     * @throws LessThan1CurrentPageException
     * @throws LessThan1MaxPerPageException
     * @throws OutOfRangeCurrentPageException
     * @throws BadRequestException
     * @throws LessThan1CurrentPageException
     * @throws LessThan1MaxPerPageException
     * @throws OutOfRangeCurrentPageException
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     *
     * @return Pagerfanta<Media>
     */
    protected function getPager(Request $request, Folder $folder): Pagerfanta
    {
        $queryBuilder = $this
            ->doctrine
            ->getRepository(Media::class)
            ->createQueryBuilder('b')
            ->leftJoin('b.translations', 'bt', 'WITH', 'bt.locale = :locale')
            ->andWhere('b.folder = :folder')
            ->setParameter('folder', $folder->getId())
            ->setParameter('locale', $this->getUtils()->getCurrentLocale())
            ->andWhere('b.deleted = 0')
        ;
        $orderBy = $request->query->get('orderBy', 'updatedAt');
        $orderDirection = $request->query->get('orderDirection', 'DESC');
        if ('name' === $orderBy) {
            $orderBy = 'bt.name';
        } else {
            $orderBy = 'b.' . $orderBy;
        }
        $queryBuilder->orderBy($orderBy, 'DESC' === strtoupper((string) $orderDirection) ? SortDirection::Descending : SortDirection::Ascending);
        $type = $request->query->get('type');
        if ($type) {
            switch ($type) {
                case 'file':
                    $queryBuilder->andWhere('b.location IN (:locations)')
                                 ->setParameter('locations', Media::FILE_LOCATIONS);

                    break;
                case 'image':
                    $queryBuilder->andWhere('b.contentType LIKE :ctype')
                                 ->setParameter('ctype', '%image%');

                    break;
                case RemoteAudioHandler::TYPE:
                    $queryBuilder->andWhere('b.contentType = :ctype')
                                 ->setParameter('ctype', RemoteAudioHandler::CONTENT_TYPE);

                    break;
                case RemoteSlideHandler::TYPE:
                    $queryBuilder->andWhere('b.contentType = :ctype')
                                 ->setParameter('ctype', RemoteSlideHandler::CONTENT_TYPE);

                    break;
                case RemoteVideoHandler::TYPE:
                    $queryBuilder->andWhere('b.contentType = :ctype')
                                 ->setParameter('ctype', RemoteVideoHandler::CONTENT_TYPE);

                    break;
            }
        }
        // Apply filters
        $filters = $this->getFilterBuilder()->getCurrentFilters();
        // @var Filter $filter
        foreach ($filters as $filter) {
            $type = $filter->getType();
            if ($type instanceof AbstractORMFilterType) {
                $type->setQueryBuilder($queryBuilder);
            }
            $filter->apply();
        }

        $adapter = new QueryAdapter($queryBuilder->getQuery());
        $pagerfanta = new Pagerfanta($adapter);
        $pagerfanta->setNormalizeOutOfRangePages(true);
        $pagerfanta->setMaxPerPage(250);
        $pagerfanta->setCurrentPage($request->query->getInt('page', 1));

        return $pagerfanta;
    }

    protected function getBaseTemplate(): string
    {
        return $this->globalTemplateRegistry->getTemplate('layout');
    }

    /**
     * @throws AccessDeniedException
     * @throws ParameterNotFoundException
     */
    protected function buildFilters(): void
    {
        $this->addFilter('name', new ORM\StringFilterType('bt.name'), 'hg_media.adminlist.configurator.filter.name');
        $this->addFilter('contentType', new ORM\StringFilterType('contentType'), 'hg_media.adminlist.configurator.filter.type');
        $this->addFilter('updatedAt', new ORM\DateFilterType('updatedAt'), 'hg_media.adminlist.configurator.filter.updated_at');
        $this->addFilter('filesize', new ORM\NumberFilterType('filesize'), 'hg_media.adminlist.configurator.filter.filesize');
    }

    /**
     * @throws AccessDeniedException
     * @throws ParameterNotFoundException
     * @throws InvalidArgumentException
     * @throws InvalidArgumentException
     * @throws FileNotFound
     * @throws FileNotFound
     */
    protected function getDownloadResponse(Media $media, ParameterBagInterface $params, string $disposition = HeaderUtils::DISPOSITION_ATTACHMENT, ?string $fileName = null, bool $addOriginalExtension = true): Response
    {
        if ($media->isProtected()) {
            $this->denyAccessUnlessGranted($params->get('hgabka_media.protected_media_download_role'));
        }

        return $this->manager->getDownloadResponse($media, $disposition, $fileName, $addOriginalExtension);
    }
}
