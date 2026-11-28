<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\DTO;

use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;

/**
 * What an import of a definition did: the object (created, or the existing one that received fields), the aliases of the fields added and the
 * fields of the file that were left out because the object already has them, and the ones among those whose type differs from the type in the
 * file (a text each, already translated: the two instances have drifted apart), the title of a category that does not exist yet and is made with
 * the object, and the added fields that are required in an object that
 * already has items (those items have them empty).
 */
class CustomObjectDefinitionImportResult
{
    /**
     * @param string[] $addedAliases
     * @param string[] $typeMismatches
     * @param string[] $requiredWithItems
     * @param string[] $optionChanges     a text per existing select field that received options or new labels
     * @param array<string, array<string, string[]>> $optionDelta the same, by kind: added / changed / removed => field alias => lines
     */
    public function __construct(
        private CustomObject $customObject,
        private bool $created,
        private array $addedAliases,
        private array $typeMismatches = [],
        private array $requiredWithItems = [],
        private ?string $createdCategory = null,
        private array $optionChanges = [],
        private array $optionDelta = [],
        private ?int $sourceVersion = null,
        private ?int $previousVersion = null,
        private bool $forced = false
    ) {
    }

    /**
     * The same result with the versions of an import: the one of the file, the one the object had here (null for a new object) and whether
     * an older file was forced over a newer object.
     */
    public function withVersions(?int $sourceVersion, ?int $previousVersion, bool $forced): self
    {
        $copy                  = clone $this;
        $copy->sourceVersion   = $sourceVersion;
        $copy->previousVersion = $previousVersion;
        $copy->forced          = $forced;

        return $copy;
    }

    public function getSourceVersion(): ?int
    {
        return $this->sourceVersion;
    }

    public function getPreviousVersion(): ?int
    {
        return $this->previousVersion;
    }

    /**
     * True when the file puts the object at another version than the one it has (a new object counts as a change).
     */
    public function movesVersion(): bool
    {
        return null !== $this->sourceVersion && $this->sourceVersion !== $this->previousVersion;
    }

    public function isForced(): bool
    {
        return $this->forced;
    }

    /**
     * What happened to the options of the select fields that exist, by kind (added, changed, removed): field alias => lines.
     *
     * @return array<string, array<string, string[]>>
     */
    public function getOptionDelta(): array
    {
        return $this->optionDelta;
    }

    public function getCustomObject(): CustomObject
    {
        return $this->customObject;
    }

    public function isCreated(): bool
    {
        return $this->created;
    }

    /**
     * @return string[]
     */
    public function getAddedAliases(): array
    {
        return $this->addedAliases;
    }

    /**
     * @return string[]
     */
    public function getTypeMismatches(): array
    {
        return $this->typeMismatches;
    }

    /**
     * @return string[]
     */
    public function getRequiredWithItems(): array
    {
        return $this->requiredWithItems;
    }

    /**
     * @return string[]
     */
    public function getOptionChanges(): array
    {
        return $this->optionChanges;
    }

    public function getCreatedCategory(): ?string
    {
        return $this->createdCategory;
    }
}
