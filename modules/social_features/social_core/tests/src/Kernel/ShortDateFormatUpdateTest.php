<?php

namespace Drupal\Tests\social_core\Kernel;

use Drupal\Core\Datetime\Entity\DateFormat;
use Drupal\KernelTests\KernelTestBase;

/**
 * Tests that social_core_update_130030() only replaces Drupal 11's default.
 *
 * @group social_core
 */
class ShortDateFormatUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    require_once $this->container->get('extension.list.module')->getPath('social_core') . '/social_core.install';
  }

  /**
   * Tests the update with core's default and a customised pattern.
   *
   * @dataProvider patternProvider
   */
  public function testUpdate(string $pattern, string $expected): void {
    $short = DateFormat::load('short');
    $this->assertInstanceOf(DateFormat::class, $short);
    $short->setPattern($pattern)->save();

    social_core_update_130030();

    $this->assertSame($expected, DateFormat::load('short')?->getPattern());
  }

  /**
   * Provides the stored pattern and the pattern expected after the update.
   */
  public static function patternProvider(): array {
    return [
      "Drupal 10's default" => ['m/d/Y - H:i', 'm/d/Y - H:i'],
      "Drupal 11's default" => ['j M Y - H:i', 'm/d/Y - H:i'],
      'customised' => ['Y-m-d H:i', 'Y-m-d H:i'],
    ];
  }

}
