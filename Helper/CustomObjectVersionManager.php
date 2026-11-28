<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Helper;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObjectVersion;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The integer version of a Custom Object and its history (one definition JSON per version). Any movement of the object (the object and its
 * fields saved, an item created, edited, deleted, linked or unlinked) bumps the version by 1 and stores the definition as it is then. A clone
 * (import) takes the version of its source instead: setVersion(). Plain SQL, so a bump never flushes the unit of work of the caller.
 */
class CustomObjectVersionManager
{
    private bool $suspended = false;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CustomObjectDefinitionExporter $exporter,
        private UserHelper $userHelper,
        private CustomObjectVersionDiff $diff,
        private TranslatorInterface $translator
    ) {
    }

    /**
     * Runs $callback with the automatic bump off (the import sets the version itself at the end).
     *
     * @return mixed
     */
    public function withoutBump(callable $callback)
    {
        $previous        = $this->suspended;
        $this->suspended = true;
        try {
            return $callback();
        } finally {
            $this->suspended = $previous;
        }
    }

    /**
     * @param string|null $note where the version comes from, when it is not a plain edit: 'clone:N' (a clone of version N of the object)
     */
    public function bump(CustomObject $customObject, ?string $note = null): void
    {
        if ($this->suspended || null === $customObject->getId()) {
            return;
        }

        $connection = $this->entityManager->getConnection();
        $connection->executeStatement(
            sprintf('UPDATE %s SET object_version = object_version + 1 WHERE id = :id', $this->objectTable()),
            ['id' => $customObject->getId()]
        );
        $version = (int) $connection->fetchOne(sprintf('SELECT object_version FROM %s WHERE id = :id', $this->objectTable()), ['id' => $customObject->getId()]);

        $customObject->setVersion($version);
        $this->store($customObject, $note);
    }

    /**
     * The first row of the history of an object that was just created (it stays at its starting version).
     */
    public function storeCurrent(CustomObject $customObject, ?string $note = null): void
    {
        if (!$this->suspended && null !== $customObject->getId()) {
            $this->store($customObject, $note);
        }
    }

    public function setVersion(CustomObject $customObject, int $version, ?string $note = null): void
    {
        $this->entityManager->getConnection()->executeStatement(
            sprintf('UPDATE %s SET object_version = :version WHERE id = :id', $this->objectTable()),
            ['version' => $version, 'id' => $customObject->getId()]
        );

        $customObject->setVersion($version);
        $this->store($customObject, $note);
    }

    /**
     * Every version, newest first, as [version, json, date, user]. An object whose current version has no row yet (it existed before the
     * history did) shows its live definition as the newest row.
     *
     * @return array<int, array{version: int, json: string, date: \DateTimeInterface|null, user: string|null, alerts: array<int, array{type: string, message: string, items: string[]}>}>
     */
    public function history(CustomObject $customObject): array
    {
        $rows = [];
        if (null !== $customObject->getId()) {
            $repository = $this->entityManager->getRepository(CustomObjectVersion::class);
            // an object from before the history: its saved definition becomes its first row, so the first edit does not overwrite it
            if (0 === $repository->count(['customObject' => $customObject])) {
                $this->store($customObject);
            }
            $stored = $repository->findBy(
                ['customObject' => $customObject],
                ['version' => 'DESC', 'id' => 'DESC']
            );
            foreach ($stored as $row) {
                $rows[] = [
                    'version' => $row->getVersion(),
                    'json'    => $row->getDefinition(),
                    'date'    => $row->getDateAdded(),
                    'user'    => $row->getCreatedByUser(),
                    'alerts'  => $this->noteAlerts($row->getNote()),
                ];
            }
        }

        if ([] === $rows || $rows[0]['version'] < $customObject->getVersion()) {
            array_unshift($rows, ['version' => $customObject->getVersion(), 'json' => $this->exporter->toJson($customObject), 'date' => null, 'user' => null, 'alerts' => []]);
        }

        // what each version changed in relation to the one before it (the oldest has nothing before it)
        foreach ($rows as $index => $row) {
            if (isset($rows[$index + 1])) {
                $changes = $this->diff->diff((array) json_decode($rows[$index + 1]['json'], true), (array) json_decode($row['json'], true));
                // a clone with nothing different says where it comes from, not also that nothing changed
                if ([] === $rows[$index]['alerts'] || 'info' !== $changes[0]['type'] || [] !== $changes[0]['items']) {
                    $rows[$index]['alerts'] = array_merge($rows[$index]['alerts'], $changes);
                }
            }
        }

        return $rows;
    }

    /**
     * @return array<int, array{type: string, message: string, items: array<int, string>}>
     */
    private function noteAlerts(?string $note): array
    {
        if (null !== $note && str_starts_with($note, 'clone:')) {
            return [['type' => 'info', 'message' => $this->translator->trans('custom.object.history.clone', ['%version%' => substr($note, 6)]), 'items' => []]];
        }

        return [];
    }

    private function store(CustomObject $customObject, ?string $note = null): void
    {
        $user = $this->userHelper->getUser();
        $name = method_exists($user, 'getName') ? $user->getName() : null;

        $this->entityManager->getConnection()->insert($this->versionTable(), [
            'custom_object_id' => $customObject->getId(),
            'version'          => $customObject->getVersion(),
            'definition'       => $this->exporter->toJson($customObject),
            'date_added'       => (new \DateTime('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
            'created_by_user'  => is_string($name) && '' !== $name ? $name : null,
            'note'             => $note,
        ]);
    }

    private function objectTable(): string
    {
        return MAUTIC_TABLE_PREFIX.CustomObject::TABLE_NAME;
    }

    private function versionTable(): string
    {
        return MAUTIC_TABLE_PREFIX.CustomObjectVersion::TABLE_NAME;
    }
}
