<?php

declare(strict_types=1);

namespace Drupal\social_mentions\Hooks;

use Drupal\ckeditor5\Plugin\CKEditor5PluginManagerInterface;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\editor\EditorInterface;
use Drupal\filter\FilterFormatInterface;
use Drupal\hux\Attribute\Alter;
use Drupal\mentions\Plugin\Filter\MentionsFilter;
use Drupal\profile\Entity\ProfileInterface;

/**
 * Gives the CKEditor 5 Mentions plugin the names behind stored tokens.
 */
final class MentionNamesHooks {

  /**
   * Constructs a MentionNamesHooks object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\ckeditor5\Plugin\CKEditor5PluginManagerInterface $ckeditor5PluginManager
   *   The CKEditor 5 plugin manager.
   */
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly CKEditor5PluginManagerInterface $ckeditor5PluginManager,
  ) {}

  /**
   * Adds the names map to every text format element.
   *
   * The callback is static because element info is cached.
   *
   * @param array $info
   *   The element info, keyed by element type.
   */
  #[Alter('element_info')]
  public function addProcessCallback(array &$info): void {
    if (isset($info['text_format'])) {
      $info['text_format']['#process'][] = [self::class, 'processTextFormat'];
    }
  }

  /**
   * Process callback for text format elements.
   *
   * @param array $element
   *   The text format element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The processed element.
   */
  public static function processTextFormat(array $element, FormStateInterface $form_state): array {
    return \Drupal::service(self::class)->attachMentionNames($element, $form_state);
  }

  /**
   * Attaches the exact token => display name map for the element's text.
   *
   * Tokens are resolved by the format's own mentions filter, the same call
   * that renders them. The submitted value is read too, so mentions added
   * before a failed validation still show as names.
   *
   * @param array $element
   *   The text format element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The element, with the map in drupalSettings.socialMentions.names.
   */
  public function attachMentionNames(array $element, FormStateInterface $form_state): array {
    $user_input = $form_state->getUserInput();
    $input = NestedArray::getValue($user_input, [...$element['#parents'], 'value']);
    $text = trim(($element['value']['#default_value'] ?? '') . ' ' . (is_string($input) ? $input : ''));
    $format = $element['#format'] ?? NULL;
    $format_id = $format instanceof FilterFormatInterface ? $format->id() : $format;

    if ($text === '' || !is_string($format_id)) {
      return $element;
    }

    $editor = $this->entityTypeManager->getStorage('editor')->load($format_id);
    if (
      !$editor instanceof EditorInterface ||
      $editor->getEditor() !== 'ckeditor5' ||
      !isset($this->ckeditor5PluginManager->getEnabledDefinitions($editor)['social_mentions_mention'])
    ) {
      return $element;
    }

    // The plugin's filter condition guarantees the filter is enabled here.
    $filter_format = $editor->getFilterFormat();
    assert($filter_format instanceof FilterFormatInterface);
    $filter = $filter_format->filters('filter_mentions');
    assert($filter instanceof MentionsFilter);
    if (!$filter->shouldApplyFilter()) {
      return $element;
    }

    $names = [];
    $cacheability = CacheableMetadata::createFromRenderArray($element)
      ->addCacheableDependency($editor)
      ->addCacheableDependency($filter_format);
    foreach ($filter->getMentions($text) as $token => $mention) {
      $entity = $this->entityTypeManager
        ->getStorage($mention['target']['entity_type'])
        ->load($mention['target']['entity_id']);
      $account = $entity instanceof ProfileInterface ? $entity->getOwner() : $entity;
      if ($entity === NULL || !$account instanceof AccountInterface) {
        continue;
      }

      $cacheability->addCacheableDependency($entity)->addCacheableDependency($account);
      // A mention without a visible name is dropped by the editor on save, so
      // such a token stays raw text.
      $name = strip_tags((string) $account->getDisplayName());
      if ($name !== '') {
        $names[$token] = $name;
      }
    }

    $element['#attached']['drupalSettings']['socialMentions']['names'] = $names;
    $cacheability->applyTo($element);

    return $element;
  }

}
