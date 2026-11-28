<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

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
    public function __construct(private CustomObjectVersionManager $versionManager)
    {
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
            CustomItemEvents::ON_CUSTOM_ITEM_LINK_ENTITY   => ['onLinkChange', -1000],
            CustomItemEvents::ON_CUSTOM_ITEM_UNLINK_ENTITY => ['onLinkChange', -1000],
        ];
    }

    public function onObjectSave(CustomObjectEvent $event): void
    {
        if ($event->entityIsNew()) {
            $this->versionManager->storeCurrent($event->getCustomObject());

            return;
        }

        $this->versionManager->bump($event->getCustomObject());
    }

    /**
     * Saving an item with nothing changed is not a movement of the object: the dates the save stamps do not count.
     */
    public function onItemSave(CustomItemEvent $event): void
    {
        $changes = array_diff_key($event->getCustomItem()->getChanges(), array_flip(['dateModified', 'modifiedBy', 'modifiedByUser']));
        if ($event->entityIsNew() || [] !== $changes) {
            $this->onItemChange($event);
        }
    }

    public function onItemChange(CustomItemEvent $event): void
    {
        $this->versionManager->bump($event->getCustomItem()->getCustomObject());
    }

    public function onLinkChange(CustomItemXrefEntityEvent $event): void
    {
        $customItem = $event->getXref()->getCustomItem();
        if (null !== $customItem) {
            $this->versionManager->bump($customItem->getCustomObject());
        }
    }
}
