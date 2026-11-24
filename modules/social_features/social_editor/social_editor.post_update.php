<?php

/**
 * @file
 * Post update hooks for the social_editor module.
 */

use Drupal\Core\Extension\Dependency;
use Drupal\Core\Utility\UpdateException;

/**
 * Uninstall the CKEditor 4 module.
 *
 * Drupal 11 can't run CKEditor 4, and every text format we ship uses CKEditor
 * 5 by now. This runs after the update hooks that move formats to CKEditor 5.
 * Uninstalling the module would delete the editor configuration of a format
 * that still uses CKEditor 4, so in that case the update stops and names the
 * formats instead. The module's code is removed in a later release, once every
 * site has run this update.
 */
function social_editor_post_update_uninstall_ckeditor4(): string {
  if (!\Drupal::moduleHandler()->moduleExists('ckeditor')) {
    return 'The CKEditor 4 module is not installed.';
  }

  $formats = array_keys(\Drupal::entityTypeManager()
    ->getStorage('editor')
    ->loadByProperties(['editor' => 'ckeditor']));
  if ($formats !== []) {
    throw new UpdateException(sprintf(
      'Can not uninstall the CKEditor 4 module, because these text formats still use it: %s. Switch them to CKEditor 5 or to no editor at /admin/config/content/formats, then run the database updates again.',
      implode(', ', $formats),
    ));
  }

  $dependents = [];
  foreach (\Drupal::service('extension.list.module')->getAllInstalledInfo() as $module => $info) {
    foreach ($info['dependencies'] ?? [] as $dependency) {
      if (Dependency::createFromString($dependency)->getName() === 'ckeditor') {
        $dependents[] = $module;
      }
    }
  }
  if ($dependents !== []) {
    throw new UpdateException(sprintf(
      'Can not uninstall the CKEditor 4 module, because these modules still depend on it: %s. Remove the dependency or uninstall them, then run the database updates again.',
      implode(', ', $dependents),
    ));
  }

  \Drupal::service('module_installer')->uninstall(['ckeditor'], FALSE);

  return 'Uninstalled the CKEditor 4 module.';
}
