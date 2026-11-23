<?php

declare(strict_types=1);

namespace Drupal\Tests\mentions\Kernel;

use Drupal\ckeditor5\Plugin\Editor\CKEditor5;
use Drupal\editor\Entity\Editor;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;

/**
 * Tests that a text format with the mentions filter can use CKEditor 5.
 *
 * CKEditor 5 compares the HTML each restrictor filter allows with the HTML its
 * plugins produce. The mentions filter restricts nothing, so declaring it a
 * restrictor made every format carrying it fail that comparison.
 *
 * @group mentions
 */
class MentionsFilterCkeditor5PairTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'filter',
    'editor',
    'ckeditor5',
    'mentions',
  ];

  /**
   * A format with the mentions filter and a CKEditor 5 editor validates.
   */
  public function testPairWithMentionsFilterIsValid(): void {
    $format = FilterFormat::create([
      'format' => 'mentions_test',
      'name' => 'Mentions test',
      'filters' => [
        'filter_html' => [
          'id' => 'filter_html',
          'provider' => 'filter',
          'status' => TRUE,
          'weight' => -10,
          'settings' => [
            'allowed_html' => '<br> <p> <strong>',
            'filter_html_help' => FALSE,
            'filter_html_nofollow' => FALSE,
          ],
        ],
        'filter_mentions' => [
          'id' => 'filter_mentions',
          'provider' => 'mentions',
          'status' => TRUE,
          'weight' => -10,
          'settings' => [
            'mentions_filter' => [],
          ],
        ],
      ],
    ]);
    $format->save();

    $editor = Editor::create([
      'format' => 'mentions_test',
      'editor' => 'ckeditor5',
      'settings' => [
        'toolbar' => [
          'items' => ['bold'],
        ],
        'plugins' => [],
      ],
      'image_upload' => ['status' => FALSE],
    ]);
    $editor->save();

    $messages = [];
    foreach (CKEditor5::validatePair($editor, $format) as $violation) {
      $messages[] = (string) $violation->getMessage();
    }

    $this->assertSame([], $messages);
  }

}
