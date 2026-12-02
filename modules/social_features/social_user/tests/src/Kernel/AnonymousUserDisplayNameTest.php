<?php

declare(strict_types=1);

namespace Drupal\Tests\social_user\Kernel;

use Drupal\Core\Entity\Element\EntityAutocomplete;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;

/**
 * Tests the display name of the anonymous user.
 *
 * Content of a deleted account is reassigned to the anonymous user. Its
 * "Authored by" field must hold a value the autocomplete can parse, otherwise
 * the content can't be saved anymore.
 *
 * @group social_user
 */
class AnonymousUserDisplayNameTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'social_user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installConfig(['user']);
    $this->installSchema('user', ['users_data']);
    User::create(['uid' => 0, 'name' => '', 'status' => 0])->save();
  }

  /**
   * The anonymous user keeps the name from the user settings.
   */
  public function testAnonymousUserHasDisplayName(): void {
    // Not core's default, to prove the name comes from the configuration.
    $this->config('user.settings')->set('anonymous', 'Nameless visitor')->save();
    $anonymous = User::load(0);
    $this->assertInstanceOf(User::class, $anonymous);

    $this->assertSame('Nameless visitor', $anonymous->getDisplayName());

    $label = EntityAutocomplete::getEntityLabels([$anonymous]);
    $this->assertSame('0', EntityAutocomplete::extractEntityIdFromAutocompleteInput($label));
  }

}
