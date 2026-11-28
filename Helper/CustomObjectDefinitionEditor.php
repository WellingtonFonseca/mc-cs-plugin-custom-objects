<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Helper;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomFieldOption;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Entity\StringColumn;
use MauticPlugin\CustomObjectsBundle\Exception\DefinitionEditException;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomFieldTypeProvider;

/**
 * Edits a Custom Object and its fields that already exist (the apply_definition / import only adds). The alias of the object and of a field
 * never changes. The caller (REST controller, later the MCP tool) checks the permission; this class only validates, counts and saves.
 *
 * Every public method answers a diff and, with $dryRun = true, saves nothing. Data that the change would lose (a removed option, a removed
 * field, a type change) is counted in `affectedItems`; the real change is refused (conflict) until the caller passes $confirmDataLoss.
 */
class CustomObjectDefinitionEditor
{
    private const OBJECT_KEYS = ['nameSingular', 'namePlural', 'description'];
    private const FIELD_KEYS  = ['label', 'required', 'defaultValue', 'options', 'type'];

    /**
     * Types whose values are free text in the same table: any of them can become one of these without changing a stored value.
     */
    private const TEXT_TARGETS = ['text', 'textarea', 'hidden'];
    private const TEXT_SOURCES = ['text', 'textarea', 'hidden', 'email', 'url', 'phone', 'select', 'radio_group', 'country'];

    /**
     * Groups of types that keep the same value table and the same value format: a change inside a group loses nothing.
     */
    private const TYPE_GROUPS = [['select', 'radio_group'], ['multiselect', 'checkbox_group']];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CustomObjectModel $customObjectModel,
        private CustomFieldTypeProvider $customFieldTypeProvider,
    ) {
    }

    /**
     * @param mixed[] $changes nameSingular, namePlural, description
     *
     * @return mixed[]
     */
    public function editObject(CustomObject $customObject, array $changes, bool $dryRun = true): array
    {
        $this->assertKeys($changes, self::OBJECT_KEYS, 'object');

        $diff   = [];
        $errors = [];
        foreach (['nameSingular', 'namePlural'] as $key) {
            if (!array_key_exists($key, $changes)) {
                continue;
            }
            $value = is_string($changes[$key]) ? trim($changes[$key]) : '';
            if ('' === $value || mb_strlen($value) > StringColumn::LENGTH) {
                $errors[] = sprintf('"%s" must be a text of 1 to %d characters.', $key, StringColumn::LENGTH);
                continue;
            }
            $this->diffInto($diff, $key, $customObject->{'get'.ucfirst($key)}(), $value);
        }
        if (array_key_exists('description', $changes)) {
            $description = $changes['description'];
            if (null !== $description && (!is_string($description) || mb_strlen($description) > StringColumn::LENGTH)) {
                $errors[] = sprintf('"description" must be a text of at most %d characters or null.', StringColumn::LENGTH);
            } else {
                $this->diffInto($diff, 'description', $customObject->getDescription(), $description);
            }
        }
        if ([] !== $errors) {
            throw new DefinitionEditException($errors);
        }

        if (!$dryRun && [] !== $diff) {
            foreach ($diff as $key => $change) {
                $customObject->{'set'.ucfirst($key)}($change['to']);
            }
            $this->saveObject($customObject);
        }

        return $this->result($customObject, $dryRun, $diff, 0);
    }

    /**
     * @param mixed[] $changes label, required, defaultValue, options (the full list: label, value, order), type
     *
     * @return mixed[]
     */
    public function editField(CustomObject $customObject, CustomField $field, array $changes, bool $dryRun = true, bool $confirmDataLoss = false): array
    {
        $this->assertKeys($changes, self::FIELD_KEYS, 'field');

        $diff     = [];
        $errors   = [];
        $affected = 0;
        $newType  = $field->getType();

        if (array_key_exists('type', $changes)) {
            $newType = is_string($changes['type']) ? $changes['type'] : '';
            $reason  = $this->typeChangeRefusal((string) $field->getType(), $newType, $changes);
            if (null !== $reason) {
                throw new DefinitionEditException([$reason], true);
            }
            $this->diffInto($diff, 'type', $field->getType(), $newType);
        }
        if (array_key_exists('label', $changes)) {
            $label = is_string($changes['label']) ? trim($changes['label']) : '';
            if ('' === $label || mb_strlen($label) > StringColumn::LENGTH) {
                $errors[] = sprintf('"label" must be a text of 1 to %d characters.', StringColumn::LENGTH);
            } else {
                $this->diffInto($diff, 'label', $field->getLabel(), $label);
            }
        }
        if (array_key_exists('required', $changes)) {
            if (!is_bool($changes['required'])) {
                $errors[] = '"required" must be true or false.';
            } else {
                $this->diffInto($diff, 'required', $field->isRequired(), $changes['required']);
            }
        }

        $finalOptions = null;
        $isChoice     = $field->isChoiceType() && $newType === $field->getType();
        if (array_key_exists('options', $changes)) {
            if (!$isChoice) {
                $errors[] = '"options" only exist on select, multiselect, radio_group and checkbox_group fields (and the type is not changed in the same call).';
            } else {
                $finalOptions = $this->parseOptions($changes['options'], $errors);
            }
        }
        if (array_key_exists('defaultValue', $changes)) {
            $default = $changes['defaultValue'];
            $isList  = in_array($newType, ['multiselect', 'checkbox_group'], true);
            if (null !== $default && !is_scalar($default) && !is_array($default)) {
                $errors[] = '"defaultValue" must be a text, a list of values (multiselect) or null.';
            } elseif (is_array($default) && !$isList) {
                $errors[] = sprintf('"defaultValue" must be a single value for a %s field, not a list.', $newType);
            } elseif (is_array($default) && array_filter($default, static fn ($v): bool => !is_scalar($v))) {
                $errors[] = '"defaultValue" must be a list of text values.';
            } else {
                if (is_array($default)) {
                    $default = array_map('strval', array_values($default));
                } elseif ($isList && null !== $default && '' !== $default) {
                    $default = [(string) $default];
                }
                $empty  = null === $default || '' === $default || [] === $default;
                $stored = $empty ? null : (is_array($default) ? (string) json_encode($default) : (string) $default);
                $this->diffInto($diff, 'defaultValue', $field->getStoredDefaultValue(), $stored);
            }
        }
        if ([] !== $errors) {
            throw new DefinitionEditException($errors);
        }

        $removedValues = [];
        if (null !== $finalOptions) {
            $current = [];
            foreach ($field->getOptions() as $option) {
                $current[(string) $option->getValue()] = (string) $option->getLabel();
            }
            $optionDiff = [];
            foreach ($finalOptions as $value => $label) {
                if (!isset($current[$value])) {
                    $optionDiff[] = '+ '.$value;
                } elseif ($current[$value] !== $label) {
                    $optionDiff[] = $value.': '.$current[$value].' → '.$label;
                }
            }
            $removedValues = array_values(array_map('strval', array_diff(array_keys($current), array_keys($finalOptions))));
            foreach ($removedValues as $value) {
                $optionDiff[] = '- '.$value;
            }
            if (array_map('strval', array_keys($current)) !== array_values(array_intersect(array_map('strval', array_keys($finalOptions)), array_keys($current)))
                && [] === $optionDiff) {
                $optionDiff[] = 'reordered';
            }
            if ([] !== $optionDiff) {
                $diff['options'] = ['changes' => $optionDiff, 'removedValues' => $removedValues];
            }
            if ([] !== $removedValues) {
                $affected = $this->countItemsWithValues($field, $removedValues);
            }
        }

        // the type change keeps every value (lossless by the rules above), so only the removed options can lose data
        $effectiveDefault = array_key_exists('defaultValue', $diff) ? $diff['defaultValue']['to'] : $field->getStoredDefaultValue();
        if ((array_key_exists('defaultValue', $changes) || null !== $finalOptions) && null !== $effectiveDefault && in_array($newType, ['select', 'multiselect', 'radio_group', 'checkbox_group'], true)) {
            $validOptions = null !== $finalOptions ? array_keys($finalOptions) : array_map(static fn ($option): string => (string) $option->getValue(), $field->getOptions()->toArray());
            $default      = json_decode((string) $effectiveDefault, true);
            $values       = is_array($default) ? $default : [(string) $effectiveDefault];
            if ([] !== array_diff(array_map('strval', $values), array_map('strval', $validOptions))) {
                throw new DefinitionEditException(['The default value is not one of the options.']);
            }
        }

        if (!$dryRun && [] !== $diff) {
            if ($affected > 0 && !$confirmDataLoss) {
                throw new DefinitionEditException([
                    sprintf('%d item(s) have a removed option: nothing was changed. Run with dryRun=false and confirmDataLoss=true to remove those values.', $affected),
                ], true);
            }
            $this->applyField($customObject, $field, $diff, $finalOptions, $removedValues);
        }

        return $this->result($customObject, $dryRun, $diff, $affected, ['field' => $field->getAlias()]);
    }

    /**
     * @return mixed[]
     */
    public function deleteField(CustomObject $customObject, CustomField $field, bool $dryRun = true, bool $confirmDataLoss = false): array
    {
        if ($field->getIsUniqueIdentifier()) {
            throw new DefinitionEditException([sprintf('Field "%s" is a unique identifier of the object: remove that setting before deleting it.', $field->getAlias())], true);
        }

        $affected = $this->countItemsWithValues($field);
        $diff     = ['deleted' => ['from' => $field->getAlias(), 'to' => null]];

        if (!$dryRun) {
            if ($affected > 0 && !$confirmDataLoss) {
                throw new DefinitionEditException([
                    sprintf('%d item(s) have a value in field "%s": nothing was deleted. Run with dryRun=false and confirmDataLoss=true to delete the field and its values.', $affected, $field->getAlias()),
                ], true);
            }
            $this->entityManager->getConnection()->beginTransaction();
            try {
                $this->customObjectModel->removeCustomFieldById($customObject, (int) $field->getId());
                $this->recreateOptions($customObject);
                $this->customObjectModel->save($customObject);
                $this->entityManager->getConnection()->commit();
            } catch (\Throwable $e) {
                $this->entityManager->getConnection()->rollBack();
                throw $e;
            }
        }

        return $this->result($customObject, $dryRun, $diff, $affected, ['field' => $field->getAlias()]);
    }

    /**
     * @param mixed[] $changes
     */
    private function typeChangeRefusal(string $from, string $to, array $changes): ?string
    {
        if ($from === $to) {
            return null;
        }
        try {
            $this->customFieldTypeProvider->getType($to);
        } catch (\Throwable) {
            return sprintf('Unknown field type "%s".', $to);
        }
        if (array_key_exists('options', $changes)) {
            return 'Change the type and the options in two calls.';
        }
        if (in_array($from, self::TEXT_SOURCES, true) && in_array($to, self::TEXT_TARGETS, true)) {
            return null;
        }
        foreach (self::TYPE_GROUPS as $group) {
            if (in_array($from, $group, true) && in_array($to, $group, true)) {
                return null;
            }
        }

        return sprintf('Type "%s" to "%s" is not lossless (another value table or format: values could be lost or become invalid). Create a new field and copy the data instead.', $from, $to);
    }

    /**
     * @param mixed   $raw
     * @param string[] $errors
     *
     * @return array<string, string> label by value, in the order given
     */
    private function parseOptions($raw, array &$errors): array
    {
        $final = [];
        if (!is_array($raw) || [] === $raw) {
            $errors[] = '"options" must be a non-empty list of {label, value}.';

            return $final;
        }
        foreach ($raw as $option) {
            if (!is_array($option) || !isset($option['label'], $option['value']) || '' === trim((string) $option['label']) || '' === trim((string) $option['value'])) {
                $errors[] = 'Every option needs a "label" and a "value".';
                continue;
            }
            $value = (string) $option['value'];
            if (isset($final[$value])) {
                $errors[] = sprintf('Option value "%s" is repeated.', $value);
                continue;
            }
            $final[$value] = (string) $option['label'];
        }

        return $final;
    }

    /**
     * @param mixed[]               $diff
     * @param array<string, string>|null $finalOptions
     * @param string[]              $removedValues
     */
    private function applyField(CustomObject $customObject, CustomField $field, array $diff, ?array $finalOptions, array $removedValues): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            if (isset($diff['label'])) {
                $field->setLabel($diff['label']['to']);
            }
            if (isset($diff['required'])) {
                $field->setRequired($diff['required']['to']);
            }
            if (isset($diff['defaultValue'])) {
                $field->setStoredDefaultValue($diff['defaultValue']['to']);
            }
            if (isset($diff['type'])) {
                $field->setType($diff['type']['to']);
                $field->setTypeObject($this->customFieldTypeProvider->getType($diff['type']['to']));
                if (!$field->isChoiceType()) {
                    $field->setOptions(new ArrayCollection());
                }
            }
            if ([] !== $removedValues) {
                $connection->executeStatement(
                    'DELETE FROM '.$field->getTypeObject()->getPrefixedTableName().' WHERE custom_field_id = ? AND value IN (?)',
                    [$field->getId(), $removedValues],
                    [\PDO::PARAM_INT, ArrayParameterType::STRING]
                );
            }
            $this->recreateOptions($customObject, $field, $finalOptions);
            $this->customObjectModel->save($customObject);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * The save of the object deletes the option rows of every field it has and expects new option entities to insert again (the same
     * constraint as the importer): the options of every choice field are rebuilt, the edited field with $finalOptions.
     *
     * @param array<string, string>|null $finalOptions label by value, in order
     */
    private function recreateOptions(CustomObject $customObject, ?CustomField $edited = null, ?array $finalOptions = null): void
    {
        foreach ($customObject->getCustomFields() as $field) {
            if (!$field->isChoiceType()) {
                continue;
            }
            if ($field === $edited && null !== $finalOptions) {
                $pairs = [];
                foreach ($finalOptions as $value => $label) {
                    $pairs[] = ['label' => $label, 'value' => (string) $value];
                }
            } else {
                $current = $field->getOptions()->toArray();
                usort($current, static fn (CustomFieldOption $a, CustomFieldOption $b): int => $a->getOrder() <=> $b->getOrder());
                $pairs = array_map(static fn (CustomFieldOption $o): array => ['label' => $o->getLabel(), 'value' => $o->getValue()], $current);
            }
            foreach ($field->getOptions() as $old) {
                $this->entityManager->detach($old);
            }
            $field->setOptions(new ArrayCollection(array_map(
                static fn (array $pair, int $order): CustomFieldOption => new CustomFieldOption($pair + ['order' => $order]),
                $pairs,
                array_keys($pairs)
            )));
        }
    }

    private function saveObject(CustomObject $customObject): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $this->recreateOptions($customObject);
            $this->customObjectModel->save($customObject);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * Items that have a stored value in the field (all of them, or only the ones with one of $values).
     *
     * @param string[]|null $values
     */
    private function countItemsWithValues(CustomField $field, ?array $values = null): int
    {
        if (null === $field->getId()) {
            return 0;
        }
        $table = $field->getTypeObject()->getPrefixedTableName();
        $sql   = 'SELECT COUNT(DISTINCT custom_item_id) FROM '.$table.' WHERE custom_field_id = ?';
        $args  = [$field->getId()];
        $types = [\PDO::PARAM_INT];
        if (null !== $values) {
            $sql    .= ' AND value IN (?)';
            $args[]  = $values;
            $types[] = ArrayParameterType::STRING;
        }

        return (int) $this->entityManager->getConnection()->fetchOne($sql, $args, $types);
    }

    /**
     * @param mixed[]  $changes
     * @param string[] $allowed
     */
    private function assertKeys(array $changes, array $allowed, string $what): void
    {
        $unknown = array_diff(array_keys($changes), $allowed);
        if ([] !== $unknown) {
            throw new DefinitionEditException([sprintf('Cannot edit %s key(s): %s. Editable: %s (the alias never changes).', $what, implode(', ', $unknown), implode(', ', $allowed))]);
        }
        if ([] === $changes) {
            throw new DefinitionEditException([sprintf('Nothing to edit: send at least one of %s.', implode(', ', $allowed))]);
        }
    }

    /**
     * @param mixed[] $diff
     * @param mixed   $from
     * @param mixed   $to
     */
    private function diffInto(array &$diff, string $key, $from, $to): void
    {
        if ($from !== $to) {
            $diff[$key] = ['from' => $from, 'to' => $to];
        }
    }

    /**
     * @param mixed[] $diff
     * @param mixed[] $extra
     *
     * @return mixed[]
     */
    private function result(CustomObject $customObject, bool $dryRun, array $diff, int $affectedItems, array $extra = []): array
    {
        return [
            'alias'         => $customObject->getAlias(),
            'dryRun'        => $dryRun,
            'changed'       => !$dryRun && [] !== $diff,
            'changes'       => $diff,
            'affectedItems' => $affectedItems,
        ] + $extra;
    }
}
