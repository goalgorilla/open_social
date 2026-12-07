<?php

declare(strict_types=1);

namespace Drupal\Tests\social_group_invite\Kernel;

use Drupal\KernelTests\KernelTestBase;

/**
 * Tests installing social_group_invite on a site without social_group_gvbo.
 *
 * The invite VBO confirm form extends a social_group_gvbo class, so the router
 * only builds if installing social_group_invite also installs
 * social_group_gvbo.
 *
 * @group social_group_invite
 */
class InstallWithoutGroupVboTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Modules inside the social profile are only discovered for its sites.
    $this->setInstallProfile('social');
  }

  /**
   * Tests that the router builds after installing social_group_invite.
   */
  public function testInstallAndRebuildRouter(): void {
    $extension = $this->container->get('extension.list.module')->get('social_group_invite');
    // The module list sets every dependency, direct or not, on this dynamic
    // property.
    /** @var array<string, \Drupal\Core\Extension\Dependency> $requires */
    // @phpstan-ignore property.notFound
    $requires = $extension->requires;
    $this->enableModules(array_diff(array_keys($requires), ['social_group_gvbo']));
    // The module installer reads which config_modify files were applied.
    $this->installConfig(['config_modify']);
    $this->assertFalse($this->container->get('module_handler')->moduleExists('social_group_gvbo'));

    $this->container->get('module_installer')->install(['social_group_invite']);

    $this->assertTrue(\Drupal::moduleHandler()->moduleExists('social_group_gvbo'));
    \Drupal::service('router.builder')->rebuild();
    $route = \Drupal::service('router.route_provider')->getRouteByName('social_group_invite.views_bulk_operations.confirm');
    $this->assertTrue(class_exists($route->getDefault('_form')));
  }

}
