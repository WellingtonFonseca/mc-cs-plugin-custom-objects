<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Controller\Api;

use MauticPlugin\CustomObjectsBundle\Controller\Api\CustomObjectApiController;
use MauticPlugin\CustomObjectsBundle\Controller\Api\CustomObjectEditApiController;
use MauticPlugin\CustomObjectsBundle\CustomFieldType\CustomFieldTypeInterface;
use MauticPlugin\CustomObjectsBundle\DTO\CustomObjectDefinitionImportResult;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectDefinitionEditor;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectDefinitionExporter;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectDefinitionImporter;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectVersionManager;
use MauticPlugin\CustomObjectsBundle\Model\CustomItemModel;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Repository\CustomItemRepository;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * A dryRun of a REST request issues a confirmation key stored with the arguments of the equivalent MCP tool (so POST /api/confirmations/{key}
 * can apply it); a real write, and a call from an MCP tool (no route), never issue one.
 */
#[Group('area:co-objects')]
#[Group('risk:FLUXO')]
#[Group('risk:DADOS')]
final class DryRunConfirmationKeyTest extends TestCase
{
    /** @var ConfirmationService|MockObject */
    private $confirmations;

    /** @var CustomObjectModel|MockObject */
    private $model;

    protected function setUp(): void
    {
        if (!class_exists(ConfirmationService::class)) {
            $this->markTestSkipped('MauticMcpBundle is not installed');
        }
        $this->confirmations = $this->createMock(ConfirmationService::class);
        $this->model         = $this->createMock(CustomObjectModel::class);
    }

    private function rest(string $query = 'dryRun=1', string $content = ''): Request
    {
        parse_str($query, $params);
        $request = new Request($params, [], ['_route' => 'mautic_api_customobjects'], [], [], [], $content);

        return $request;
    }

    private function mcpCall(string $query = 'dryRun=1', string $content = ''): Request
    {
        parse_str($query, $params);

        return new Request($params, [], [], [], [], [], $content);
    }

    private function object(): CustomObject
    {
        $field = new CustomField();
        $field->setAlias('nome');
        $field->setLabel('Nome');
        $field->setType('text');
        $type = $this->createMock(CustomFieldTypeInterface::class);
        $field->setTypeObject($type);
        $object = new CustomObject();
        $object->setAlias('prova');
        $object->setNameSingular('Prova');
        $object->setNamePlural('Provas');
        $object->addCustomField($field);
        $this->setId($object, 7);

        return $object;
    }

    private function setId(object $entity, int $id): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setAccessible(true);
        $property->setValue($entity, $id);
    }

    private function main(?ConfirmationService $confirmations): CustomObjectApiController
    {
        $importer = $this->createMock(CustomObjectDefinitionImporter::class);
        $importer->method('import')->willReturn(new CustomObjectDefinitionImportResult($this->object(), false, []));
        $repository = $this->createMock(CustomItemRepository::class);
        $repository->method('getItemCount')->willReturn(3);
        $items = $this->createMock(CustomItemModel::class);
        $items->method('getRepository')->willReturn($repository);
        $this->model->method('fetchEntityByAlias')->willReturn($this->object());

        return new CustomObjectApiController(
            $importer,
            new CustomObjectDefinitionExporter(),
            $this->model,
            $items,
            $this->createMock(CustomObjectPermissionProvider::class),
            $this->createMock(CustomObjectVersionManager::class),
            $confirmations
        );
    }

    private function edit(?ConfirmationService $confirmations): CustomObjectEditApiController
    {
        $editor = $this->createMock(CustomObjectDefinitionEditor::class);
        $editor->method('editObject')->willReturn(['alias' => 'prova', 'changed' => true]);
        $editor->method('deleteField')->willReturn(['alias' => 'prova', 'changed' => true]);
        $this->model->method('fetchEntityByAlias')->willReturn($this->object());

        return new CustomObjectEditApiController($editor, $this->model, $this->createMock(CustomObjectPermissionProvider::class), $confirmations);
    }

    /**
     * @return mixed[]
     */
    private function body(\Symfony\Component\HttpFoundation\JsonResponse $response): array
    {
        return json_decode((string) $response->getContent(), true);
    }

    public function testApplyDefinitionDryRunIssuesAKeyWithTheDefinition(): void
    {
        $this->confirmations->expects($this->once())->method('withKey')
            ->with($this->anything(), 'custom_objects_apply_definition', ['definition' => ['alias' => 'prova', 'nameSingular' => 'Prova']], true)
            ->willReturnCallback(static fn (array $report): array => $report + ['confirmation' => ['key' => 'k-1']]);

        $response = $this->main($this->confirmations)->applyDefinitionAction(
            $this->rest('dryRun=1', '{"alias":"prova","nameSingular":"Prova"}'),
            'prova'
        );

        $this->assertSame('k-1', $this->body($response)['confirmation']['key']);
    }

    public function testApplyDefinitionRealWriteIssuesNoKey(): void
    {
        $this->confirmations->expects($this->never())->method('withKey');

        $response = $this->main($this->confirmations)->applyDefinitionAction($this->rest('dryRun=0', '{"alias":"prova"}'), 'prova');

        $this->assertArrayNotHasKey('confirmation', $this->body($response));
    }

    public function testApplyDefinitionFromAnMcpToolCallIssuesNoKeyHere(): void
    {
        $this->confirmations->expects($this->never())->method('withKey');

        $response = $this->main($this->confirmations)->applyDefinitionAction($this->mcpCall('dryRun=1', '{"alias":"prova"}'), 'prova');

        $this->assertArrayNotHasKey('confirmation', $this->body($response));
    }

    public function testApplyDefinitionWithoutTheMcpBundleStillAnswers(): void
    {
        $response = $this->main(null)->applyDefinitionAction($this->rest('dryRun=1', '{"alias":"prova"}'), 'prova');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertArrayNotHasKey('confirmation', $this->body($response));
    }

    public function testDeleteObjectDryRunIssuesAKeyWithTheAlias(): void
    {
        $this->confirmations->expects($this->once())->method('withKey')
            ->with($this->anything(), 'custom_objects_delete_object', ['alias' => 'prova'], true)
            ->willReturnCallback(static fn (array $report): array => $report + ['confirmation' => ['key' => 'k-2']]);

        $response = $this->main($this->confirmations)->deleteAction($this->rest(), 'prova');

        $this->assertSame('k-2', $this->body($response)['confirmation']['key']);
        $this->assertTrue($this->body($response)['wouldDelete']);
    }

    public function testDeleteObjectRealDeleteIssuesNoKey(): void
    {
        $this->confirmations->expects($this->never())->method('withKey');
        $this->model->expects($this->once())->method('delete');

        $this->main($this->confirmations)->deleteAction($this->rest('dryRun=0'), 'prova');
    }

    public function testDeleteObjectFromAnMcpToolCallIssuesNoKeyHere(): void
    {
        $this->confirmations->expects($this->never())->method('withKey');

        $this->assertArrayNotHasKey('confirmation', $this->body($this->main($this->confirmations)->deleteAction($this->mcpCall(), 'prova')));
    }

    public function testEditDefinitionDryRunKeyKeepsTheChangesAndTheDataLossFlag(): void
    {
        $this->confirmations->expects($this->once())->method('withKey')
            ->with($this->anything(), 'custom_objects_edit_definition', ['alias' => 'prova', 'confirmDataLoss' => false, 'changes' => ['namePlural' => 'Provas 2']], true)
            ->willReturnCallback(static fn (array $report): array => $report + ['confirmation' => ['key' => 'k-3']]);

        $response = $this->edit($this->confirmations)->editObjectAction($this->rest('dryRun=1', '{"namePlural":"Provas 2"}'), 'prova');

        $this->assertSame('k-3', $this->body($response)['confirmation']['key']);
    }

    public function testEditFieldKeyCarriesTheFieldAlias(): void
    {
        $this->confirmations->expects($this->once())->method('withKey')
            ->with($this->anything(), 'custom_objects_edit_definition', ['alias' => 'prova', 'confirmDataLoss' => true, 'field' => 'nome', 'changes' => ['label' => 'X']], true)
            ->willReturnCallback(static fn (array $report): array => $report);

        $this->edit($this->confirmations)->editFieldAction($this->rest('dryRun=1&confirmDataLoss=1', '{"label":"X"}'), 'prova', 'nome');
    }

    public function testDeleteFieldDryRunKeyUsesTheDeleteFieldToolAndNoChanges(): void
    {
        $this->confirmations->expects($this->once())->method('withKey')
            ->with($this->anything(), 'custom_objects_delete_field', ['alias' => 'prova', 'confirmDataLoss' => false, 'field' => 'nome'], true)
            ->willReturnCallback(static fn (array $report): array => $report + ['confirmation' => ['key' => 'k-4']]);

        $response = $this->edit($this->confirmations)->deleteFieldAction($this->rest(), 'prova', 'nome');

        $this->assertSame('k-4', $this->body($response)['confirmation']['key']);
    }

    public function testEditRealWriteAndMcpCallIssueNoKey(): void
    {
        $this->confirmations->expects($this->never())->method('withKey');
        $controller = $this->edit($this->confirmations);

        $this->assertArrayNotHasKey('confirmation', $this->body($controller->editObjectAction($this->rest('dryRun=0', '{"namePlural":"x"}'), 'prova')));
        $this->assertArrayNotHasKey('confirmation', $this->body($controller->editObjectAction($this->mcpCall('dryRun=1', '{"namePlural":"x"}'), 'prova')));
        $this->assertArrayNotHasKey('confirmation', $this->body($controller->deleteFieldAction($this->mcpCall(), 'prova', 'nome')));
    }

    public function testEditWithoutTheMcpBundleStillAnswers(): void
    {
        $response = $this->edit(null)->deleteFieldAction($this->rest(), 'prova', 'nome');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertArrayNotHasKey('confirmation', $this->body($response));
    }
}
