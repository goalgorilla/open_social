<?php

declare(strict_types=1);

namespace Drupal\Tests\social_profile\Unit\Service;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\profile\Entity\ProfileInterface;
use Drupal\social_profile\Service\SocialProfilePreviewHelper;
use Drupal\Tests\UnitTestCase;

/**
 * Tests the attributes the profile preview helper adds.
 *
 * @coversDefaultClass \Drupal\social_profile\Service\SocialProfilePreviewHelper
 * @group social_profile
 */
class SocialProfilePreviewHelperTest extends UnitTestCase {

  /**
   * The attributes every decorated element receives, besides its class.
   */
  private const PREVIEW_ATTRIBUTES = [
    'data-preview-url' => 'profile/5/preview',
    'data-preview-id' => '5',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $url_generator = $this->createMock(UrlGeneratorInterface::class);
    $url_generator->method('getPathFromRoute')
      ->with('social_profile.preview', ['profile' => '5'])
      ->willReturn('profile/5/preview');
    $container = new ContainerBuilder();
    $container->set('url_generator', $url_generator);
    \Drupal::setContainer($container);
  }

  /**
   * A viewer without access to the profile gets nothing.
   *
   * @covers ::alter
   */
  public function testNoAccessLeavesVariablesUntouched(): void {
    [$helper, $profile] = $this->createHelper(FALSE, 'socialblue', FALSE);
    /** @var array $variables */
    $variables = ['attributes' => ['class' => ['author']]];

    $helper->alter($profile, $variables);

    $this->assertSame(['attributes' => ['class' => ['author']]], $variables);
  }

  /**
   * Another theme than the default one gets nothing.
   *
   * @covers ::alter
   */
  public function testOtherThemeLeavesVariablesUntouched(): void {
    [$helper, $profile] = $this->createHelper(TRUE, 'claro', FALSE);
    /** @var array $variables */
    $variables = ['attributes' => ['class' => ['author']]];

    $helper->alter($profile, $variables);

    $this->assertSame(['attributes' => ['class' => ['author']]], $variables);
  }

  /**
   * A text element keeps its own name: only the preview attributes are added.
   *
   * @covers ::alter
   */
  public function testTextElementGetsOnlyPreviewAttributes(): void {
    [$helper, $profile] = $this->createHelper(TRUE, 'socialblue', FALSE);
    /** @var array $variables */
    $variables = ['attributes' => ['class' => ['author']]];

    $helper->alter($profile, $variables);

    $this->assertSame([
      'attributes' => ['class' => ['author', 'preview-popup-link--text']] + self::PREVIEW_ATTRIBUTES,
      '#attached' => ['library' => ['social_core/preview-el']],
    ], $variables);
  }

  /**
   * An empty loading attribute is not an image: the text class is added.
   *
   * @covers ::alter
   */
  public function testFalsyLoadingGetsTextClass(): void {
    [$helper, $profile] = $this->createHelper(TRUE, 'socialblue', FALSE);
    /** @var array $variables */
    $variables = ['attributes' => ['loading' => '']];

    $helper->alter($profile, $variables);

    $this->assertSame([
      'attributes' => ['loading' => '', 'class' => ['preview-popup-link--text']] + self::PREVIEW_ATTRIBUTES,
      '#attached' => ['library' => ['social_core/preview-el']],
    ], $variables);
  }

  /**
   * An image given as an Attribute object stays an object and keeps its alt.
   *
   * @covers ::alter
   */
  public function testImageAttributeObjectIsKept(): void {
    [$helper, $profile] = $this->createHelper(TRUE, 'socialblue', TRUE);
    /** @var array $variables */
    $variables = ['attributes' => new Attribute(['alt' => 'Ada Lovelace', 'loading' => 'lazy'])];

    $helper->alter($profile, $variables);

    $this->assertInstanceOf(Attribute::class, $variables['attributes']);
    $this->assertSame(
      ['alt' => 'Ada Lovelace', 'loading' => 'lazy', 'class' => ['preview-popup-link--image']] + self::PREVIEW_ATTRIBUTES,
      $variables['attributes']->toArray(),
    );
    $this->assertSame(['social_core/preview-el', 'social_follow_user/counter'], $variables['#attached']['library']);
  }

  /**
   * A missing path is created and can be returned as an object.
   *
   * @covers ::alter
   */
  public function testMissingPathIsCreatedAsObject(): void {
    [$helper, $profile] = $this->createHelper(TRUE, 'socialblue', FALSE);
    /** @var array $variables */
    $variables = [];

    $helper->alter($profile, $variables, 'temp_attributes', TRUE);

    $this->assertInstanceOf(Attribute::class, $variables['temp_attributes']);
    $this->assertSame(
      ['class' => ['preview-popup-link--text']] + self::PREVIEW_ATTRIBUTES,
      $variables['temp_attributes']->toArray(),
    );
  }

  /**
   * A filled extra field moves the attributes onto a span around the base one.
   *
   * @covers ::alter
   */
  public function testFilledExtraFieldWrapsBaseField(): void {
    [$helper, $profile] = $this->createHelper(TRUE, 'socialblue', FALSE);
    /** @var array $variables */
    $variables = ['profile_name' => 'Ada Lovelace', 'profile_name_extra' => 'Acme'];

    $helper->alter($profile, $variables, 'attributes', TRUE, 'profile_name', 'profile_name_extra');

    $this->assertSame([
      'profile_name' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => 'Ada Lovelace',
        '#attributes' => ['class' => ['preview-popup-link--text']] + self::PREVIEW_ATTRIBUTES,
      ],
      'profile_name_extra' => 'Acme',
      '#attached' => ['library' => ['social_core/preview-el']],
    ], $variables);
  }

  /**
   * An empty extra field leaves the base field as it is.
   *
   * @covers ::alter
   */
  public function testEmptyExtraFieldDoesNotWrap(): void {
    [$helper, $profile] = $this->createHelper(TRUE, 'socialblue', FALSE);
    /** @var array $variables */
    $variables = ['profile_name' => 'Ada Lovelace', 'profile_name_extra' => ''];

    $helper->alter($profile, $variables, 'attributes', FALSE, 'profile_name', 'profile_name_extra');

    $this->assertSame([
      'profile_name' => 'Ada Lovelace',
      'profile_name_extra' => '',
      'attributes' => ['class' => ['preview-popup-link--text']] + self::PREVIEW_ATTRIBUTES,
      '#attached' => ['library' => ['social_core/preview-el']],
    ], $variables);
  }

  /**
   * Creates the helper and a profile with id 5.
   *
   * @param bool $access
   *   Whether the viewer may view the profile.
   * @param string $active_theme
   *   The active theme; the default theme is socialblue.
   * @param bool $follow_user
   *   Whether social_follow_user is enabled.
   *
   * @return array
   *   The helper and the profile.
   */
  private function createHelper(bool $access, string $active_theme, bool $follow_user): array {
    $theme = $this->createMock(ActiveTheme::class);
    $theme->method('getName')->willReturn($active_theme);
    $theme_manager = $this->createMock(ThemeManagerInterface::class);
    $theme_manager->method('getActiveTheme')->willReturn($theme);
    $module_handler = $this->createMock(ModuleHandlerInterface::class);
    $module_handler->method('moduleExists')->with('social_follow_user')->willReturn($follow_user);

    $profile = $this->createMock(ProfileInterface::class);
    $profile->method('access')->with('view')->willReturn($access);
    $profile_id = $this->createMock(FieldItemListInterface::class);
    $profile_id->method('__get')->with('value')->willReturn('5');
    $profile->method('get')->with('profile_id')->willReturn($profile_id);

    $helper = new SocialProfilePreviewHelper(
      $this->getConfigFactoryStub(['system.theme' => ['default' => 'socialblue']]),
      $theme_manager,
      $module_handler,
    );

    return [$helper, $profile];
  }

}
