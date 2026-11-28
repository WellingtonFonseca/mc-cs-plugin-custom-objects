<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use MauticPlugin\CustomObjectsBundle\CustomItemEvents;
use MauticPlugin\CustomObjectsBundle\CustomObjectEvents;
use MauticPlugin\CustomObjectsBundle\Event\CustomItemEvent;
use MauticPlugin\CustomObjectsBundle\Event\CustomItemXrefEntityEvent;
use MauticPlugin\CustomObjectsBundle\Event\CustomObjectEvent;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectVersionManager;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Any movement of a Custom Object bumps its version (CustomObjectVersionManager): the object and its fields saved, an item created, edited,
 * deleted, linked or unlinked.
 */
class CustomObjectVersionSubscriber implements EventSubscriberInterface
{
    /** @var \WeakMap<object, string[]> the signatures counted per item; it goes with the entity, so a reused object id never matches */
    private \WeakMap $countedChanges;

    /** @var array<int, bool> */
    private array $persistedLinks = [];

    public function __construct(private CustomObjectVersionManager $versionManager, private EntityManagerInterface $entityManager)
    {
        $this->countedChanges = new \WeakMap();
    }

    /**
     * @return mixed[]
     */
    public static function getSubscribedEvents(): array
    {
        return [
            CustomObjectEvents::ON_CUSTOM_OBJECT_POST_SAVE => 'onObjectSave',
            CustomItemEvents::ON_CUSTOM_ITEM_POST_SAVE     => 'onItemSave',
            CustomItemEvents::ON_CUSTOM_ITEM_POST_DELETE   => 'onItemChange',
            // after the subscribers that save or delete the link
            CustomItemEvents::ON_CUSTOM_ITEM_LINK_ENTITY   => [['rememberLink', 2000], ['onLinkChange', -1000]],
            CustomItemEvents::ON_CUSTOM_ITEM_UNLINK_ENTITY => [['rememberLink', 2000], ['onUnlinkChange', -1000]],
        ];
    }

    public function onObjectSave(CustomObjectEvent $event): void
    {
        if ($event->entityIsNew()) {
            $this->versionManager->storeCurrent($event->getCustomObject());

            return;
        }

        $this->versionManager->bumpIfDefinitionChanged($event->getCustomObject());
    }

    /**
     * Saving an item with nothing changed is not a movement of the object: the dates the save stamps do not count. (entityIsNew() is not used: the edit form flags the item as new, so it is true on every save.)
     */
    public function onItemSave(CustomItemEvent $event): void
    {
        $changes = array_diff_key($event->getCustomItem()->getChanges(), array_flip(['dateModified', 'modifiedBy', 'modifiedByUser', 'checkedOut', 'checkedOutBy', 'checkedOutByUser']));
        // a value that only changed its type ("5" and 5) is not a change
        foreach ($changes as $key => $change) {
            if (str_starts_with((string) $key, 'customfieldvalue:') && is_array($change) && 2 === count($change) && $this->normalize($change[0]) === $this->normalize($change[1])) {
                unset($changes[$key]);
            }
        }
        // the controller saves the item again to unlock it, and the changes of the first save are still on the entity: count them once
        $item      = $event->getCustomItem();
        $signature = md5((string) json_encode($changes, JSON_PARTIAL_OUTPUT_ON_ERROR));
        $counted   = $this->countedChanges[$item] ?? [];
        if (($item->hasBeenInserted() || [] !== $changes) && !in_array($signature, $counted, true)) {
            $counted[]                  = $signature;
            $this->countedChanges[$item] = $counted;
            $this->onItemChange($event);
        }
    }

    public function onItemChange(CustomItemEvent $event): void
    {
        $this->versionManager->bump($event->getCustomItem()->getCustomObject());
    }

    /**
     * Before the link is saved or deleted: was this xref already in the database? Linking what is linked, or unlinking what is not, moves nothing.
     */
    public function rememberLink(CustomItemXrefEntityEvent $event): void
    {
        $this->persistedLinks[spl_object_id($event->getXref())] = $this->entityManager->contains($event->getXref());
    }

    public function onLinkChange(CustomItemXrefEntityEvent $event): void
    {
        if (!($this->persistedLinks[spl_object_id($event->getXref())] ?? false)) {
            $this->bumpForLink($event);
        }
    }

    public function onUnlinkChange(CustomItemXrefEntityEvent $event): void
    {
        if ($this->persistedLinks[spl_object_id($event->getXref())] ?? false) {
            $this->bumpForLink($event);
        }
    }

    private function bumpForLink(CustomItemXrefEntityEvent $event): void
    {
        $customItem = $event->getXref()->getCustomItem();
        if (null !== $customItem) {
            $this->versionManager->bump($customItem->getCustomObject());
        }
    }

    /**
     * @param mixed $value
     */
    private function normalize($value): string
    {
        // null, '' and [] are all "no value" (an empty multiselect is null in the database and [] in the form)
        if (null === $value || '' === $value || [] === $value) {
            return '';
        }

        // a browser posts a textarea with \r\n where the API stored \n
        return is_scalar($value) ? str_replace("\r\n", "\n", (string) $value) : (string) json_encode($value);
    }
}
