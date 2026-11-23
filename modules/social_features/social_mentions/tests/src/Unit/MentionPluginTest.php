<?php

declare(strict_types=1);

namespace Drupal\Tests\social_mentions\Unit;

use Drupal\ckeditor5\Plugin\CKEditor5PluginDefinition;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormState;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\editor\EditorInterface;
use Drupal\social_mentions\Plugin\CKEditor5Plugin\Mention;
use Drupal\social_mentions\SocialMentionsHelperInterface;
use Drupal\Tests\UnitTestCase;

/**
 * Tests the CKEditor 5 Mentions plugin.
 *
 * @coversDefaultClass \Drupal\social_mentions\Plugin\CKEditor5Plugin\Mention
 * @group social_mentions
 */
class MentionPluginTest extends UnitTestCase {

  /**
   * The mocked Social mentions helper.
   *
   * @var \Drupal\social_mentions\SocialMentionsHelperInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  protected SocialMentionsHelperInterface $helper;

  /**
   * The mocked config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $url_generator = $this->createMock(UrlGeneratorInterface::class);
    $url_generator->method('generateFromRoute')
      ->with('social_mentions.autocomplete', [], $this->anything(), FALSE)
      ->willReturn('/mentions-autocomplete');

    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    $container->set('url_generator', $url_generator);
    \Drupal::setContainer($container);

    $this->helper = $this->createMock(SocialMentionsHelperInterface::class);
    $this->configFactory = $this->createMock(ConfigFactoryInterface::class);
  }

  /**
   * Creates the plugin with the given configuration.
   *
   * @param array $configuration
   *   The plugin configuration.
   *
   * @return \Drupal\social_mentions\Plugin\CKEditor5Plugin\Mention
   *   The plugin.
   */
  protected function createPlugin(array $configuration): Mention {
    return new Mention(
      $configuration,
      'social_mentions_mention',
      new CKEditor5PluginDefinition(['id' => 'social_mentions_mention', 'provider' => 'social_mentions']),
      $this->helper,
      $this->configFactory,
    );
  }

  /**
   * The plugin is off unless configured otherwise.
   *
   * @covers ::defaultConfiguration
   */
  public function testDefaultConfiguration(): void {
    $plugin = $this->createPlugin([]);

    $this->assertSame(['enabled' => FALSE], $plugin->defaultConfiguration());
    $this->assertSame(['enabled' => FALSE], $plugin->getConfiguration());
  }

  /**
   * The checkbox reflects the stored value.
   *
   * @covers ::buildConfigurationForm
   * @testWith [true]
   *           [false]
   */
  public function testBuildConfigurationForm(bool $enabled): void {
    $form = $this->createPlugin(['enabled' => $enabled])->buildConfigurationForm([], new FormState());

    $this->assertSame('checkbox', $form['enabled']['#type']);
    $this->assertSame('Enable mentions', (string) $form['enabled']['#title']);
    $this->assertSame($enabled, $form['enabled']['#default_value']);
  }

  /**
   * The submitted value is cast to a boolean, then stored.
   *
   * @covers ::validateConfigurationForm
   * @covers ::submitConfigurationForm
   * @testWith [1, true]
   *           [0, false]
   */
  public function testValidateAndSubmit(int $submitted, bool $expected): void {
    $plugin = $this->createPlugin([]);
    $form = [];
    $form_state = (new FormState())->setValue('enabled', $submitted);

    $plugin->validateConfigurationForm($form, $form_state);
    $this->assertSame($expected, $form_state->getValue('enabled'));

    $plugin->submitConfigurationForm($form, $form_state);
    $this->assertSame(['enabled' => $expected], $plugin->getConfiguration());
  }

  /**
   * The editor receives the endpoint, the token parts and the format.
   *
   * @covers ::getDynamicPluginConfig
   * @testWith ["username", "@", ""]
   *           ["full_name", "[~", "]"]
   */
  public function testGetDynamicPluginConfig(string $format, string $prefix, string $suffix): void {
    $this->helper->method('getMentionsPrefixSuffix')->willReturn(['prefix' => $prefix, 'suffix' => $suffix]);
    $this->configFactory->method('get')
      ->with('mentions.settings')
      ->willReturn($this->getConfigFactoryStub(['mentions.settings' => ['suggestions_format' => $format]])->get('mentions.settings'));

    $config = $this->createPlugin([])->getDynamicPluginConfig(['ignored' => TRUE], $this->createMock(EditorInterface::class));

    $this->assertSame([
      'socialMention' => [
        'url' => '/mentions-autocomplete',
        'prefix' => $prefix,
        'suffix' => $suffix,
        'suggestionsFormat' => $format,
      ],
    ], $config);
  }

}
