<?php

declare(strict_types=1);

namespace Netgen\Bundle\EnhancedSelectionBundle\Core\MongoDb;

use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\VersionInfo;
use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Netgen\Bundle\EnhancedSelectionBundle\Core\FieldType\EnhancedSelection\EnhancedSelectionStorage\Gateway;

use function array_unique;
use function array_values;

final class StorageGateway extends Gateway
{
    private Storage $storage;

    public function __construct(Storage $storage)
    {
        $this->storage = $storage;
    }

    public function storeFieldData(VersionInfo $versionInfo, Field $field): void
    {
        $rows = [];

        foreach ($field->value->externalData as $identifier) {
            $rows[] = [
                'contentobject_attribute_id' => $field->id,
                'contentobject_attribute_version' => $versionInfo->versionNo,
                'identifier' => $identifier,
            ];
        }

        $this->storage->insertAll(Collections::SELECTIONS, $rows);
    }

    public function getFieldData(VersionInfo $versionInfo, Field $field): void
    {
        $field->value->externalData = array_values(
            array_unique(
                $this->storage->findColumn(Collections::SELECTIONS, 'identifier', [
                    'contentobject_attribute_id' => $field->id,
                    'contentobject_attribute_version' => $versionInfo->versionNo,
                ])
            )
        );
    }

    public function deleteFieldData(VersionInfo $versionInfo, array $fieldIds): void
    {
        $this->storage->delete(Collections::SELECTIONS, [
            'contentobject_attribute_id' => ['in' => array_values($fieldIds)],
            'contentobject_attribute_version' => $versionInfo->versionNo,
        ]);
    }
}
