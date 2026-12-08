<?php

declare(strict_types=1);

namespace Drupal\Tests\social_mentions\Kernel;

use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\KernelTests\KernelTestBase;
use Drupal\profile\Entity\ProfileInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\Entity\User;

/**
 * Tests the [social_mentions:user_name] token shown in profile mentions.
 *
 * @group social_mentions
 */
class UserNameTokenTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'profile',
    'entity',
    'flexible_permissions',
    'group',
    'file',
    'image',
    'address',
    'telephone',
    'taxonomy',
    'field_group',
    'crop',
    'image_widget_crop',
    'hux',
    'paragraphs',
    'entity_reference_revisions',
    'field',
    'text',
    'options',
    'filter',
    'editor',
    'ckeditor5',
    'smart_trim',
    'token',
    'social_profile',
    'config_update',
    'update_helper',
    'config_modify',
    'mentions',
    'social_mentions',
  ];

  /**
   * {@inheritdoc}
   */
  protected static $configSchemaCheckerExclusions = [
    'views.view.newest_users',
    'views.view.user_information',
    'config_modify.applied',
    'mentions.settings',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Installing the theme below rebuilds the module list, which only finds
    // modules inside the active install profile's directory, such as this one.
    $this->setInstallProfile('social');

    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('profile');
    $this->installEntitySchema('profile_type');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('mentions');
    $this->installSchema('file', ['file_usage']);
    // config_modify must come first: its config installer reads
    // config_modify.applied while installing any other module's config.
    $this->installConfig(['config_modify', 'system', 'filter', 'social_profile']);

    // The preview only applies on the default theme, with the user routes.
    $this->container->get('theme_installer')->install(['stark']);
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->container->get('router.builder')->rebuild();

    $this->config('mentions.settings')
      ->set('suggestions_format', SOCIAL_PROFILE_SUGGESTIONS_ALL)
      ->save();
  }

  /**
   * A viewer who can see the profile gets the hover preview on the name.
   */
  public function testNameOpensPreviewWhenProfileIsVisible(): void {
    $this->setUpCurrentUser([], ['view any profile profile']);
    $profile = $this->createProfileOf('<em>grace</em>');

    [$name, $metadata] = $this->replace($profile);

    $pid = $profile->id();
    $this->assertSame(
      '<span class="preview-popup-link--text" data-preview-url="profile/' . $pid . '/preview" data-preview-id="' . $pid . '">&lt;em&gt;grace&lt;/em&gt;</span>',
      $name,
    );
    $this->assertContains('social_core/preview-el', $metadata->getAttachments()['library']);
    $this->assertContains('user.permissions', $metadata->getCacheContexts());
  }

  /**
   * A viewer who cannot see the profile gets the escaped name only.
   */
  public function testNameStaysTextWhenProfileIsHidden(): void {
    $profile = $this->createProfileOf('<em>grace</em>');
    $this->setCurrentUser(User::getAnonymousUser());

    [$name, $metadata] = $this->replace($profile);

    $this->assertSame('&lt;em&gt;grace&lt;/em&gt;', $name);
    $this->assertArrayNotHasKey('library', $metadata->getAttachments());
    $this->assertContains('user.permissions', $metadata->getCacheContexts());
  }

  /**
   * Saves an active account and returns its profile.
   *
   * @param string $name
   *   The account name, which is also its display name here.
   *
   * @return \Drupal\profile\Entity\ProfileInterface
   *   The profile created with the account.
   */
  private function createProfileOf(string $name): ProfileInterface {
    $account = User::create(['name' => $name, 'status' => 1]);
    $account->save();
    $profile = $this->container->get('entity_type.manager')->getStorage('profile')->loadByUser($account, 'profile');
    $this->assertNotNull($profile);

    return $profile;
  }

  /**
   * Replaces the token for a profile.
   *
   * @param \Drupal\profile\Entity\ProfileInterface $profile
   *   The mentioned profile.
   *
   * @return array
   *   The replaced text and the collected bubbleable metadata.
   */
  private function replace(ProfileInterface $profile): array {
    $metadata = new BubbleableMetadata();
    $text = $this->container->get('renderer')->executeInRenderContext(
      new RenderContext(),
      fn () => $this->container->get('token')->replace('[social_mentions:user_name]', ['profile' => $profile], [], $metadata),
    );

    return [$text, $metadata];
  }

}
