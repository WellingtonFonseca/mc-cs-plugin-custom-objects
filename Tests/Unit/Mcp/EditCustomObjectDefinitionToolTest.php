<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Mcp;

use MauticPlugin\CustomObjectsBundle\Controller\Api\CustomObjectEditApiController;
use MauticPlugin\CustomObjectsBundle\Mcp\EditCustomObjectDefinitionTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * edit_definition: flags live next to "changes", never inside it; a no-op edit answers "changes" as {} (outputSchema says object).
 */
#[Group('area:co-objects')]
#[Group('risk:FLUXO')]
class EditCustomObjectDefinitionToolTest extends TestCase
{
    protected function setUp(): void
    {
        if (!interface_exists(\MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface::class)) {
            $this->markTestSkipped('MauticMcpBundle is not installed');
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function flagsInsideChanges(): array
    {
        return ['dryRun' => ['dryRun'], 'confirmDataLoss' => ['confirmDataLoss']];
    }

    #[DataProvider('flagsInsideChanges')]
    public function testFlagInsideChangesIsRefusedAndNothingIsCalled(string $flag): void
    {
        $controller = $this->createMock(CustomObjectEditApiController::class);
        $controller->expects($this->never())->method('editObjectAction');
        $controller->expects($this->never())->method('editFieldAction');

        $result = (new EditCustomObjectDefinitionTool($controller))->call(['alias' => 'cars', 'changes' => ['namePlural' => 'Cars', $flag => false]]);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString($flag, $result['content'][0]['text']);
    }

    public function testNoOpEditAnswersChangesAsEmptyObject(): void
    {
        $controller = $this->createMock(CustomObjectEditApiController::class);
        $controller->method('editObjectAction')
            ->willReturn(new JsonResponse(['alias' => 'cars', 'dryRun' => true, 'changed' => false, 'changes' => [], 'affectedItems' => 0]));

        $result = (new EditCustomObjectDefinitionTool($controller))->call(['alias' => 'cars', 'changes' => ['namePlural' => 'Cars']]);

        $this->assertFalse($result['isError']);
        $this->assertInstanceOf(\stdClass::class, $result['structuredContent']['changes']);
        $this->assertStringContainsString('"changes":{}', $result['content'][0]['text']);
    }

    public function testDryRunDefaultsToTrueAndFieldEditGoesToTheFieldRoute(): void
    {
        $controller = $this->createMock(CustomObjectEditApiController::class);
        $controller->expects($this->never())->method('editObjectAction');
        $controller->expects($this->once())->method('editFieldAction')
            ->with($this->callback(function (Request $r): bool {
                $b = json_decode($r->getContent(), true);

                return true === $b['dryRun'] && false === $b['confirmDataLoss'] && 'Color' === $b['label'];
            }), 'cars', 'color')
            ->willReturn(new JsonResponse(['alias' => 'cars', 'field' => 'color', 'dryRun' => true, 'changed' => false, 'changes' => ['label' => ['from' => 'A', 'to' => 'Color']], 'affectedItems' => 0]));

        $result = (new EditCustomObjectDefinitionTool($controller))->call(['alias' => 'cars', 'field' => 'color', 'changes' => ['label' => 'Color']]);

        $this->assertFalse($result['isError']);
        $this->assertSame('Color', $result['structuredContent']['changes']['label']['to']);
    }

    public function testDataLossRefusalFromRestIsAnError(): void
    {
        $controller = $this->createMock(CustomObjectEditApiController::class);
        $controller->method('editFieldAction')->willReturn(new JsonResponse(['errors' => [['message' => '3 items use option "red"']]], 409));

        $result = (new EditCustomObjectDefinitionTool($controller))->call(['alias' => 'cars', 'field' => 'color', 'changes' => ['options' => []], 'dryRun' => false]);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('3 items', $result['content'][0]['text']);
    }
}
