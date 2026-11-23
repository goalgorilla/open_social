<?php

declare(strict_types=1);

namespace Drupal\Tests\social_mentions\Kernel;

use Drupal\Core\Render\RenderContext;
use Drupal\KernelTests\KernelTestBase;
use Drupal\social_mentions\Controller\AutocompleteController;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\Entity\User;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the people returned by the mention suggestions endpoint.
 *
 * The `html_item` key is HTML; `value` and `username` are plain text.
 *
 * @group social_mentions
 */
class AutocompleteControllerTest extends KernelTestBase {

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
    // Views are not needed here, so the modules providing them are not enabled
    // and their schema cannot be validated.
    'views.view.newest_users',
    'views.view.user_information',
    // config_modify tracks applied modifications in its own config object which
    // does not ship a schema definition.
    'config_modify.applied',
    // The schema of mentions.settings does not declare suggestions_format.
    'mentions.settings',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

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

    // Rendering the profile needs a theme and the user routes.
    $this->container->get('theme_installer')->install(['stark']);
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->container->get('router.builder')->rebuild();

    // Makes a non-anonymous current user own uid 1. Its random name cannot
    // contain `<` or `'`, so the search terms below cannot match it.
    $this->setUpCurrentUser();

    $this->config('mentions.settings')->set('suggestions_amount', 10)->save();
  }

  /**
   * A term matching nobody returns an empty list.
   */
  public function testNoMatch(): void {
    $this->createAccount('ada', FALSE);

    $this->assertSame([], $this->suggest('nobody', SOCIAL_PROFILE_SUGGESTIONS_ALL));
  }

  /**
   * Without a profile, the name is escaped once in html_item only.
   */
  public function testAccountWithoutProfileEscapesNameInHtmlItem(): void {
    $markup_name = $this->createAccount('<em>ada</em>', FALSE);
    $apostrophe_name = $this->createAccount("o'brien", FALSE);

    $this->assertSame([
      [
        'uid' => $markup_name->id(),
        'username' => '<em>ada</em>',
        'value' => '<em>ada</em>',
        'html_item' => '<div>&lt;em&gt;ada&lt;/em&gt;</div>',
        'profile_id' => '',
      ],
    ], $this->suggest('<em>ada', SOCIAL_PROFILE_SUGGESTIONS_ALL));

    $this->assertSame([
      [
        'uid' => $apostrophe_name->id(),
        'username' => "o'brien",
        'value' => "o'brien",
        'html_item' => '<div>o&#039;brien</div>',
        'profile_id' => '',
      ],
    ], $this->suggest("o'brien", SOCIAL_PROFILE_SUGGESTIONS_ALL));
  }

  /**
   * The "Only username" format ignores the profile and escapes the name.
   */
  public function testUsernameFormatEscapesNameInHtmlItem(): void {
    $account = $this->createAccount('<em>grace</em>', TRUE);

    $this->assertSame([
      [
        'uid' => $account->id(),
        'username' => '<em>grace</em>',
        'value' => '<em>grace</em>',
        'html_item' => '<div>&lt;em&gt;grace&lt;/em&gt;</div>',
        'profile_id' => '',
      ],
    ], $this->suggest('<em>grace', SOCIAL_PROFILE_SUGGESTIONS_USERNAME));
  }

  /**
   * With a profile, html_item is the rendered profile and value has no tags.
   */
  public function testProfileIsRenderedAsHtmlItem(): void {
    $account = $this->createAccount('<em>grace</em>', TRUE);
    $profile = $this->container->get('entity_type.manager')->getStorage('profile')->loadByUser($account, 'profile');
    $this->assertNotNull($profile);

    $items = $this->suggest('<em>grace', SOCIAL_PROFILE_SUGGESTIONS_ALL);

    $this->assertCount(1, $items);
    $this->assertSame(['uid', 'username', 'value', 'html_item', 'profile_id'], array_keys($items[0]));
    $this->assertSame($account->id(), $items[0]['uid']);
    $this->assertSame('<em>grace</em>', $items[0]['username']);
    $this->assertSame('grace', $items[0]['value']);
    $this->assertSame($profile->id(), $items[0]['profile_id']);
    $this->assertStringContainsString('class="mention__name"', $items[0]['html_item']);
    $this->assertStringContainsString('&lt;em&gt;grace&lt;/em&gt;', $items[0]['html_item']);
    $this->assertStringNotContainsString('<em>', $items[0]['html_item']);
  }

  /**
   * Saves an active account, with or without its profile.
   *
   * The user form rejects some of the names used here, so the account is saved
   * directly.
   *
   * @param string $name
   *   The account name.
   * @param bool $with_profile
   *   Whether the account keeps its profile.
   *
   * @return \Drupal\user\Entity\User
   *   The saved account.
   */
  private function createAccount(string $name, bool $with_profile): User {
    $account = User::create(['name' => $name, 'status' => 1]);
    $account->save();
    if (!$with_profile) {
      $storage = $this->container->get('entity_type.manager')->getStorage('profile');
      $storage->delete($storage->loadByProperties(['uid' => $account->id()]));
    }

    return $account;
  }

  /**
   * Calls the endpoint the way a request does and decodes the response.
   *
   * @param string $term
   *   The search term.
   * @param string $format
   *   The suggestions format.
   *
   * @return array
   *   The decoded suggestions.
   */
  private function suggest(string $term, string $format): array {
    $this->config('mentions.settings')->set('suggestions_format', $format)->save();
    $controller = AutocompleteController::create($this->container);
    $response = $this->container->get('renderer')->executeInRenderContext(
      new RenderContext(),
      fn () => $controller->suggestions(Request::create('/mentions-autocomplete', 'GET', ['term' => $term])),
    );

    return json_decode((string) $response->getContent(), TRUE);
  }

}
