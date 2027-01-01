<?php

declare(strict_types=1);

namespace Netgen\Bundle\EnhancedSelectionBundle\Migration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationInterface;
use Ibexa\Contracts\DoctrineSchema\Builder\SchemaBuilderInterface;
use Netgen\Bundle\EnhancedSelectionBundle\Installer\TableCheck;
use Psr\Log\LoggerInterface;

use function in_array;

/**
 * Creates the table of this bundle where it is missing.
 *
 * A new site is installed from the migrations of the packages. The schema event, which describes the same
 * table, is only used to compare a database with its schema.
 */
final class CreateEnhancedSelectionTableMigration extends AbstractMigration implements IbexaMigrationInterface
{
    private const TABLES = ['sckenhancedselection'];

    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly SchemaBuilderInterface $schemaBuilder,
    ) {
        parent::__construct($connection, $logger);
    }

    public static function getTargetVersion(): string
    {
        return '4.6.0';
    }

    public static function getCreationDate(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-29 00:00:00');
    }

    public function getDescription(): string
    {
        return 'Creates the table of the enhanced selection bundle';
    }

    /**
     * MySQL and MariaDB commit by themselves when a table is created.
     */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // Exponential uses the same table. Only this one is looked up: reading the whole schema fails on SQLite
        // where Exponential keeps full-text tables
        if (TableCheck::exists($this->connection, 'sckenhancedselection')) {
            return;
        }

        foreach ($this->schemaBuilder->buildSchema()->getTables() as $table) {
            if (!in_array($table->getObjectName()->toString(), self::TABLES, true)) {
                continue;
            }

            foreach ($this->platform->getCreateTableSQL($table) as $sql) {
                $this->addSql($sql);
            }
        }
    }

    /**
     * The table may be older than this migration and hold data, so it stays.
     */
    public function down(Schema $schema): void {}
}
