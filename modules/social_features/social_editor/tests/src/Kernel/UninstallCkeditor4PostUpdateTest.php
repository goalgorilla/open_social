<?php

declare(strict_types=1);

namespace Drupal\Tests\social_editor\Kernel;

use Drupal\Core\Utility\UpdateException;
use Drupal\editor\Entity\Editor;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;

/**
 * Tests social_editor_post_update_uninstall_ckeditor4().
 *
 * @group social_editor
 */
class UninstallCkeditor4PostUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'filter',
    'editor',
    'ckeditor',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Uninstalling a module deletes its rows in users_data.
    $this->installSchema('user', ['users_data']);

    require_once $this->root . '/' . $this->container->get('extension.list.module')->getPath('social_editor') . '/social_editor.post_update.php';
  }

  /**
   * The update uninstalls CKEditor 4 when nothing uses it.
   */
  public function testUninstallsUnusedCkeditor4(): void {
    $this->assertSame('Uninstalled the CKEditor 4 module.', social_editor_post_update_uninstall_ckeditor4());
    $this->assertFalse($this->container->get('module_handler')->moduleExists('ckeditor'));
  }

  /**
   * The update does nothing when CKEditor 4 isn't installed.
   */
  public function testSkipsWhenNotInstalled(): void {
    $this->container->get('module_installer')->uninstall(['ckeditor']);

    $this->assertSame('The CKEditor 4 module is not installed.', social_editor_post_update_uninstall_ckeditor4());
  }

  /**
   * The update stops, and keeps the format's editor, when a format uses it.
   */
  public function testStopsWhenFormatUsesCkeditor4(): void {
    FilterFormat::create(['format' => 'site_built', 'name' => 'Site built'])->save();
    Editor::create(['format' => 'site_built', 'editor' => 'ckeditor'])->save();

    try {
      social_editor_post_update_uninstall_ckeditor4();
      $this->fail('The update did not stop.');
    }
    catch (UpdateException $e) {
      $this->assertStringContainsString('these text formats still use it: site_built.', $e->getMessage());
    }

    $this->assertTrue($this->container->get('module_handler')->moduleExists('ckeditor'));
    $this->assertNotNull(Editor::load('site_built'));
  }

}
