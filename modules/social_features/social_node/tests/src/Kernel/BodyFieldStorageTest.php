<?php

declare(strict_types=1);

namespace Drupal\Tests\social_node\Kernel;

use Drupal\Core\Config\FileStorage;
use Drupal\KernelTests\KernelTestBase;
use Drupal\field\Entity\FieldStorageConfig;

/**
 * Tests that Social Node provides the node body field storage.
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
    'filter',
    'text',
    'node',
    'social_node',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->container->get('module_handler')->loadInclude('social_node', 'install');
  }

  /**
   * The storage is created when the node module did not provide it.
   */
  public function testCreatesMissingStorage(): void {
    // Since Drupal 11.3 the node module no longer ships the storage. Remove
    // any copy an older core created so this test covers both versions.
    FieldStorageConfig::loadByName('node', 'body')?->delete();

    _social_node_ensure_body_field_storage();

    $storage = FieldStorageConfig::loadByName('node', 'body');
    $this->assertNotNull($storage);
    $this->assertSame('text_with_summary', $storage->getType());
    $this->assertSame(1, $storage->getCardinality());
    $this->assertTrue($storage->isTranslatable());
    $this->assertTrue($storage->get('persist_with_no_fields'));
    $this->assertFalse($storage->isLocked());
  }

  /**
   * An existing storage is left alone.
   */
  public function testKeepsExistingStorage(): void {
    FieldStorageConfig::loadByName('node', 'body')?->delete();
    $existing = FieldStorageConfig::create([
      'field_name' => 'body',
      'entity_type' => 'node',
      'type' => 'text_with_summary',
      'persist_with_no_fields' => TRUE,
    ]);
    $existing->save();

    _social_node_ensure_body_field_storage();

    $this->assertSame($existing->uuid(), FieldStorageConfig::loadByName('node', 'body')?->uuid());
  }

  /**
   * Our copy matches the one the node module ships, while it still does.
   */
  public function testMatchesNodeModuleCopy(): void {
    $node_path = $this->container->get('extension.list.module')->getPath('node') . '/config/install';
    $core_copy = (new FileStorage($node_path))->read('field.storage.node.body');
    if ($core_copy === FALSE) {
      $this->markTestSkipped('The node module no longer ships field.storage.node.body.');
    }

    $social_node_path = $this->container->get('extension.list.module')->getPath('social_node') . '/config/optional';
    $this->assertSame($core_copy, (new FileStorage($social_node_path))->read('field.storage.node.body'));
  }

}
