<?php

declare(strict_types=1);

namespace Drupal\Tests\social_language\Unit;

use Drupal\social_language\Hooks\FixEmptyAttachedLanguageSwitcher;
use Drupal\Tests\UnitTestCase;

/**
 * Tests hiding the language switcher block when it has no links.
 *
 * @coversDefaultClass \Drupal\social_language\Hooks\FixEmptyAttachedLanguageSwitcher
 * @group social_language
 */
class FixEmptyAttachedLanguageSwitcherTest extends UnitTestCase {

  /**
   * A switcher without links renders as empty but keeps its cacheability.
   *
   * @covers ::preRender
   */
  public function testWithoutLinksIsEmpty(): void {
    $build = [
      '#cache' => ['tags' => ['config:block.block.languageswitcher']],
      '#attributes' => [],
      'content' => [
        '#cache' => ['contexts' => ['url.path']],
        '#attached' => [],
      ],
    ];

    $result = FixEmptyAttachedLanguageSwitcher::preRender($build);

    $this->assertSame('', $result['#markup']);
    $this->assertArrayNotHasKey('content', $result);
    $this->assertContains('config:block.block.languageswitcher', $result['#cache']['tags']);
    $this->assertContains('url.path', $result['#cache']['contexts']);
  }

  /**
   * A switcher whose links were all removed renders as empty too.
   *
   * @covers ::preRender
   */
  public function testWithEmptyLinksIsEmpty(): void {
    $build = [
      '#cache' => [],
      'content' => [
        '#theme' => 'links__language_block',
        '#links' => [],
      ],
    ];

    $this->assertSame('', FixEmptyAttachedLanguageSwitcher::preRender($build)['#markup']);
  }

  /**
   * A switcher with links is left alone.
   *
   * @covers ::preRender
   */
  public function testWithLinksIsKept(): void {
    $build = [
      '#cache' => [],
      'content' => [
        '#theme' => 'links__language_block',
        '#links' => ['en' => [], 'nl' => []],
      ],
    ];

    $this->assertSame($build, FixEmptyAttachedLanguageSwitcher::preRender($build));
  }

}
