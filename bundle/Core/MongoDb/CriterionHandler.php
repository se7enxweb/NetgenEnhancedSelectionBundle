<?php

declare(strict_types=1);

namespace Netgen\Bundle\EnhancedSelectionBundle\Core\MongoDb;

use Ibexa\Contracts\Core\Persistence\Content\Type\Handler as ContentTypeHandler;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\CriterionInterface;
use Ibexa\Core\Base\Exceptions\InvalidArgumentException;
use Ibexa\Core\Persistence\Legacy\Content\Gateway as ContentGateway;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\Condition;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\Context;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\CriterionHandler as CriterionHandlerInterface;
use Netgen\Bundle\EnhancedSelectionBundle\API\Repository\Values\Content\Query\Criterion\EnhancedSelection;

use function array_column;
use function array_unique;
use function array_values;

/**
 * Translates the criterion of this package for MongoDB. The search calls it inside of one Storage::readAtOnce().
 */
final class CriterionHandler implements CriterionHandlerInterface
{
    private ContentTypeHandler $contentTypeHandler;

    public function __construct(ContentTypeHandler $contentTypeHandler)
    {
        $this->contentTypeHandler = $contentTypeHandler;
    }

    public function getCondition(CriterionInterface $criterion, Context $context): ?Condition
    {
        // The filters of the repository do not know this criterion on SQL either
        if (!$criterion instanceof EnhancedSelection || $context->getTarget()->isFiltering()) {
            return null;
        }

        $definitionIds = $this->getFieldDefinitionIds($criterion->target);
        $selections = $context->findRows(
            Collections::SELECTIONS,
            ['contentobject_attribute_id', 'contentobject_attribute_version'],
            ['identifier' => ['in' => array_values((array) $criterion->value)]]
        );

        if ($selections === null) {
            return Condition::unknown();
        }

        $selected = [];
        foreach ($selections as $selection) {
            $selected[$selection['contentobject_attribute_id']][$selection['contentobject_attribute_version']] = true;
        }

        $fields = $context->findRows(
            ContentGateway::CONTENT_FIELD_TABLE,
            ['id', 'version', 'contentobject_id'],
            [
                'id' => ['ids' => array_values(array_unique(array_column($selections, 'contentobject_attribute_id')))],
                'content_type_field_definition_id' => ['in' => $definitionIds],
            ],
            'contentobject_id'
        );

        if ($fields === null) {
            return Condition::unknown();
        }

        $currentVersions = array_column(
            $context->getStorage()->findColumns(
                ContentGateway::CONTENT_ITEM_TABLE,
                ['id', 'current_version'],
                ['id' => ['ids' => array_values(array_unique(array_column($fields, 'contentobject_id')))]]
            ),
            'current_version',
            'id'
        );

        $contentIds = [];
        foreach ($fields as $field) {
            if (
                isset($selected[$field['id']][$field['version']])
                && ($currentVersions[$field['contentobject_id']] ?? null) === $field['version']
            ) {
                $contentIds[$field['contentobject_id']] = $field['contentobject_id'];
            }
        }

        return Condition::contentIn(array_values($contentIds));
    }

    /**
     * @return int[]
     */
    private function getFieldDefinitionIds(string $fieldIdentifier): array
    {
        $ids = [];
        foreach ($this->contentTypeHandler->getSearchableFieldMap() as $fields) {
            if (($fields[$fieldIdentifier]['field_type_identifier'] ?? null) === 'sckenhancedselection') {
                $ids[] = (int) $fields[$fieldIdentifier]['field_definition_id'];
            }
        }

        if ($ids === []) {
            throw new InvalidArgumentException(
                '$criterion->target',
                "No searchable fields found for the given criterion target '{$fieldIdentifier}'."
            );
        }

        return $ids;
    }
}
