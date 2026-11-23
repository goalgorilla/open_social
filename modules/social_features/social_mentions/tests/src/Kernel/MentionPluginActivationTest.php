<?php

declare(strict_types=1);

namespace Drupal\Tests\social_mentions\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\editor\Entity\Editor;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mentions\Entity\MentionsType;

/**
 * Tests when the CKEditor 5 Mentions plugin is enabled on a text format.
 *
 * The module is enabled for plugin discovery only; none of its config is
 * installed.
 *
 * @group social_mentions
 */
class MentionPluginActivationTest extends KernelTestBase {

  /**
   * The plugin id of the CKEditor 5 Mentions plugin.
   */
  private const PLUGIN_ID = 'social_mentions_mention';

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
    'social_mentions',
  ];

  /**
   * Data provider for testActivation().
   *
   * @return array
   *   The mentions filter status, the plugin settings and the expectation.
   */
  public static function activationProvider(): array {
    return [
      'key absent' => [TRUE, NULL, FALSE],
      'enabled false' => [TRUE, ['enabled' => FALSE], FALSE],
      'enabled true without the filter' => [FALSE, ['enabled' => TRUE], FALSE],
      'enabled true with the filter' => [TRUE, ['enabled' => TRUE], TRUE],
    ];
  }

  /**
   * The plugin needs both the mentions filter and enabled: true.
   *
   * @dataProvider activationProvider
   */
  public function testActivation(bool $with_filter, ?array $plugin_settings, bool $expected): void {
    $editor = $this->createEditor($with_filter, $plugin_settings);

    $enabled = $this->container->get('plugin.manager.ckeditor5.plugin')->getEnabledDefinitions($editor);

    $this->assertSame($expected, isset($enabled[self::PLUGIN_ID]));
  }

  /**
   * The editor receives the prefix and suffix of the configured mention type.
   */
  public function testDynamicConfigReadsMentionType(): void {
    // mentions.settings has no schema for suggestions_format, so it stays
    // unset here, which selects the ProfileMention type.
    MentionsType::create([
      'id' => 'ProfileMention',
      'name' => 'ProfileMention',
      'description' => 'Mention by Profile entity',
      'mention_type' => 'entity',
      'input' => [
        'prefix' => '{{',
        'suffix' => '}}',
        'entity_type' => 'profile',
        'inputvalue' => 'profile_id',
      ],
    ])->save();
    $editor = $this->createEditor(TRUE, ['enabled' => TRUE]);

    $config = $this->container->get('plugin.manager.ckeditor5.plugin')->getCKEditor5PluginConfig($editor)['config']['socialMention'];

    $this->assertSame([
      'url' => '/mentions-autocomplete',
      'prefix' => '{{',
      'suffix' => '}}',
      'suggestionsFormat' => NULL,
    ], $config);
  }

  /**
   * No shipped CKEditor 5 editor enables the plugin.
   */
  public function testShippedEditorsDoNotEnablePlugin(): void {
    $directory = $this->container->get('extension.list.module')->getPath('social_editor') . '/config/install';
    $files = glob($directory . '/editor.editor.*.yml') ?: [];

    $this->assertEqualsCanonicalizing(
      ['editor.editor.basic_html.yml', 'editor.editor.full_html.yml', 'editor.editor.mail_html.yml'],
      array_map('basename', $files),
    );
    foreach ($files as $file) {
      $editor = Yaml::decode((string) file_get_contents($file));
      $this->assertArrayNotHasKey(self::PLUGIN_ID, $editor['settings']['plugins'] ?? [], basename($file));
    }
  }

  /**
   * Creates a text format and its CKEditor 5 editor.
   *
   * @param bool $with_filter
   *   Whether the format has the mentions filter enabled.
   * @param array|null $plugin_settings
   *   The Mentions plugin settings, or NULL to leave the key out.
   *
   * @return \Drupal\editor\Entity\Editor
   *   The saved editor.
   */
  private function createEditor(bool $with_filter, ?array $plugin_settings): Editor {
    $filters = [];
    if ($with_filter) {
      $filters['filter_mentions'] = [
        'id' => 'filter_mentions',
        'provider' => 'mentions',
        'status' => TRUE,
        'weight' => 10,
        'settings' => ['mentions_filter' => ['UserMention' => 'UserMention']],
      ];
    }
    FilterFormat::create([
      'format' => 'mentions_format',
      'name' => 'Mentions format',
      'filters' => $filters,
    ])->save();

    $plugins = $plugin_settings === NULL ? [] : [self::PLUGIN_ID => $plugin_settings];
    $editor = Editor::create([
      'format' => 'mentions_format',
      'editor' => 'ckeditor5',
      'settings' => [
        'toolbar' => ['items' => ['bold']],
        'plugins' => $plugins,
      ],
      'image_upload' => ['status' => FALSE],
    ]);
    $editor->save();

    return $editor;
  }

}
