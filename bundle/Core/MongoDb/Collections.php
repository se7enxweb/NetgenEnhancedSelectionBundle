<?php

declare(strict_types=1);

namespace Netgen\Bundle\EnhancedSelectionBundle\Core\MongoDb;

use Ibexa\DoctrineSchema\MongoDb\CollectionProvider;

/**
 * The collection has the name of the table, as in SQL.
 */
final class Collections implements CollectionProvider
{
    public const string SELECTIONS = 'sckenhancedselection';

    public function getCollections(): array
    {
        return [
            self::SELECTIONS => [
                'counter' => null,
                'fields' => [
                    'contentobject_attribute_id' => ['integer', 0],
                    'contentobject_attribute_version' => ['integer', 0],
                    'identifier' => ['text', ''],
                ],
                'indexes' => [
                    'sckenhancedselection_coaid_coav_iden' => [
                        ['contentobject_attribute_id', 'contentobject_attribute_version', 'identifier'],
                        false,
                    ],
                    'sckenhancedselection_identifier' => [['identifier'], false],
                ],
            ],
        ];
    }
}
