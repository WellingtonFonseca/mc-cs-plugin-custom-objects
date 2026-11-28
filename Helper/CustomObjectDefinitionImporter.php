<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Helper;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Mautic\CategoryBundle\Entity\Category;
use Mautic\CategoryBundle\Model\CategoryModel;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\CustomObjectsBundle\DTO\CustomObjectDefinitionImportResult;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField\Params;
use MauticPlugin\CustomObjectsBundle\Entity\CustomFieldFactory;
use MauticPlugin\CustomObjectsBundle\Entity\CustomFieldOption;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\DefinitionAlreadyExistsException;
use MauticPlugin\CustomObjectsBundle\Exception\DefinitionImportException;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Model\CustomItemModel;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Repository\CustomFieldRepository;
use MauticPlugin\CustomObjectsBundle\Repository\CustomObjectRepository;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Imports the JSON of CustomObjectDefinitionExporter (the Clone tab of another instance). An alias that is new creates the object, with all
 * its fields and options, no items. An alias that exists only RECEIVES the fields of the file that the object does not have yet (by the
 * alias of the field); what the object already has is never changed, and the data of the object in the file (names, type, related objects)
 * is ignored. Everything wrong with the file is collected first and thrown together (DefinitionImportException), so one attempt shows all of
 * it, and nothing is saved unless there is no error. With $apply false nothing is saved either way: it answers what an import WOULD do (the
 * check shown before the person confirms). The optional `isPublished` of the file (default true) is read only for a new object: the exporter
 * does not write it. The `order` of the file only gives the sequence of the new fields: in a new object they
 * are numbered 0, 1, 2...; in an existing one they continue after the last number it uses.
 */
class CustomObjectDefinitionImporter
{
    private const CATEGORY_BUNDLE = 'global';

    public function __construct(
        private CustomObjectModel $customObjectModel,
        private CustomObjectRepository $customObjectRepository,
        private CustomFieldRepository $customFieldRepository,
        private CustomFieldFactory $customFieldFactory,
        private CustomItemModel $customItemModel,
        private CategoryModel $categoryModel,
        private CustomObjectPermissionProvider $permissionProvider,
        private CorePermissions $security,
        private ValidatorInterface $validator,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
        private CustomObjectVersionManager $versionManager
    ) {
    }

    /**
     * With $createOnly an alias that exists is refused (DefinitionAlreadyExistsException) before anything else is read or saved, instead of
     * receiving the missing fields: what the REST create needs.
     *
     * @throws DefinitionImportException
     */
    public function import(string $json, bool $apply = true, bool $createOnly = false, bool $force = false): CustomObjectDefinitionImportResult
    {
        $source   = $this->sourceVersion($json);
        $existing = null !== $source && !$createOnly ? $this->findExisting((array) json_decode($json, true)) : null;
        if ($existing instanceof CustomObject && $source < $existing->getVersion() && !$force) {
            throw new DefinitionImportException([$this->t('custom.object.import.error.older', [
                '%alias%'  => (string) $existing->getAlias(),
                '%source%' => (string) $source,
                '%target%' => (string) $existing->getVersion(),
            ])]);
        }

        $previous = $existing instanceof CustomObject ? $existing->getVersion() : null;
        $forced   = $existing instanceof CustomObject && $source < $existing->getVersion();

        if (null === $source || !$apply) {
            $result = $this->importDefinition($json, $apply, $createOnly);

            return null === $source ? $result : $result->withVersions($source, $previous, $forced);
        }

        // the target takes the version of the source (a clone of version 7 is at 7), with one history row, not one per save of the import
        $result = $this->versionManager->withoutBump(fn (): CustomObjectDefinitionImportResult => $this->importDefinition($json, $apply, $createOnly));
        $object = $result->getCustomObject();
        $note   = 'clone:'.$source;
        if ($forced) {
            // an older version over a newer object does NOT bring the old number back: it is the next version, and its history row says where it comes from
            $this->versionManager->bump($object, $note);
        } elseif ($result->isCreated() || $object->getVersion() !== $source) {
            // a created object takes the source number and its first history row; no bump
            $this->versionManager->setVersion($object, $source, $note);
        } elseif ([] !== $result->getAddedAliases() || [] !== $result->getOptionChanges()) {
            $this->versionManager->bump($object, $note);
        }

        return $result->withVersions($source, $previous, $forced);
    }

    /**
     * The `objectVersion` of the file (what the exporter writes), null when the file has none or it is not a positive integer (the
     * validation then names it).
     */
    private function sourceVersion(string $json): ?int
    {
        $definition = json_decode($json, true);
        $version    = is_array($definition) ? ($definition['objectVersion'] ?? null) : null;

        return is_int($version) && $version >= 1 ? $version : null;
    }

    private function importDefinition(string $json, bool $apply, bool $createOnly): CustomObjectDefinitionImportResult
    {
        $definition = json_decode($json, true);
        if (!is_array($definition)) {
            throw new DefinitionImportException([$this->t('custom.object.import.error.json')]);
        }

        $existing = $this->findExisting($definition);
        if ($createOnly && $existing instanceof CustomObject) {
            throw new DefinitionAlreadyExistsException([$this->t('custom.object.import.error.exists', ['%alias%' => (string) $existing->getAlias()])]);
        }

        $errors   = $this->validateObject($definition);
        if ($existing instanceof CustomObject) {
            $errors = array_merge($errors, $this->validateExisting($existing));
        }

        $fields = [];
        if (isset($definition['customFields']) && is_array($definition['customFields'])) {
            // a list: the position of a field in a message is its place in the file, whatever the keys of the JSON
            $fields = array_values($definition['customFields']);
            $own    = $existing instanceof CustomObject ? $this->aliasesOf($existing) : [];
            $errors = array_merge($errors, $this->validateFields($fields, $own));
            usort($fields, fn ($a, $b): int => $this->orderOf($a) <=> $this->orderOf($b));
        }

        // an existing object only receives fields: the rest of the file (category, related objects, names) is not even read
        if ($existing instanceof CustomObject) {
            if ([] !== $errors) {
                throw new DefinitionImportException($errors);
            }

            return $this->addMissingFields($existing, $fields, $apply);
        }

        $newCategory  = false;
        $category     = $this->findCategory($definition['category'] ?? null, $errors, $newCategory);
        $master       = $this->findRelated($definition['masterObjectAlias'] ?? null, $errors);

        if ([] !== $errors) {
            throw new DefinitionImportException($errors);
        }

        $customObject = new CustomObject();
        $customObject->setAlias($definition['alias']);
        $customObject->setNameSingular($definition['nameSingular']);
        $customObject->setNamePlural($definition['namePlural']);
        $customObject->setDescription($definition['description'] ?? null);
        $customObject->setLanguage($definition['language'] ?? null);
        $customObject->setType((int) ($definition['type'] ?? CustomObject::TYPE_MASTER));
        $customObject->setMasterObject($master);
        $customObject->setIsPublished((bool) ($definition['isPublished'] ?? true));

        foreach ($fields as $order => $rawField) {
            $customObject->addCustomField($this->buildField($customObject, $rawField, $order));
        }

        $createdCategory = null;
        if ($category instanceof Category) {
            $customObject->setCategory($category);
            if ($newCategory) {
                $createdCategory = (string) $category->getTitle();
            }
        }

        // the fields are validated one by one: the object's own constraints do not cascade to them
        $violations = $this->violations($customObject, (string) $customObject->getAlias());
        foreach ($customObject->getCustomFields() as $newField) {
            $violations = array_merge($violations, $this->violations($newField, (string) $newField->getAlias()));
        }
        if ([] !== $violations) {
            throw new DefinitionImportException($violations);
        }

        if ($apply) {
            $requestedAlias = (string) $customObject->getAlias();
            $this->applyInTransaction(function () use ($newCategory, $category, $customObject, $requestedAlias): void {
                if ($newCategory) {
                    $this->categoryModel->saveEntity($category);
                }
                $this->customObjectModel->save($customObject);
                // CustomObjectModel::save renames a taken alias (adds 1, 2...) for the form. A copy must keep the alias of the file: when a
                // parallel create took it after our check, the renamed alias is free and the unique index would never refuse it
                if ($customObject->getAlias() !== $requestedAlias) {
                    throw new DefinitionAlreadyExistsException([$this->t('custom.object.import.error.exists', ['%alias%' => $requestedAlias])]);
                }
            }, $requestedAlias);
        }

        return new CustomObjectDefinitionImportResult($customObject, true, array_column($fields, 'alias'), [], [], $createdCategory);
    }

    /**
     * @param mixed[] $fields the fields of the file, in their sequence
     */
    private function addMissingFields(CustomObject $customObject, array $fields, bool $apply): CustomObjectDefinitionImportResult
    {
        $existingFields = [];
        $nextOrder      = 0;
        foreach ($customObject->getCustomFields() as $field) {
            $existingFields[$field->getAlias()] = $field;
            $nextOrder                          = max($nextOrder, (int) $field->getOrder() + 1);
        }

        $added        = [];
        $newFields    = [];
        $required     = [];
        $mismatches   = [];
        $optionSync   = [];
        $optionDelta  = ['added' => [], 'changed' => [], 'removed' => []];
        $finalOptions = [];
        foreach ($fields as $rawField) {
            $alias = $rawField['alias'];
            if (isset($existingFields[$alias])) {
                if ($existingFields[$alias]->getType() !== $rawField['type']) {
                    $mismatches[] = $this->t('custom.object.import.skipped_type', [
                        '%alias%'    => $alias,
                        '%existing%' => (string) $existingFields[$alias]->getType(),
                        '%file%'     => $rawField['type'],
                    ]);
                } else {
                    $sync = $this->syncOptions($existingFields[$alias], $rawField);
                    if (null !== $sync) {
                        $optionSync           = array_merge($optionSync, $sync['changes']);
                        foreach ($sync['delta'] as $kind => $lines) {
                            if ([] !== $lines) {
                                $optionDelta[$kind][(string) $alias] = $lines;
                            }
                        }
                        $finalOptions[$alias] = $sync['options'];
                    }
                }

                continue;
            }

            $field = $this->buildField($customObject, $rawField, $nextOrder++);
            if ($apply) {
                $customObject->addCustomField($field);
            }
            $newFields[] = $field;
            $added[]     = $alias;
            if ($field->isRequired()) {
                $required[] = $alias;
            }
        }

        if ([] !== $newFields) {
            $violations = [];
            foreach ($newFields as $newField) {
                $violations = array_merge($violations, $this->violations($newField, (string) $newField->getAlias()));
            }
            if ([] !== $violations) {
                throw new DefinitionImportException($violations);
            }
        }

        if ($apply && ([] !== $added || [] !== $optionSync)) {
            $this->recreateOptions($existingFields, $finalOptions);
            $this->applyInTransaction(function () use ($customObject): void {
                $this->customObjectModel->save($customObject);
            });
        }

        // a required field (every unique identifier is one) added to an object with items: those items have it empty and cannot be saved
        // again until it has a value, which is said to who imports
        $requiredWithItems = [] !== $required && $this->hasItems($customObject) ? $required : [];

        return new CustomObjectDefinitionImportResult($customObject, false, $added, $mismatches, $requiredWithItems, null, $optionSync, $optionDelta);
    }

    /**
     * Compares the options of a field that already exists with the options of the file: an option whose value is missing is added, one whose
     * value exists with another label gets the new label, and one the file does not have is removed (the file is the truth: a value absent
     * from it was deleted at the source). The options end up in the order of the file. Changes nothing: the result says what changes and what
     * the options will be.
     *
     * @param mixed[] $raw
     *
     * @return array{changes: string[], options: array<int, array{label: string, value: string}>, delta: array<string, string[]>}|null null when the field has no options
     */
    private function syncOptions(CustomField $field, array $raw): ?array
    {
        if (!$field->isChoiceType()) {
            return null;
        }

        $options = is_array($raw['options'] ?? null) ? $raw['options'] : [];
        usort($options, fn ($a, $b): int => $this->orderOf($a) <=> $this->orderOf($b));

        $labels = [];
        foreach ($field->getOptions() as $existing) {
            $labels[$existing->getValue()] = $existing->getLabel();
        }

        $changes = [];
        $delta   = ['added' => [], 'changed' => [], 'removed' => []];
        $final   = [];
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['label'], $option['value'])) {
                continue;
            }
            $label = (string) $option['label'];
            $value = (string) $option['value'];
            if (!isset($labels[$value])) {
                $changes[]        = '+ '.$label;
                $delta['added'][] = '"'.$label.'"';
            } elseif ($labels[$value] !== $label) {
                $changes[]          = $labels[$value].' → '.$label;
                $delta['changed'][] = '"'.$labels[$value].'" → "'.$label.'"';
            }
            $final[$value] = ['label' => $label, 'value' => $value];
        }

        foreach ($labels as $value => $label) {
            if (!isset($final[$value])) {
                $changes[]          = '- '.$label;
                $delta['removed'][] = '"'.$label.'"';
            }
        }

        // the options that stay in the object keep their relative order unless the file has another one: a reorder alone is a change too
        $kept = array_values(array_filter(array_keys($labels), static fn ($value): bool => isset($final[$value])));
        $kept   = array_map('strval', $kept);
        $wanted = array_values(array_filter(array_map('strval', array_keys($final)), static fn (string $value): bool => isset($labels[$value])));
        if ($kept !== $wanted) {
            $changes[]          = $this->t('custom.object.import.options_reordered');
            $delta['changed'][] = $this->t('custom.object.import.options_reordered');
        }

        $summary = [] === $changes ? [] : [$this->t('custom.object.import.options_changed', ['%alias%' => (string) $field->getAlias(), '%options%' => implode(', ', $changes)])];

        return ['changes' => $summary, 'options' => array_values($final), 'delta' => $delta];
    }

    /**
     * A default value that points to an option the file removed is cleared (a multiselect keeps the values that remain).
     *
     * @param string[] $finalValues
     */
    private function dropRemovedDefaults(CustomField $field, array $finalValues): void
    {
        $stored = $field->getStoredDefaultValue();
        if (null === $stored || '' === $stored) {
            return;
        }

        $decoded = json_decode($stored, true);
        if (is_array($decoded)) {
            $keep = array_values(array_filter($decoded, static fn ($v): bool => in_array((string) $v, $finalValues, true)));
            if (count($keep) !== count($decoded)) {
                $field->setStoredDefaultValue([] === $keep ? null : (string) json_encode($keep));
            }

            return;
        }

        if (!in_array($stored, $finalValues, true)) {
            $field->setStoredDefaultValue(null);
        }
    }

    /**
     * The save of the object deletes the option rows of every field it already has (CustomFieldPreSaveSubscriber) and expects the options to be
     * new entities that are inserted again, as the field form makes them. So the options of every existing choice field are rebuilt as new
     * entities: the ones of $finalOptions (by field alias, from the file) or, for the fields the file did not touch, the ones they have now.
     *
     * @param array<string, CustomField>                                     $existingFields
     * @param array<string, array<int, array{label: string, value: string}>> $finalOptions
     */
    private function recreateOptions(array $existingFields, array $finalOptions): void
    {
        foreach ($existingFields as $alias => $field) {
            if (!$field->isChoiceType()) {
                continue;
            }

            $pairs = $finalOptions[$alias] ?? null;
            if (null !== $pairs) {
                $this->dropRemovedDefaults($field, array_map(static fn (array $pair): string => $pair['value'], $pairs));
            } else {
                $current = $field->getOptions()->toArray();
                usort($current, static fn (CustomFieldOption $a, CustomFieldOption $b): int => $a->getOrder() <=> $b->getOrder());
                $pairs = array_map(static fn (CustomFieldOption $o): array => ['label' => $o->getLabel(), 'value' => $o->getValue()], $current);
            }

            // the old entities stay managed with the same key as the new ones: out of the unit of work first
            foreach ($field->getOptions() as $old) {
                $this->entityManager->detach($old);
            }
            $field->setOptions(new ArrayCollection(array_map(static fn (array $pair): CustomFieldOption => new CustomFieldOption($pair), $pairs)));
        }
    }

    /**
     * @param mixed[] $definition
     */
    private function findExisting(array $definition): ?CustomObject
    {
        $alias = $definition['alias'] ?? null;
        if (!is_string($alias) || '' === $alias) {
            return null;
        }

        $existing = $this->customObjectRepository->findOneBy(['alias' => $alias]);
        if (!$existing instanceof CustomObject) {
            return null;
        }

        $existing->createFieldsSnapshot();

        return $existing;
    }

    /**
     * Fields can be added only by who may edit the object, and not while someone else has it open.
     *
     * @return string[]
     */
    private function validateExisting(CustomObject $existing): array
    {
        try {
            $this->permissionProvider->canEdit($existing);
        } catch (ForbiddenException) {
            return [$this->t('custom.object.import.error.forbidden', ['%alias%' => (string) $existing->getAlias()])];
        }

        if ($this->customObjectModel->isLocked($existing)) {
            return [$this->t('custom.object.import.error.locked', ['%alias%' => (string) $existing->getAlias()])];
        }

        return [];
    }

    /**
     * The entity's own constraints (lengths, blank values, the default value of its type): what the forms of the plugin enforce, which a file
     * made by hand would otherwise skip until the database refuses it.
     *
     * @return string[]
     */
    private function violations(object $entity, string $label): array
    {
        $messages = [];
        foreach ($this->validator->validate($entity) as $violation) {
            $messages[] = $label.' - '.$violation->getPropertyPath().': '.$violation->getMessage();
        }

        return $messages;
    }

    /**
     * Everything the apply saves (the category, then the object with its fields) goes in one database transaction: a failure leaves nothing
     * behind and is said as an error of the file instead of a server error.
     */
    private function applyInTransaction(callable $save, ?string $newAlias = null): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $save();
            $connection->commit();
        } catch (UniqueConstraintViolationException|RetryableException $e) {
            $connection->rollBack();

            // a parallel create of the same alias won the race: the unique index refused ours, or MySQL gave us a deadlock / lock wait timeout
            // (RetryableException) on that index. Any other cause (the unique index of relationship_object) leaves the alias free: a plain error
            if (null !== $newAlias && $this->aliasExistsInDatabase($newAlias)) {
                throw new DefinitionAlreadyExistsException([$this->t('custom.object.import.error.exists', ['%alias%' => $newAlias])]);
            }

            throw new DefinitionImportException([$this->t('custom.object.import.error.save', ['%message%' => $e->getMessage()])]);
        } catch (DefinitionAlreadyExistsException $e) {
            $connection->rollBack();

            throw $e;
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw new DefinitionImportException([$this->t('custom.object.import.error.save', ['%message%' => $e->getMessage()])]);
        }
    }

    /**
     * Through the connection, not the ORM or the repository: after a failed flush the entity manager is closed.
     */
    private function aliasExistsInDatabase(string $alias): bool
    {
        $table = $this->entityManager->getClassMetadata(CustomObject::class)->getTableName();

        return (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table.' WHERE alias = ?', [$alias]) > 0;
    }

    private function hasItems(CustomObject $customObject): bool
    {
        return $this->customItemModel->getRepository()->getItemCount((int) $customObject->getId()) > 0;
    }

    /**
     * @return string[]
     */
    private function aliasesOf(CustomObject $customObject): array
    {
        return array_map(static fn (CustomField $field): string => (string) $field->getAlias(), $customObject->getCustomFields()->toArray());
    }

    /**
     * @param mixed[] $definition
     *
     * @return string[]
     */
    private function validateObject(array $definition): array
    {
        $errors = [];
        if (CustomObjectDefinitionExporter::FORMAT !== ($definition['format'] ?? null)) {
            $errors[] = $this->t('custom.object.import.error.format');
        } elseif (CustomObjectDefinitionExporter::VERSION !== ($definition['version'] ?? null)) {
            $errors[] = $this->t('custom.object.import.error.version', ['%version%' => (string) json_encode($definition['version'] ?? null)]);
        }

        if (isset($definition['objectVersion']) && (!is_int($definition['objectVersion']) || $definition['objectVersion'] < 1)) {
            $errors[] = $this->t('custom.object.import.error.object_version');
        }

        foreach (['alias', 'nameSingular', 'namePlural'] as $key) {
            if (!$this->isFilled($definition[$key] ?? null)) {
                $errors[] = $this->t('custom.object.import.error.required', ['%key%' => $key]);
            }
        }

        // the model cleans an alias and renames a taken one: a copy must keep the alias of the file, so only a clean one is accepted
        if (is_string($definition['alias'] ?? null) && $this->isFilled($definition['alias']) && $this->customObjectModel->cleanAlias($definition['alias'], '', 0, '-') !== $definition['alias']) {
            $errors[] = $this->t('custom.object.import.error.alias_form', ['%alias%' => $definition['alias']]);
        }

        if (isset($definition['type']) && !in_array($definition['type'], [CustomObject::TYPE_MASTER, CustomObject::TYPE_RELATIONSHIP], true)) {
            $errors[] = $this->t('custom.object.import.error.type');
        } elseif (CustomObject::TYPE_RELATIONSHIP === ($definition['type'] ?? null) && !$this->isFilled($definition['masterObjectAlias'] ?? null)) {
            $errors[] = $this->t('custom.object.import.error.master_required');
        }

        if (!isset($definition['customFields']) || !is_array($definition['customFields'])) {
            $errors[] = $this->t('custom.object.import.error.fields');
        }

        return $errors;
    }

    /**
     * @param mixed[]  $fields
     * @param string[] $ownAliases the aliases of the fields the object already has (taken, but by itself: they are skipped, not an error)
     *
     * @return string[]
     */
    private function validateFields(array $fields, array $ownAliases): array
    {
        $errors = [];
        $seen   = [];
        foreach ($fields as $index => $field) {
            $position = (string) ($index + 1);
            if (!is_array($field)) {
                $errors[] = $this->t('custom.object.import.error.field_shape', ['%position%' => $position]);

                continue;
            }

            foreach (['alias', 'label', 'type'] as $key) {
                if (!$this->isFilled($field[$key] ?? null)) {
                    $errors[] = $this->t('custom.object.import.error.field_required', ['%position%' => $position, '%key%' => $key]);
                }
            }

            if (!isset($field['alias']) || !is_string($field['alias']) || '' === $field['alias']) {
                continue;
            }

            if ($this->customObjectModel->cleanAlias($field['alias'], '', 0, '-') !== $field['alias']) {
                $errors[] = $this->t('custom.object.import.error.alias_form', ['%alias%' => $field['alias']]);
            }

            if (in_array($field['alias'], $seen, true)) {
                $errors[] = $this->t('custom.object.import.error.field_repeated', ['%alias%' => $field['alias']]);
            }
            $seen[] = $field['alias'];

            // field aliases are unique in the whole instance (CustomFieldModel renames a taken one by adding a number, which a copy must not)
            if (!in_array($field['alias'], $ownAliases, true) && $this->customFieldRepository->isAliasUnique($field['alias'])) {
                $errors[] = $this->t('custom.object.import.error.field_exists', ['%alias%' => $field['alias']]);
            }

            if (isset($field['type']) && is_string($field['type']) && !$this->typeExists($field['type'])) {
                $errors[] = $this->t('custom.object.import.error.field_type', ['%alias%' => $field['alias'], '%type%' => $field['type']]);
            }
        }

        return $errors;
    }

    /**
     * @param mixed $value
     */
    private function isFilled($value): bool
    {
        return is_string($value) && '' !== trim($value);
    }

    /**
     * @param mixed $item
     */
    private function orderOf($item): int
    {
        return is_array($item) ? (int) ($item['order'] ?? 0) : 0;
    }

    private function typeExists(string $type): bool
    {
        try {
            $this->customFieldFactory->create($type, new CustomObject());
        } catch (NotFoundException) {
            return false;
        }

        return true;
    }

    /**
     * The category of the file: the one of that alias if it exists here (as a `global` category, the kind a Custom Object has), else a new one
     * with the title and color of the file, saved only when the import is applied.
     *
     * @param mixed    $data
     * @param string[] $errors
     * @param bool     $isNew  set to true when the category is not in the database yet
     */
    private function findCategory($data, array &$errors, bool &$isNew): ?Category
    {
        if (null === $data) {
            return null;
        }

        $alias = is_array($data) ? ($data['alias'] ?? null) : null;
        $title = is_array($data) ? ($data['title'] ?? null) : null;
        if (!$this->isFilled($alias) || !$this->isFilled($title)) {
            $errors[] = $this->t('custom.object.import.error.category');

            return null;
        }

        $found = $this->categoryModel->getRepository()->findOneBy(['alias' => $alias, 'bundle' => self::CATEGORY_BUNDLE]);
        if ($found instanceof Category) {
            return $found;
        }

        if (!$this->security->isGranted('category:categories:create')) {
            $errors[] = $this->t('custom.object.import.error.category_forbidden', ['%alias%' => $alias]);

            return null;
        }

        $isNew    = true;
        $category = new Category();
        $category->setAlias($alias);
        $category->setTitle($title);
        $category->setBundle(self::CATEGORY_BUNDLE);
        $category->setColor(is_string($data['color'] ?? null) ? $data['color'] : null);
        $category->setIsPublished(true);

        return $category;
    }

    /**
     * @param mixed    $alias
     * @param string[] $errors
     */
    private function findRelated($alias, array &$errors): ?CustomObject
    {
        if (null === $alias || '' === $alias) {
            return null;
        }

        $related = is_string($alias) ? $this->customObjectRepository->findOneBy(['alias' => $alias]) : null;
        if (!$related instanceof CustomObject) {
            $errors[] = $this->t('custom.object.import.error.related', ['%alias%' => is_string($alias) ? $alias : (string) json_encode($alias)]);

            return null;
        }

        return $related;
    }

    /**
     * @param mixed[] $raw
     */
    private function buildField(CustomObject $customObject, array $raw, int $order): CustomField
    {
        $field = $this->customFieldFactory->create($raw['type'], $customObject);
        $field->setAlias($raw['alias']);
        $field->setLabel($raw['label']);
        $field->setOrder($order);
        $field->setRequired((bool) ($raw['required'] ?? false));
        $field->setIsPublished((bool) ($raw['isPublished'] ?? true));
        $field->setIsUniqueIdentifier((bool) ($raw['isUniqueIdentifier'] ?? false));
        $field->setShowInCustomObjectDetailList((bool) ($raw['showInCustomObjectDetailList'] ?? false));
        $field->setShowInContactDetailList((bool) ($raw['showInContactDetailList'] ?? false));
        $field->setStoredDefaultValue(isset($raw['defaultValue']) ? (string) $raw['defaultValue'] : null);
        $field->setParams(new Params(is_array($raw['params'] ?? null) ? $raw['params'] : []));

        $options = is_array($raw['options'] ?? null) ? $raw['options'] : [];
        usort($options, fn ($a, $b): int => $this->orderOf($a) <=> $this->orderOf($b));
        foreach ($options as $option) {
            if (is_array($option) && isset($option['label'], $option['value'])) {
                $field->addOption(new CustomFieldOption(['label' => (string) $option['label'], 'value' => (string) $option['value']]));
            }
        }

        return $field;
    }

    /**
     * @param string[] $params
     */
    private function t(string $id, array $params = []): string
    {
        return $this->translator->trans($id, $params);
    }
}
