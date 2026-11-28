<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Helper;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What changed between two definitions of the History tab (the arrays of CustomObjectDefinitionExporter::toArray), as alerts in the shape of
 * the import alerts ({type, message, items}, drawn by _import_alert.html.twig). Compared by the alias of the field.
 */
class CustomObjectVersionDiff
{
    private const IGNORED = ['objectVersion', 'customFields'];

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * @param mixed[] $old
     * @param mixed[] $new
     *
     * @return array<int, array{type: string, message: string, items: string[]}>
     */
    public function diff(array $old, array $new): array
    {
        $alerts = [];

        $object = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
            if (!in_array($key, self::IGNORED, true) && ($old[$key] ?? null) !== ($new[$key] ?? null)) {
                $object[] = sprintf('%s: %s → %s', $key, $this->show($old[$key] ?? null), $this->show($new[$key] ?? null));
            }
        }
        if ([] !== $object) {
            $alerts[] = $this->alert('info', 'object', $object);
        }

        $oldFields = $this->byAlias($old);
        $newFields = $this->byAlias($new);

        $added = array_keys(array_diff_key($newFields, $oldFields));
        if ([] !== $added) {
            $alerts[] = $this->alert('success', 'added', $added);
        }

        $removed = array_keys(array_diff_key($oldFields, $newFields));
        if ([] !== $removed) {
            $alerts[] = $this->alert('danger', 'removed', $removed);
        }

        $changed = [];
        foreach (array_intersect_key($newFields, $oldFields) as $alias => $field) {
            $parts = [];
            foreach (array_unique(array_merge(array_keys($oldFields[$alias]), array_keys($field))) as $key) {
                if (($oldFields[$alias][$key] ?? null) !== ($field[$key] ?? null)) {
                    $parts[] = is_array($field[$key] ?? null) || is_array($oldFields[$alias][$key] ?? null)
                        ? $key
                        : sprintf('%s: %s → %s', $key, $this->show($oldFields[$alias][$key] ?? null), $this->show($field[$key] ?? null));
                }
            }
            if ([] !== $parts) {
                $changed[] = $alias.' ('.implode('; ', $parts).')';
            }
        }
        if ([] !== $changed) {
            $alerts[] = $this->alert('warning', 'changed', $changed);
        }

        return [] === $alerts ? [$this->alert('info', 'none', [])] : $alerts;
    }

    /**
     * @param mixed[] $definition
     *
     * @return array<string, mixed[]>
     */
    private function byAlias(array $definition): array
    {
        $fields = [];
        foreach ((array) ($definition['customFields'] ?? []) as $field) {
            if (is_array($field) && isset($field['alias'])) {
                $fields[(string) $field['alias']] = $field;
            }
        }

        return $fields;
    }

    /**
     * @param mixed $value
     */
    private function show($value): string
    {
        return is_scalar($value) || null === $value ? (string) json_encode($value, JSON_UNESCAPED_UNICODE) : '…';
    }

    /**
     * @param string[] $items
     *
     * @return array{type: string, message: string, items: string[]}
     */
    private function alert(string $type, string $id, array $items): array
    {
        return ['type' => $type, 'message' => $this->translator->trans('custom.object.history.'.$id), 'items' => $items];
    }
}
