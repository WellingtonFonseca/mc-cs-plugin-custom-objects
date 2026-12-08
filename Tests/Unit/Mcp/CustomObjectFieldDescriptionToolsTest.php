<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Mcp;

use MauticPlugin\CustomObjectsBundle\DTO\CustomObjectDefinitionImportResult;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectDefinitionExporter;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectDefinitionImporter;
use MauticPlugin\CustomObjectsBundle\Mcp\ApplyCustomObjectDefinitionTool;
use MauticPlugin\CustomObjectsBundle\Mcp\GetCustomObjectDefinitionTool;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Field descriptions in get/apply definition: Get omits empty ones; Apply refuses a new field without text (whole apply, nothing saved),
 * refuses text over 1000 chars, takes "descriptions" as override, and copies onto an existing field only when its description is empty.
 */
#[Group('area:co-objects')]
#[Group('risk:FLUXO')]
class CustomObjectFieldDescriptionToolsTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(FieldDescriptionStore::class)) {
            $this->markTestSkipped('MauticMcpBundle is not installed');
        }
    }

    public function testGetOmitsEmptyAndBlankDescriptionAndKeepsFilled(): void
    {
        $object = new CustomObject();
        $object->setAlias('cars');
        $model = $this->createMock(CustomObjectModel::class);
        $model->method('fetchEntityByAlias')->willReturn($object);
        $exporter = $this->createMock(CustomObjectDefinitionExporter::class);
        $exporter->method('toArray')->willReturn(['alias' => 'cars', 'customFields' => [
            ['alias' => 'color'], ['alias' => 'plate'], ['alias' => 'year'],
        ]]);
        $store = $this->createMock(FieldDescriptionStore::class);
        $store->method('getMany')->with('custom_object', 'cars')->willReturn(['color' => 'Paint color', 'plate' => "  \n ", 'year' => '']);

        $result = (new GetCustomObjectDefinitionTool($model, $exporter, $this->createMock(CustomObjectPermissionProvider::class), $store))->call(['alias' => 'cars']);

        $fields = $result['structuredContent']['definition']['customFields'];
        $this->assertSame('Paint color', $fields[0]['description']);
        $this->assertArrayNotHasKey('description', $fields[1]);
        $this->assertArrayNotHasKey('description', $fields[2]);
    }

    public function testDryRunWithNewFieldWithoutDescriptionIsBlocked(): void
    {
        [$tool, $store, $importer] = $this->apply(['color'], null);
        $importer->expects($this->once())->method('import')->with($this->anything(), false, false);
        $store->expects($this->never())->method('upsert');

        $result = $tool->call(['definition' => $this->definition(['color' => '']), 'dryRun' => true]);

        $this->assertFalse($result['isError']);
        $this->assertSame('missing_description', $result['structuredContent']['blockedBy'][0]['code']);
        $this->assertSame(['color'], $result['structuredContent']['missingDescription']);
    }

    public function testRealApplyWithMissingDescriptionIsRefusedAndNothingSaved(): void
    {
        [$tool, $store, $importer] = $this->apply(['color'], null);
        $importer->expects($this->once())->method('import')->with($this->anything(), false, false); // only the check, never the apply
        $store->expects($this->never())->method('stage');
        $store->expects($this->never())->method('upsert');

        $result = $tool->call(['definition' => $this->definition(['color' => '']), 'dryRun' => false]);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('color', $result['content'][0]['text']);
    }

    public function testDescriptionsOverrideFillsMissingAndApplySavesIt(): void
    {
        [$tool, $store, $importer] = $this->apply(['color'], null);
        $importer->expects($this->exactly(2))->method('import');
        $store->expects($this->once())->method('stage')->with('custom_object', 'cars', 'color', 'Paint color');
        $store->expects($this->once())->method('persistStaged')->with('custom_object', 'cars', 'color');

        $result = $tool->call(['definition' => $this->definition(['color' => '']), 'descriptions' => ['color' => ' Paint color '], 'dryRun' => false]);

        $this->assertFalse($result['isError']);
        $this->assertSame([], $result['structuredContent']['missingDescription']);
    }

    public function testDryRunWithOverrideIsNotBlocked(): void
    {
        [$tool] = $this->apply(['color'], null);

        $result = $tool->call(['definition' => $this->definition(['color' => '']), 'descriptions' => ['color' => 'Paint'], 'dryRun' => true]);

        $this->assertArrayNotHasKey('blockedBy', $result['structuredContent']);
    }

    /**
     * @dataProvider tooLongCases
     */
    public function testTooLongDescriptionIsRefusedWithAliasAndNothingSaved(bool $dryRun, bool $viaOverride): void
    {
        [$tool, $store, $importer] = $this->apply(['color'], null);
        $importer->expects($this->once())->method('import')->with($this->anything(), false, false);
        $store->expects($this->never())->method('stage');
        $store->expects($this->never())->method('upsert');
        $long = str_repeat('é', 1001);

        $args = ['definition' => $this->definition(['color' => $viaOverride ? '' : $long]), 'dryRun' => $dryRun];
        if ($viaOverride) {
            $args['descriptions'] = ['color' => $long];
        }
        $result = $tool->call($args);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('color', $result['content'][0]['text']);
        $this->assertStringContainsString('1000', $result['content'][0]['text']);
    }

    /**
     * @return array<string, array{bool, bool}>
     */
    public static function tooLongCases(): array
    {
        return ['real, in definition' => [false, false], 'dryRun, in definition' => [true, false], 'real, override' => [false, true], 'dryRun, override' => [true, true]];
    }

    public function testExactly1000CharsIsAccepted(): void
    {
        [$tool, $store] = $this->apply(['color'], null);
        $store->expects($this->once())->method('stage')->with('custom_object', 'cars', 'color', str_repeat('a', 1000));

        $result = $tool->call(['definition' => $this->definition(['color' => str_repeat('a', 1000)]), 'dryRun' => false]);

        $this->assertFalse($result['isError']);
    }

    public function testExistingFieldCopiesOnlyWhenTargetDescriptionIsEmpty(): void
    {
        $existing = new CustomObject();
        $existing->setAlias('cars');
        foreach (['empty' => 'text', 'blank' => 'text', 'same' => 'text', 'other' => 'text'] as $alias => $type) {
            $field = new CustomField();
            $field->setAlias($alias);
            $field->setType($type);
            $existing->addCustomField($field);
        }
        [$tool, $store] = $this->apply([], $existing, ['blank' => '  ', 'same' => 'Same', 'other' => 'Mine']);
        $store->expects($this->exactly(2))->method('upsert')->willReturnCallback(function (string $o, string $co, string $alias, string $text): void {
            $this->assertSame('cars', $co);
            $this->assertContains($alias, ['empty', 'blank']);
            $this->assertSame('Theirs', $text);
        });

        $result = $tool->call(['definition' => $this->definition(['empty' => 'Theirs', 'blank' => 'Theirs', 'same' => 'Same', 'other' => 'Theirs'], 'text'), 'dryRun' => false]);

        $this->assertFalse($result['isError']);
        $this->assertEqualsCanonicalizing(['empty', 'blank'], $result['structuredContent']['descriptionCopied']);
        $this->assertSame(['other'], $result['structuredContent']['descriptionKept']);
    }

    /**
     * @param string[]             $added
     * @param array<string,string> $stored
     *
     * @return array{ApplyCustomObjectDefinitionTool, \PHPUnit\Framework\MockObject\MockObject, \PHPUnit\Framework\MockObject\MockObject}
     */
    private function apply(array $added, ?CustomObject $existing, array $stored = []): array
    {
        $object = $existing ?? new CustomObject();
        $object->setAlias('cars');
        $importer = $this->createMock(CustomObjectDefinitionImporter::class);
        $importer->method('import')->willReturn(new CustomObjectDefinitionImportResult($object, null === $existing, $added));
        $model = $this->createMock(CustomObjectModel::class);
        if (null === $existing) {
            $model->method('fetchEntityByAlias')->willThrowException(new NotFoundException('none'));
        } else {
            $model->method('fetchEntityByAlias')->willReturn($existing);
        }
        $store = $this->createMock(FieldDescriptionStore::class);
        $store->method('getMany')->willReturn($stored);

        return [new ApplyCustomObjectDefinitionTool($importer, $model, $this->createMock(CustomObjectPermissionProvider::class), $store), $store, $importer];
    }

    /**
     * @param array<string,string> $fields alias => description
     *
     * @return array<string, mixed>
     */
    private function definition(array $fields, string $type = 'text'): array
    {
        $list = [];
        foreach ($fields as $alias => $description) {
            $list[] = ['alias' => $alias, 'type' => $type, 'label' => $alias] + ('' === $description ? [] : ['description' => $description]);
        }

        return ['alias' => 'cars', 'customFields' => $list];
    }
}
