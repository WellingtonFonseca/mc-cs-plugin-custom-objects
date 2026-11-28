<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Integration;

use Mautic\PluginBundle\Entity\Integration;
use MauticPlugin\CustomObjectsBundle\Integration\CustomObjectsIntegration;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:co-objects')]
#[Group('area:plugin-settings')]
#[Group('risk:INFRA')]
#[Group('risk:UI')]
class CustomObjectsIntegrationTest extends TestCase
{
    private function integration(): CustomObjectsIntegration
    {
        // the constructor takes a fixed list of core services, not needed here
        $integration = (new \ReflectionClass(CustomObjectsIntegration::class))->newInstanceWithoutConstructor();
        // getFormNotes() reads the installed version from the Integration settings (Plugin row)
        $settings    = new \ReflectionProperty(\Mautic\PluginBundle\Integration\AbstractIntegration::class, 'settings');
        $settings->setValue($integration, new \Mautic\PluginBundle\Entity\Integration());

        return $integration;
    }

    public function testItIsTheTileOfThePlugin(): void
    {
        $integration = $this->integration();

        $this->assertSame('CustomObjects', $integration->getName());
        $this->assertSame('Custom Objects', $integration->getDisplayName());
        $this->assertSame('none', $integration->getAuthenticationType());
        $this->assertSame([], $integration->getRequiredKeyFields(), 'no keys: the modal only shows the About tab and the change log');
    }

    public function testTheAboutBlockAndTheChangeLogAreTheCustomNoteOfTheFirstTab(): void
    {
        $note = $this->integration()->getFormNotes('custom');

        $this->assertSame('@CustomObjects/Integration/_settings_tabs.html.twig', $note['template']);
        $this->assertSame(CustomObjectsIntegration::ICON, $note['parameters']['icon']);
        $this->assertTrue($note['custom'], 'core only draws the note when custom is set');
        $this->assertNotEmpty($note['parameters']['days']);
    }

    public function testTheTileIconIsTheFileCoreLooksForAndMatchesThePluginIcon(): void
    {
        $this->assertSame('plugins/CustomObjectsBundle/Assets/img/'.strtolower(CustomObjectsIntegration::NAME).'.png', CustomObjectsIntegration::ICON);
        $this->assertFileEquals(__DIR__.'/../../../Assets/img/icon.png', __DIR__.'/../../../Assets/img/customobjects.png');
    }

    public function testTheTabsTemplateDrawsTheAboutBlockBeforeTheChangeLog(): void
    {
        $template = file_get_contents(__DIR__.'/../../../Resources/views/Integration/_settings_tabs.html.twig');

        $this->assertLessThan(strpos($template, '_changelog.html.twig'), strpos($template, '_about.html.twig'));
    }

    public function testTheOtherSectionsKeepCoresNotes(): void
    {
        $this->assertSame(['', 'info'], $this->integration()->getFormNotes('authorization'));
    }

    /** The integration without core's services: reading its keys (what core does next) is cut out. */
    private function integrationWithoutKeys(): CustomObjectsIntegration
    {
        return new class() extends CustomObjectsIntegration {
            public function __construct()
            {
            }

            public function getDecryptedApiKeys($entity = false)
            {
                return [];
            }
        };
    }

    public function testANewIntegrationIsBornPublishedButASavedOneKeepsItsState(): void
    {
        $new = new Integration();
        $this->integrationWithoutKeys()->setIntegrationSettings($new);
        $this->assertTrue($new->getIsPublished(), 'a new row is turned on');

        $saved = new class() extends Integration {
            public function getId(): int
            {
                return 25;
            }
        };
        $saved->setIsPublished(false);
        $this->integrationWithoutKeys()->setIntegrationSettings($saved);
        $this->assertFalse($saved->getIsPublished(), 'a saved row is left as it is');
    }

    public function testTheTileOfTheIntegrationHasTheSameIconAsThePlugin(): void
    {
        // core looks for Assets/img/<integration name in lower case>.png for the tile of an integration
        $dir = __DIR__.'/../../../Assets/img/';

        $this->assertFileExists($dir.strtolower(CustomObjectsIntegration::NAME).'.png');
        $this->assertSame(md5_file($dir.'icon.png'), md5_file($dir.'customobjects.png'));
    }

    public function testItIsRegisteredWithCoresServicesInTheConfig(): void
    {
        $config = require __DIR__.'/../../../Config/config.php';
        $entry  = $config['services']['integrations']['mautic.integration.customobjects'];

        $this->assertSame(CustomObjectsIntegration::class, $entry['class']);
        $this->assertCount(16, $entry['arguments'], 'AbstractIntegration takes 16 services');
    }
}
