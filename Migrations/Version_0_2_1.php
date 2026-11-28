<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\SchemaException;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

/**
 * Version of a Custom Object (custom_object.object_version, 1 for the objects that exist) and the history table (one definition JSON per version).
 */
class Version_0_2_1 extends AbstractMigration
{
    private string $table = 'custom_object';

    private string $historyTable = 'custom_object_version';

    protected function isApplicable(Schema $schema): bool
    {
        try {
            return !$schema->getTable($this->concatPrefix($this->table))->hasColumn('object_version');
        } catch (SchemaException) {
            return false;
        }
    }

    protected function up(): void
    {
        $table   = $this->concatPrefix($this->table);
        $history = $this->concatPrefix($this->historyTable);

        $this->addSql(sprintf('ALTER TABLE %s ADD object_version INT DEFAULT 1 NOT NULL', $table));
        $this->addSql(sprintf(
            'CREATE TABLE IF NOT EXISTS %1$s (id INT AUTO_INCREMENT NOT NULL, custom_object_id INT NOT NULL, version INT NOT NULL, definition MEDIUMTEXT NOT NULL, date_added DATETIME NOT NULL, created_by_user VARCHAR(255) DEFAULT NULL, note VARCHAR(255) DEFAULT NULL, INDEX custom_object_version_idx (custom_object_id, version), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB',
            $history
        ));
        $this->addSql(sprintf(
            'ALTER TABLE %1$s ADD CONSTRAINT %2$s FOREIGN KEY (custom_object_id) REFERENCES %3$s (id) ON DELETE CASCADE',
            $history,
            $this->generatePropertyName($this->historyTable, 'fk', ['custom_object_id']),
            $table
        ));
    }
}
