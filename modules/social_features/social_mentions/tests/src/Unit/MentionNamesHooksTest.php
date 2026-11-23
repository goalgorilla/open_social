<?php

declare(strict_types=1);

namespace Drupal\Tests\social_mentions\Unit;

use Drupal\ckeditor5\Plugin\CKEditor5PluginManagerInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormState;
use Drupal\editor\EditorInterface;
use Drupal\filter\FilterFormatInterface;
use Drupal\mentions\Plugin\Filter\MentionsFilter;
use Drupal\profile\Entity\ProfileInterface;
use Drupal\social_mentions\Hooks\MentionNamesHooks;
use Drupal\Tests\UnitTestCase;
use Drupal\user\UserInterface;

/**
 * Tests the token => name map given to the CKEditor 5 Mentions plugin.
 *
 * @coversDefaultClass \Drupal\social_mentions\Hooks\MentionNamesHooks
 * @group social_mentions
 */
class MentionNamesHooksTest extends UnitTestCase {

  /**
   * The mocked entity storages, keyed by entity type ID.
   *
   * @var \Drupal\Core\Entity\EntityStorageInterface[]&\PHPUnit\Framework\MockObject\MockObject[]
   */
  protected array $storages = [];

  /**
   * The mocked CKEditor 5 plugin manager.
   *
   * @var \Drupal\ckeditor5\Plugin\CKEditor5PluginManagerInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  protected CKEditor5PluginManagerInterface $pluginManager;

  /**
   * The mocked mentions filter of the format.
   *
   * @var \Drupal\mentions\Plugin\Filter\MentionsFilter&\PHPUnit\Framework\MockObject\MockObject
   */
  protected MentionsFilter $filter;

  /**
   * The hooks class under test.
   */
  protected MentionNamesHooks $hooks;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    foreach (['editor', 'profile', 'user'] as $entity_type_id) {
      $this->storages[$entity_type_id] = $this->createMock(EntityStorageInterface::class);
    }
    $entity_type_manager = $this->createMock(EntityTypeManagerInterface::class);
    $entity_type_manager->method('getStorage')
      ->willReturnCallback(fn (string $entity_type_id) => $this->storages[$entity_type_id]);

    $this->pluginManager = $this->createMock(CKEditor5PluginManagerInterface::class);
    $this->filter = $this->createMock(MentionsFilter::class);
    $this->hooks = new MentionNamesHooks($entity_type_manager, $this->pluginManager);

    $container = new ContainerBuilder();
    $container->set(MentionNamesHooks::class, $this->hooks);
    \Drupal::setContainer($container);
  }

  /**
   * The process callback is added to text format elements only.
   *
   * @covers ::addProcessCallback
   */
  public function testAddProcessCallback(): void {
    $info = [
      'text_format' => ['#process' => [['TextFormat', 'processFormat']]],
      'textarea' => ['#process' => []],
    ];

    $this->hooks->addProcessCallback($info);

    $this->assertSame([
      'text_format' => [
        '#process' => [
          ['TextFormat', 'processFormat'],
          [MentionNamesHooks::class, 'processTextFormat'],
        ],
      ],
      'textarea' => ['#process' => []],
    ], $info);

    $info = ['textarea' => ['#process' => []]];
    $this->hooks->addProcessCallback($info);
    $this->assertSame(['textarea' => ['#process' => []]], $info);
  }

  /**
   * The static callback delegates to the service.
   *
   * @covers ::processTextFormat
   */
  public function testProcessTextFormatDelegates(): void {
    $this->mockEditor('ckeditor5', TRUE);
    $this->filter->expects($this->once())->method('getMentions')->with('[~2]')->willReturn([]);

    $element = MentionNamesHooks::processTextFormat($this->element('[~2]'), (new FormState())->setUserInput([]));

    $this->assertSame([], $element['#attached']['drupalSettings']['socialMentions']['names']);
  }

  /**
   * Data provider for testEarlyReturn().
   *
   * @return array
   *   The element value, its format, the editor and whether it is enabled.
   */
  public static function earlyReturnProvider(): array {
    return [
      'empty value' => ['', 'mentions', 'ckeditor5', TRUE],
      'no format' => ['[~2]', NULL, 'ckeditor5', TRUE],
      'no editor' => ['[~2]', 'mentions', NULL, TRUE],
      'not CKEditor 5' => ['[~2]', 'mentions', 'ckeditor', TRUE],
      'plugin not enabled' => ['[~2]', 'mentions', 'ckeditor5', FALSE],
    ];
  }

  /**
   * Elements that cannot show mentions are left unchanged.
   *
   * @covers ::attachMentionNames
   * @dataProvider earlyReturnProvider
   */
  public function testEarlyReturn(string $value, ?string $format, ?string $editor_plugin, bool $enabled): void {
    $this->mockEditor($editor_plugin, $enabled);
    $this->filter->expects($this->never())->method('getMentions');
    $element = $this->element($value, $format);

    $this->assertSame($element, $this->hooks->attachMentionNames($element, (new FormState())->setUserInput([])));
  }

  /**
   * An element is left unchanged when the mentions filter does not apply.
   *
   * @covers ::attachMentionNames
   */
  public function testFilterNotApplied(): void {
    $this->mockEditor('ckeditor5', TRUE, FALSE);
    $this->filter->expects($this->never())->method('getMentions');
    $element = $this->element('[~2]');

    $this->assertSame($element, $this->hooks->attachMentionNames($element, (new FormState())->setUserInput([])));
  }

  /**
   * Each resolved token maps to the non-empty display name of its person.
   *
   * @covers ::attachMentionNames
   */
  public function testMapsTokensToNames(): void {
    $this->mockEditor('ckeditor5', TRUE);

    $jane = $this->mockUser('<em>Jane</em> Doe', 'user:5');
    $profile = $this->createMock(ProfileInterface::class);
    $profile->method('getOwner')->willReturn($jane);
    $profile->method('getCacheTags')->willReturn(['profile:2']);
    $profile->method('getCacheContexts')->willReturn([]);
    $profile->method('getCacheMaxAge')->willReturn(Cache::PERMANENT);
    $orphan = $this->createMock(ProfileInterface::class);
    $orphan->method('getOwner')->willReturn(NULL);
    $john = $this->mockUser('John Smith', 'user:6');
    $nameless = $this->mockUser('<3 Anna', 'user:7');

    $this->storages['profile']->method('load')->willReturnMap([
      ['2', $profile],
      ['3', NULL],
      ['4', $orphan],
    ]);
    $this->storages['user']->method('load')->willReturnMap([['6', $john], ['7', $nameless]]);

    $this->filter->expects($this->once())
      ->method('getMentions')
      ->with('[~2] [~3] [~4] [~john] [~anna]')
      ->willReturn([
        '[~2]' => ['target' => ['entity_type' => 'profile', 'entity_id' => '2']],
        '[~3]' => ['target' => ['entity_type' => 'profile', 'entity_id' => '3']],
        '[~4]' => ['target' => ['entity_type' => 'profile', 'entity_id' => '4']],
        '[~john]' => ['target' => ['entity_type' => 'user', 'entity_id' => '6']],
        '[~anna]' => ['target' => ['entity_type' => 'user', 'entity_id' => '7']],
      ]);

    $format = $this->createMock(FilterFormatInterface::class);
    $format->method('id')->willReturn('mentions');
    $element = $this->element('[~2] [~3]', $format);
    $form_state = (new FormState())->setUserInput(['body' => [0 => ['value' => '[~4] [~john] [~anna]']]]);

    $element = $this->hooks->attachMentionNames($element, $form_state);

    $this->assertSame(
      ['[~2]' => 'Jane Doe', '[~john]' => 'John Smith'],
      $element['#attached']['drupalSettings']['socialMentions']['names'],
    );
    $this->assertEqualsCanonicalizing([
      'config:editor.editor.mentions',
      'config:filter.format.mentions',
      'profile:2',
      'user:5',
      'user:6',
      'user:7',
    ], $element['#cache']['tags']);
  }

  /**
   * Submitted input that is not a string is ignored.
   *
   * @covers ::attachMentionNames
   */
  public function testIgnoresNonStringInput(): void {
    $this->mockEditor('ckeditor5', TRUE);
    $this->filter->expects($this->once())->method('getMentions')->with('[~2]')->willReturn([]);
    $form_state = (new FormState())->setUserInput(['body' => [0 => ['value' => ['[~9]']]]]);

    $element = $this->hooks->attachMentionNames($this->element('[~2]'), $form_state);

    $this->assertSame([], $element['#attached']['drupalSettings']['socialMentions']['names']);
  }

  /**
   * An element without a default value reads the submitted input alone.
   *
   * @covers ::attachMentionNames
   */
  public function testReadsInputWithoutDefaultValue(): void {
    $this->mockEditor('ckeditor5', TRUE);
    $this->filter->expects($this->once())->method('getMentions')->with('[~9]')->willReturn([]);
    $element = $this->element('');
    unset($element['value']['#default_value']);
    $form_state = (new FormState())->setUserInput(['body' => [0 => ['value' => '[~9]']]]);

    $element = $this->hooks->attachMentionNames($element, $form_state);

    $this->assertSame([], $element['#attached']['drupalSettings']['socialMentions']['names']);
  }

  /**
   * Builds a text format element of the body field.
   *
   * @param string $value
   *   The stored value.
   * @param string|\Drupal\filter\FilterFormatInterface|null $format
   *   The format.
   *
   * @return array
   *   The element.
   */
  protected function element(string $value, string|FilterFormatInterface|null $format = 'mentions'): array {
    return [
      '#type' => 'text_format',
      '#parents' => ['body', 0],
      '#format' => $format,
      'value' => ['#default_value' => $value],
    ];
  }

  /**
   * Mocks the editor of the "mentions" format.
   *
   * @param string|null $editor_plugin
   *   The editor plugin ID, or NULL for a format without an editor.
   * @param bool $enabled
   *   Whether the Mentions plugin is enabled on the editor.
   * @param bool $applies
   *   Whether the mentions filter of the format applies.
   */
  protected function mockEditor(?string $editor_plugin, bool $enabled, bool $applies = TRUE): void {
    if ($editor_plugin === NULL) {
      $this->storages['editor']->method('load')->with('mentions')->willReturn(NULL);
      return;
    }

    $this->filter->method('shouldApplyFilter')->willReturn($applies);
    $format = $this->createMock(FilterFormatInterface::class);
    $format->method('filters')->with('filter_mentions')->willReturn($this->filter);
    $format->method('getCacheTags')->willReturn(['config:filter.format.mentions']);
    $format->method('getCacheContexts')->willReturn([]);
    $format->method('getCacheMaxAge')->willReturn(Cache::PERMANENT);
    $editor = $this->createMock(EditorInterface::class);
    $editor->method('getEditor')->willReturn($editor_plugin);
    $editor->method('getFilterFormat')->willReturn($format);
    $editor->method('getCacheTags')->willReturn(['config:editor.editor.mentions']);
    $editor->method('getCacheContexts')->willReturn([]);
    $editor->method('getCacheMaxAge')->willReturn(Cache::PERMANENT);
    $this->storages['editor']->method('load')->with('mentions')->willReturn($editor);

    $this->pluginManager->method('getEnabledDefinitions')
      ->with($editor)
      ->willReturn($enabled ? ['social_mentions_mention' => []] : ['ckeditor5_bold' => []]);
  }

  /**
   * Mocks a user account.
   *
   * @param string $display_name
   *   The display name.
   * @param string $cache_tag
   *   The cache tag of the user.
   *
   * @return \Drupal\user\UserInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The user.
   */
  protected function mockUser(string $display_name, string $cache_tag): UserInterface {
    $user = $this->createMock(UserInterface::class);
    $user->method('getDisplayName')->willReturn($display_name);
    $user->method('getCacheTags')->willReturn([$cache_tag]);
    $user->method('getCacheContexts')->willReturn([]);
    $user->method('getCacheMaxAge')->willReturn(Cache::PERMANENT);
    return $user;
  }

}
