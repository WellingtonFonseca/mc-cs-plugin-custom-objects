<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;

/**
 * One row of the History tab: the definition JSON (CustomObjectDefinitionExporter) of a Custom Object as it was when it reached `version`.
 */
class CustomObjectVersion
{
    public const TABLE_NAME = 'custom_object_version';

    private ?int $id = null;

    public function __construct(
        private CustomObject $customObject,
        private int $version,
        private string $definition,
        private \DateTimeInterface $dateAdded,
        private ?string $createdByUser = null,
        private ?string $note = null
    ) {
    }

    public static function loadMetadata(ORM\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);

        $builder->setTable(self::TABLE_NAME)
            ->addIndex(['custom_object_id', 'version'], 'custom_object_version_idx');

        $builder->addId();
        $builder->createManyToOne('customObject', CustomObject::class)
            ->addJoinColumn('custom_object_id', 'id', false, false, 'CASCADE')
            ->build();
        $builder->addField('version', Types::INTEGER);
        $builder->createField('definition', Types::TEXT)->length(16777215)->build();
        $builder->addNamedField('dateAdded', Types::DATETIME_MUTABLE, 'date_added');
        $builder->addNullableField('createdByUser', Types::STRING, 'created_by_user');
        $builder->addNullableField('note', Types::STRING);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCustomObject(): CustomObject
    {
        return $this->customObject;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getDefinition(): string
    {
        return $this->definition;
    }

    public function getDateAdded(): \DateTimeInterface
    {
        return $this->dateAdded;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getCreatedByUser(): ?string
    {
        return $this->createdByUser;
    }
}
