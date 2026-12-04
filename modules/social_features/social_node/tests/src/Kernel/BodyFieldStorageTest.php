<?php

declare(strict_types=1);

namespace Drupal\Tests\social_node\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\field\Entity\FieldStorageConfig;

/**
 * Tests that Social Node provides the node body field storage.
 *
 * Since Drupal 11.3 the node module no longer ships the body field storage, so
 * Social Node ships it in config/install. It can't be optional config: during
 * a site install optional config is only created once every module is in, and
 * the content type modules that ship a body field need the storage before.
 *
 * @group social_node
 */
class BodyFieldStorageTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'filter',
    'text',
    'node',
    'entity_access_by_field',
    'social_node',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
  }

  /**
   * Installing Social Node's default config creates the body field storage.
   */
  public function testInstallsBodyFieldStorage(): void {
    $this->assertEmpty(FieldStorageConfig::loadMultiple(['node.body']));

    $this->installConfig(['social_node']);

    $storage = FieldStorageConfig::loadByName('node', 'body');
    $this->assertNotNull($storage);
    $this->assertSame('text_with_summary', $storage->getType());
    $this->assertSame(1, $storage->getCardinality());
    $this->assertTrue($storage->isTranslatable());
    $this->assertTrue($storage->get('persist_with_no_fields'));
    $this->assertFalse($storage->isLocked());
  }

}
