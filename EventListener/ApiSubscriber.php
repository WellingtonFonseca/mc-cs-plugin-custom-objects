<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Mautic\ApiBundle\ApiEvents;
use Mautic\ApiBundle\Event\ApiEntityEvent;
use Mautic\LeadBundle\Controller\Api\LeadApiController;
use Mautic\LeadBundle\Entity\Lead;
use MauticPlugin\CustomObjectsBundle\CustomFieldType\CheckboxGroupType;
use MauticPlugin\CustomObjectsBundle\CustomFieldType\DateTimeType;
use MauticPlugin\CustomObjectsBundle\CustomFieldType\DateType;
use MauticPlugin\CustomObjectsBundle\CustomFieldType\DecimalType;
use MauticPlugin\CustomObjectsBundle\CustomFieldType\IntType;
use MauticPlugin\CustomObjectsBundle\CustomFieldType\MultiselectType;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\InvalidValueException;
use MauticPlugin\CustomObjectsBundle\Helper\ItemFieldFilter;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Model\CustomItemModel;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\ConfigProvider;
use MauticPlugin\CustomObjectsBundle\Provider\CustomItemPermissionProvider;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private ConfigProvider $configProvider,
        private CustomObjectModel $customObjectModel,
        private CustomItemModel $customItemModel,
        private CustomItemPermissionProvider $permissionProvider
    ) {
    }

    /**
     * @return mixed[]
     */
    public static function getSubscribedEvents(): array
    {
        return [
            ApiEvents::API_ON_ENTITY_PRE_SAVE  => 'validateCustomObjectsInContactRequest',
            ApiEvents::API_ON_ENTITY_POST_SAVE => 'saveCustomObjectsInContactRequest',
        ];
    }

    public function validateCustomObjectsInContactRequest(ApiEntityEvent $event): void
    {
        $this->saveCustomItems($event, true);
    }

    public function saveCustomObjectsInContactRequest(ApiEntityEvent $event): void
    {
        $this->saveCustomItems($event);
    }

    /**
     * @throws NotFoundException
     * @throws InvalidValueException
     */
    private function saveCustomItems(ApiEntityEvent $event, bool $dryRun = false): void
    {
        try {
            $customObjectsPayload = $this->getCustomObjectsFromContactCreateRequest(
                $event->getEntityRequestParameters(),
                $event->getRequest()
            );
        } catch (\InvalidArgumentException) {
            return;
        }

        /** @var Lead $contact */
        $contact = $event->getEntity();

        foreach ($customObjectsPayload['data'] as $customObjectData) {
            if (empty($customObjectData['data']) || !is_array($customObjectData['data'])) {
                continue;
            }

            $customObject = $this->getCustomObject($customObjectData);

            foreach ($customObjectData['data'] as $customItemData) {
                $customItemData = $this->trimMatchAttributes($customItemData, $customObjectData['match'] ?? null);
                $customItem     = $this->getCustomItem($customObject, $customItemData, $customObjectData['match'] ?? null);
                $customItem = $this->populateCustomItemWithRequestData($customItem, $customItemData);
                $customItem->setDefaultValuesForMissingFields();

                $customItem = $this->customItemModel->save($customItem, $dryRun);

                if (!$dryRun) {
                    $this->customItemModel->linkEntity($customItem, 'contact', (int) $contact->getId());
                }
            }
        }
    }

    /**
     * @param mixed[] $entityRequestParameters
     *
     * @return mixed[]
     *
     * @throws \InvalidArgumentException
     */
    private function getCustomObjectsFromContactCreateRequest(array $entityRequestParameters, Request $request): array
    {
        if (!$this->configProvider->pluginIsEnabled()) {
            throw new \InvalidArgumentException('Custom Object Plugin is disabled');
        }

        if (1 !== preg_match('~^'.preg_quote(LeadApiController::class, '~').'(::|:)(new|edit)(Entity|Entities)Action$~i', $request->attributes->get('_controller'))) {
            throw new \InvalidArgumentException('Not a API request we care about');
        }

        if (empty($entityRequestParameters['customObjects']['data']) || !is_array($entityRequestParameters['customObjects']['data'])) {
            throw new \InvalidArgumentException('The request payload does not contain any custom items in the customObjects attribute.');
        }

        return $entityRequestParameters['customObjects'];
    }

    /**
     * @param mixed[] $customObjectData
     *
     * @throws NotFoundException|\InvalidArgumentException
     */
    private function getCustomObject(array $customObjectData): CustomObject
    {
        try {
            if (isset($customObjectData['id'])) {
                return $this->customObjectModel->fetchEntity((int) $customObjectData['id']);
            } elseif (isset($customObjectData['alias'])) {
                return $this->customObjectModel->fetchEntityByAlias($customObjectData['alias']);
            }

            throw new \InvalidArgumentException('customObject[data][][id] or customObject[data][][alias] must exist in the request to identify a Custom Object.', Response::HTTP_BAD_REQUEST);
        } catch (NotFoundException $e) {
            throw new NotFoundException($e->getMessage(), Response::HTTP_BAD_REQUEST, $e);
        }
    }

    /**
     * @param mixed[] $customItemData
     * @param mixed   $match          optional list of field aliases that identify an existing item (upsert key)
     *
     * @throws NotFoundException
     */
    private function getCustomItem(CustomObject $customObject, array $customItemData, mixed $match = null): CustomItem
    {
        if (empty($customItemData['id'])) {
            if (null !== $match) {
                $found = $this->findCustomItemByMatch($customObject, $customItemData, $match);
                if (null !== $found) {
                    $this->assertAllowed(fn () => $this->permissionProvider->canEdit($found));

                    return $this->customItemModel->populateCustomFields($found);
                }
            }

            $this->assertAllowed(fn () => $this->permissionProvider->canCreate((int) $customObject->getId()));

            return new CustomItem($customObject);
        }

        try {
            $customItem = $this->customItemModel->fetchEntity((int) $customItemData['id']);

            return $this->customItemModel->populateCustomFields($customItem);
        } catch (NotFoundException $e) {
            throw new NotFoundException($e->getMessage(), Response::HTTP_BAD_REQUEST, $e);
        }
    }

    /**
     * @throws NotFoundException (code 403) when the permission check fails
     */
    private function assertAllowed(callable $check): void
    {
        try {
            $check();
        } catch (ForbiddenException $e) {
            throw new NotFoundException($e->getMessage(), Response::HTTP_FORBIDDEN, $e);
        }
    }

    /**
     * Indexed lookup (EXISTS on the field value tables); never loads the items of the object.
     *
     * @param mixed[] $customItemData
     *
     * @throws NotFoundException (code 400) when the match is invalid or ambiguous
     */
    private function findCustomItemByMatch(CustomObject $customObject, array $customItemData, mixed $match): ?CustomItem
    {
        if (!is_array($match) || [] === $match) {
            throw new NotFoundException('customObjects.data[].match must be a non-empty list of field aliases.', Response::HTTP_BAD_REQUEST);
        }

        $fieldsByAlias = [];
        foreach ($customObject->getCustomFields() as $field) {
            $fieldsByAlias[$field->getAlias()] = $field;
        }

        $attributes = is_array($customItemData['attributes'] ?? null) ? $customItemData['attributes'] : [];
        $filter     = new ItemFieldFilter();
        $qb         = $this->customItemModel->getRepository()->createQueryBuilder(CustomItem::TABLE_ALIAS)
            ->andWhere(CustomItem::TABLE_ALIAS.'.customObject = :customObject')
            ->setParameter('customObject', $customObject)
            ->setMaxResults(2);

        foreach ($match as $fieldAlias) {
            if (!is_string($fieldAlias)) {
                throw new NotFoundException('customObjects.data[].match must be a list of field alias strings.', Response::HTTP_BAD_REQUEST);
            }
        }

        $index = 0;
        foreach (array_unique($match) as $fieldAlias) {
            if (!is_string($fieldAlias) || !isset($fieldsByAlias[$fieldAlias])) {
                throw new NotFoundException(sprintf("match field '%s' does not exist on Custom Object '%s'.", is_scalar($fieldAlias) ? $fieldAlias : gettype($fieldAlias), $customObject->getAlias()), Response::HTTP_BAD_REQUEST);
            }

            if (!isset($attributes[$fieldAlias]) || !is_scalar($attributes[$fieldAlias]) || '' === trim((string) $attributes[$fieldAlias])) {
                throw new NotFoundException(sprintf("match field '%s' needs a value in attributes.", $fieldAlias), Response::HTTP_BAD_REQUEST);
            }

            $type  = $fieldsByAlias[$fieldAlias]->getType();
            $value = trim((string) $attributes[$fieldAlias]);

            if (in_array($type, [MultiselectType::NAME, CheckboxGroupType::NAME], true)) {
                throw new NotFoundException(sprintf("match field '%s' cannot be used as a match key (multi-value type).", $fieldAlias), Response::HTTP_BAD_REQUEST);
            }

            if (in_array($type, [IntType::NAME, DecimalType::NAME, DateType::NAME, DateTimeType::NAME], true) && 1 === preg_match('/^\s*(>=|<=|>|<|=)/', $value)) {
                throw new NotFoundException(sprintf("match field '%s' must be an exact value, without operator.", $fieldAlias), Response::HTTP_BAD_REQUEST);
            }

            $canonical = [
                IntType::NAME     => ['/^[+-]?\d+$/', 'an integer'],
                DecimalType::NAME => ['/^[+-]?\d+(\.\d{1,6})?$/', 'a decimal with "." and up to 6 decimals'],
                DateType::NAME    => ['/^\d{4}-\d{2}-\d{2}$/', 'a date as YYYY-MM-DD'],
            ];
            if (isset($canonical[$type]) && 1 !== preg_match($canonical[$type][0], $value)) {
                throw new NotFoundException(sprintf("match field '%s' must be %s.", $fieldAlias, $canonical[$type][1]), Response::HTTP_BAD_REQUEST);
            }

            if (DateTimeType::NAME === $type && 1 !== preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $value)) {
                throw new NotFoundException(sprintf("match field '%s' needs a full date and time (YYYY-MM-DD HH:MM[:SS]).", $fieldAlias), Response::HTTP_BAD_REQUEST);
            }

            try {
                $filter->apply($qb, CustomItem::TABLE_ALIAS, $fieldsByAlias[$fieldAlias], $value, ItemFieldFilter::TEXT_EQUALS, $index++);
            } catch (InvalidValueException|\UnexpectedValueException $e) {
                throw new NotFoundException(sprintf("match field '%s': %s", $fieldAlias, $e->getMessage()), Response::HTTP_BAD_REQUEST, $e);
            }
        }

        $items = $qb->getQuery()->getResult();

        if (count($items) > 1) {
            $key = [];
            foreach ($match as $fieldAlias) {
                $key[] = $fieldAlias.'='.trim((string) $attributes[$fieldAlias]);
            }

            throw new NotFoundException(sprintf("match is ambiguous: more than one item of '%s' has %s.", $customObject->getAlias(), implode(', ', $key)), Response::HTTP_BAD_REQUEST);
        }

        return $items[0] ?? null;
    }

    /**
     * Match values are looked up trimmed, so they must be stored trimmed too (else repeated requests duplicate).
     *
     * @param mixed[] $customItemData
     *
     * @return mixed[]
     */
    private function trimMatchAttributes(array $customItemData, mixed $match): array
    {
        if (!is_array($match) || !is_array($customItemData['attributes'] ?? null)) {
            return $customItemData;
        }

        foreach ($match as $fieldAlias) {
            if (is_string($fieldAlias) && is_string($customItemData['attributes'][$fieldAlias] ?? null)) {
                $customItemData['attributes'][$fieldAlias] = trim($customItemData['attributes'][$fieldAlias]);
            }
        }

        return $customItemData;
    }

    /**
     * @param mixed[] $customItemData
     *
     * @throws NotFoundException
     */
    private function populateCustomItemWithRequestData(CustomItem $customItem, array $customItemData): CustomItem
    {
        if (!empty($customItemData['name'])) {
            $customItem->setName($customItemData['name']);
        }

        if (!empty($customItemData['attributes']) && is_array($customItemData['attributes'])) {
            foreach ($customItemData['attributes'] as $fieldAlias => $value) {
                try {
                    $customFieldValue = $customItem->findCustomFieldValueForFieldAlias($fieldAlias);
                    $customFieldValue->setValue($value);
                } catch (NotFoundException $e) {
                    try {
                        $customItem->createNewCustomFieldValueByFieldAlias($fieldAlias, $value);
                    } catch (NotFoundException $e) {
                        throw new NotFoundException($e->getMessage(), Response::HTTP_BAD_REQUEST, $e);
                    }
                }
            }
        }

        return $customItem;
    }
}
