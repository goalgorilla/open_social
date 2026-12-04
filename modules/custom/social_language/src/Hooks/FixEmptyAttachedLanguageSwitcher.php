<?php

declare(strict_types=1);

namespace Drupal\social_language\Hooks;

use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\hux\Attribute\Alter;

/**
 * Hides the language switcher block when it has no links.
 *
 * Works around a regression in Drupal core, where the block also returns
 * #attached when there are no links and is no longer treated as empty.
 *
 * @todo Remove this workaround when the regression from
 *   https://www.drupal.org/node/2232375 is fixed in Drupal core.
 */
final class FixEmptyAttachedLanguageSwitcher implements TrustedCallbackInterface {

  /**
   * Implements hook_block_view_BASE_BLOCK_ID_alter() for language_block.
   */
  #[Alter('block_view_language_block')]
  public function hideWhenEmpty(array &$build, BlockPluginInterface $block): void {
    $build['#pre_render'][] = [self::class, 'preRender'];
  }

  /**
   * Renders the block as empty when the switcher has no links.
   *
   * The language block can return #attached when there are no links. Core then
   * does not treat it as empty and renders the block title on its own.
   */
  public static function preRender(array $build): array {
    if (!isset($build['content']) || !empty($build['content']['#links'])) {
      return $build;
    }

    $empty = [
      '#markup' => '',
      '#cache' => $build['#cache'] ?? [],
    ];
    CacheableMetadata::createFromRenderArray($empty)
      ->merge(CacheableMetadata::createFromRenderArray($build['content']))
      ->applyTo($empty);

    return $empty;
  }

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['preRender'];
  }

}
