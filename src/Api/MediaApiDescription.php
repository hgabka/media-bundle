<?php

namespace Hgabka\MediaBundle\Api;

use Hgabka\NodeBundle\Api\OpenApi\OpenApiProviderInterface;

/**
 * The endpoints of the media bundle in the OpenAPI description of the node bundle.
 */
final readonly class MediaApiDescription implements OpenApiProviderInterface
{
    private const array STRING = ['type' => 'string'];

    private const array INTEGER = ['type' => 'integer'];

    private const array NULLABLE_STRING = ['type' => ['string', 'null']];

    public function getOperations(): array
    {
        return [
            'hgabka_media_api_folder' => $this->operation('The media of a public folder', 'MediaList', [
                ['name' => 'name', 'description' => 'internal name of the folder', 'schema' => self::STRING],
                ['name' => 'locale', 'schema' => self::STRING],
                ['name' => 'limit', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50]],
                ['name' => 'offset', 'schema' => ['type' => 'integer', 'minimum' => 0, 'default' => 0]],
            ]),
            'hgabka_media_api_media' => $this->operation('A media of a public folder', 'Media', [['name' => 'id', 'schema' => self::INTEGER], ['name' => 'locale', 'schema' => self::STRING]]),
        ];
    }

    public function getSchemas(): array
    {
        return [
            'Media' => $this->object([
                'id' => self::INTEGER,
                'name' => self::NULLABLE_STRING,
                'alt' => self::NULLABLE_STRING,
                'description' => self::NULLABLE_STRING,
                'copyright' => self::NULLABLE_STRING,
                'url' => self::NULLABLE_STRING,
                'contentType' => self::NULLABLE_STRING,
                'width' => ['type' => ['integer', 'null']],
                'height' => ['type' => ['integer', 'null']],
                'focusPoint' => ['type' => ['object', 'array', 'null']],
            ]),
            'MediaList' => $this->object(['folder' => self::STRING, 'locale' => self::STRING, 'total' => self::INTEGER, 'limit' => self::INTEGER, 'offset' => self::INTEGER, 'items' => $this->listOf($this->ref('Media'))]),
        ];
    }

    /**
     * @param list<array<string, mixed>> $parameters
     *
     * @return array<string, mixed>
     */
    private function operation(string $summary, string $schema, array $parameters = []): array
    {
        return [
            'summary' => $summary,
            'tags' => ['media'],
            'parameters' => $parameters,
            'responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => $this->ref($schema)]]]],
        ];
    }

    /**
     * @param array<string, mixed> $properties
     * @param list<string>         $optional
     *
     * @return array<string, mixed>
     */
    private function object(array $properties, array $optional = []): array
    {
        return ['type' => 'object', 'required' => array_values(array_diff(array_keys($properties), $optional)), 'properties' => $properties];
    }

    /**
     * @param array<string, mixed> $items
     *
     * @return array<string, mixed>
     */
    private function listOf(array $items): array
    {
        return ['type' => 'array', 'items' => $items];
    }

    /**
     * @return array{'$ref': string}
     */
    private function ref(string $schema): array
    {
        return ['$ref' => '#/components/schemas/' . $schema];
    }
}
