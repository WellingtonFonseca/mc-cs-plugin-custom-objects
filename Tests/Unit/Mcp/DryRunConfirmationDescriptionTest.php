<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Mcp;

use MauticPlugin\CustomObjectsBundle\Mcp\ApplyCustomObjectDefinitionTool;
use MauticPlugin\CustomObjectsBundle\Mcp\DeleteCustomFieldTool;
use MauticPlugin\CustomObjectsBundle\Mcp\DeleteCustomItemsTool;
use MauticPlugin\CustomObjectsBundle\Mcp\DeleteCustomObjectTool;
use MauticPlugin\CustomObjectsBundle\Mcp\EditCustomObjectDefinitionTool;
use MauticPlugin\CustomObjectsBundle\Mcp\LinkCustomItemTool;
use MauticPlugin\CustomObjectsBundle\Mcp\SaveCustomItemsTool;
use MauticPlugin\CustomObjectsBundle\Mcp\UnlinkCustomItemTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * tools/list: the model learns from the dryRun text of every write tool that the simulation returns a confirmation key, and that
 * dryRun=false saves directly. Without it the agent never uses the key.
 */
#[Group('area:co-objects')]
#[Group('risk:FLUXO')]
class DryRunConfirmationDescriptionTest extends TestCase
{
    protected function setUp(): void
    {
        if (!interface_exists(\MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface::class)) {
            $this->markTestSkipped('MauticMcpBundle is not installed');
        }
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function writeTools(): iterable
    {
        foreach ([
            ApplyCustomObjectDefinitionTool::class,
            EditCustomObjectDefinitionTool::class,
            DeleteCustomObjectTool::class,
            DeleteCustomFieldTool::class,
            SaveCustomItemsTool::class,
            DeleteCustomItemsTool::class,
            LinkCustomItemTool::class,
            UnlinkCustomItemTool::class,
        ] as $class) {
            yield substr($class, (int) strrpos($class, '\\') + 1) => [$class];
        }
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('writeTools')]
    public function testDryRunDescriptionTellsAboutTheConfirmationKey(string $class): void
    {
        $tool   = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $dryRun = $tool->inputSchema()['properties']['dryRun'];

        $this->assertSame('boolean', $dryRun['type']);
        $this->assertTrue($dryRun['default']);
        $this->assertStringContainsString('"confirmation" key', $dryRun['description']);
        $this->assertStringContainsString('confirm_action', $dryRun['description']);
        $this->assertStringContainsString('7 days', $dryRun['description']);
        $this->assertStringContainsString('false saves directly, without a key', $dryRun['description']);
    }
}
