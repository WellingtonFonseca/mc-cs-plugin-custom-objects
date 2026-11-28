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
    /** Rows shown by history(): the newest ones. */
    private const HISTORY_LIMIT = 50;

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
    /**
     * For the save of the object itself: saving it with nothing different (same fields, same options) is not a movement.
     */
    public function bumpIfDefinitionChanged(CustomObject $customObject): void
    {
        if ($this->suspended || null === $customObject->getId()) {
            return;
        }

        $last = $this->lastStored($customObject);
        if (null !== $last && $this->sameDefinition($last['definition'], $this->exporter->toJson($customObject))) {
            return;
        }

        $this->bump($customObject);
    }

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

        $this->syncVersion($customObject, $version);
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

        $this->syncVersion($customObject, $version);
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
                ['version' => 'DESC', 'id' => 'DESC'],
                self::HISTORY_LIMIT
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

    /**
     * The version was written by plain SQL: the entity and the unit of work's original data take it too, or a later flush would see the
     * property as changed and write the stale number back.
     */
    private function syncVersion(CustomObject $customObject, int $version): void
    {
        $customObject->setVersion($version);
        $unitOfWork = $this->entityManager->getUnitOfWork();
        if ($unitOfWork->isInIdentityMap($customObject)) {
            $unitOfWork->setOriginalEntityProperty(spl_object_id($customObject), 'version', $version);
        }
    }

    private function store(CustomObject $customObject, ?string $note = null): void
    {
        $definition = $this->exporter->toJson($customObject);
        if (null === $note) {
            // the definition did not change (an item was edited): the last row only moves to the new number, no new row
            $last = $this->lastStored($customObject);
            if (null !== $last && $this->sameDefinition($last['definition'], $definition)) {
                $this->entityManager->getConnection()->update(
                    $this->versionTable(),
                    ['version' => $customObject->getVersion(), 'definition' => $definition],
                    ['id' => $last['id']]
                );

                return;
            }
        }

        $user = $this->userHelper->getUser();
        $name = method_exists($user, 'getName') ? $user->getName() : null;

        $this->entityManager->getConnection()->insert($this->versionTable(), [
            'custom_object_id' => $customObject->getId(),
            'version'          => $customObject->getVersion(),
            'definition'       => $definition,
            'date_added'       => (new \DateTime('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
            'created_by_user'  => is_string($name) && '' !== $name ? $name : null,
            'note'             => $note,
        ]);
    }

    /**
     * @return array{id: mixed, definition: string}|null
     */
    private function lastStored(CustomObject $customObject): ?array
    {
        $last = $this->entityManager->getConnection()->fetchAssociative(
            sprintf('SELECT id, definition FROM %s WHERE custom_object_id = :id ORDER BY version DESC, id DESC LIMIT 1', $this->versionTable()),
            ['id' => $customObject->getId()]
        );

        return is_array($last) ? $last : null;
    }

    /**
     * Two definitions are the same when only the number of the version differs (the JSON carries it).
     */
    private function sameDefinition(string $a, string $b): bool
    {
        $a = (array) json_decode($a, true);
        $b = (array) json_decode($b, true);
        unset($a['objectVersion'], $b['objectVersion']);

        return $a === $b;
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
