<?php

declare(strict_types=1);

namespace Netgen\Bundle\EnhancedSelectionBundle\Tests\Core\MongoDb;

use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Persistence\Content\Type\Handler as ContentTypeHandler;
use Ibexa\Contracts\Core\Persistence\Content\VersionInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\MatchAll;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\Operator;
use Ibexa\Core\Persistence\Legacy\Content\Gateway as ContentGateway;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\Context;
use Ibexa\Core\Persistence\Legacy\MongoDb\Search\Target;
use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Ibexa\Core\Persistence\Legacy\SharedDatabase\ExponentialNames;
use Ibexa\DoctrineSchema\MongoDb\CollectionDefinitions;
use Ibexa\DoctrineSchema\MongoDb\Connection;
use Ibexa\DoctrineSchema\MongoDb\ConnectionSettings;
use Ibexa\DoctrineSchema\MongoDb\IdGenerator;
use Ibexa\DoctrineSchema\MongoDb\SchemaInstaller;
use Netgen\Bundle\EnhancedSelectionBundle\API\Repository\Values\Content\Query\Criterion\EnhancedSelection;
use Netgen\Bundle\EnhancedSelectionBundle\Core\MongoDb\Collections;
use Netgen\Bundle\EnhancedSelectionBundle\Core\MongoDb\CriterionHandler;
use Netgen\Bundle\EnhancedSelectionBundle\Core\MongoDb\StorageGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function getenv;

/**
 * Runs on the server in MONGODB_URL.
 */
#[CoversClass(Collections::class)]
#[CoversClass(CriterionHandler::class)]
#[CoversClass(StorageGateway::class)]
final class MongoDbTest extends TestCase
{
    private Storage $storage;

    private StorageGateway $gateway;

    protected function setUp(): void
    {
        $url = (string) getenv('MONGODB_URL');
        if ($url === '') {
            self::markTestSkipped('The environment variable MONGODB_URL names no server');
        }

        $connection = new Connection(ConnectionSettings::fromUrl($url));
        $connection->runOutsideTransaction(['dropDatabase' => 1]);
        $definitions = new CollectionDefinitions((new Collections())->getCollections());
        self::assertSame([], (new SchemaInstaller($connection, $definitions))->install());
        $this->storage = new Storage($connection, $definitions, new IdGenerator($connection), new ExponentialNames());
        $this->gateway = new StorageGateway($this->storage);
    }

    public function testSelectionsAreStoredPerVersion(): void
    {
        $this->store(10, 1, ['red', 'blue', 'red']);
        $this->store(10, 2, ['green']);
        $this->store(11, 1, ['blue']);

        self::assertEqualsCanonicalizing(['red', 'blue'], $this->load(10, 1));
        self::assertSame(['green'], $this->load(10, 2));

        $this->gateway->deleteFieldData(new VersionInfo(['versionNo' => 1]), [10, 12]);

        self::assertSame([], $this->load(10, 1));
        self::assertSame(['green'], $this->load(10, 2));
        self::assertSame(['blue'], $this->load(11, 1));
    }

    public function testTheCriterionLooksAtTheCurrentVersion(): void
    {
        // Content 1 was red and is green now, content 2 is red, content 3 is red in another field
        foreach ([[1, 10, 1, 7, 'red'], [1, 10, 2, 7, 'green'], [2, 20, 1, 7, 'red'], [3, 30, 1, 8, 'red']] as $row) {
            [$contentId, $fieldId, $version, $definitionId, $identifier] = $row;
            $this->storage->insert(ContentGateway::CONTENT_FIELD_TABLE, [
                'id' => $fieldId,
                'version' => $version,
                'contentobject_id' => $contentId,
                'content_type_field_definition_id' => $definitionId,
            ]);
            $this->store($fieldId, $version, [$identifier]);
        }
        foreach ([1 => 2, 2 => 1, 3 => 1] as $contentId => $version) {
            $this->storage->insert(ContentGateway::CONTENT_ITEM_TABLE, [
                'id' => $contentId,
                'current_version' => $version,
                'remote_id' => 'content-' . $contentId,
            ]);
        }

        self::assertSame([2], $this->find(new EnhancedSelection('color', Operator::EQ, 'red')));
        self::assertSame([1], $this->find(new EnhancedSelection('color', Operator::EQ, 'green')));
        self::assertEqualsCanonicalizing([1, 2], $this->find(new EnhancedSelection('color', Operator::IN, ['red', 'green'])));
        self::assertSame([], $this->find(new EnhancedSelection('color', Operator::EQ, 'blue')));
        self::assertNull(
            $this->createHandler()->getCondition(new MatchAll(), new Context($this->storage, Target::content(), []))
        );
    }

    /**
     * @return int[]
     */
    private function find(EnhancedSelection $criterion): array
    {
        $condition = $this->createHandler()->getCondition(
            $criterion,
            new Context($this->storage, Target::content(), [])
        );
        self::assertNotNull($condition);
        self::assertTrue($condition->isExact());

        return $this->storage->findColumn(ContentGateway::CONTENT_ITEM_TABLE, 'id', $condition->getContent());
    }

    private function createHandler(): CriterionHandler
    {
        $contentTypeHandler = self::createStub(ContentTypeHandler::class);
        $contentTypeHandler->method('getSearchableFieldMap')->willReturn([
            'article' => ['color' => ['field_definition_id' => 7, 'field_type_identifier' => 'sckenhancedselection']],
        ]);

        return new CriterionHandler($contentTypeHandler);
    }

    /**
     * @param string[] $identifiers
     */
    private function store(int $fieldId, int $versionNo, array $identifiers): void
    {
        $this->gateway->storeFieldData(
            new VersionInfo(['versionNo' => $versionNo]),
            new Field(['id' => $fieldId, 'value' => new FieldValue(['externalData' => $identifiers])])
        );
    }

    /**
     * @return string[]
     */
    private function load(int $fieldId, int $versionNo): array
    {
        $field = new Field(['id' => $fieldId, 'value' => new FieldValue()]);
        $this->gateway->getFieldData(new VersionInfo(['versionNo' => $versionNo]), $field);

        return $field->value->externalData;
    }
}
