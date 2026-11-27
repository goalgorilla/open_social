<?php

declare(strict_types=1);

namespace Drupal\Tests\social_event\Unit\Hooks;

use Drupal\Core\Form\FormStateInterface;
use Drupal\social_event\Hooks\EventOnline;
use Drupal\Tests\UnitTestCase;

/**
 * Tests the online event form adjustments.
 *
 * @coversDefaultClass \Drupal\social_event\Hooks\EventOnline
 * @group social_event
 */
class EventOnlineTest extends UnitTestCase {

  /**
   * The scheduler refresh never moves focus to the field being typed in.
   *
   * Refocusing a native date or time input puts its cursor back on the first
   * part, so the next typed characters overwrite what was already typed.
   *
   * @covers ::meetingApiEntityScheduler
   */
  public function testDateRefreshDoesNotRefocusTheFieldBeingTypedIn(): void {
    $form = [
      'field_event_date' => ['widget' => [0 => ['value' => []]]],
      'field_event_date_end' => ['widget' => [0 => ['value' => []]]],
      'field_event_meeting' => ['widget' => ['meeting_form' => []]],
    ];

    $hooks = (new \ReflectionClass(EventOnline::class))->newInstanceWithoutConstructor();
    $hooks->meetingApiEntityScheduler($form, $this->createMock(FormStateInterface::class));

    foreach (['field_event_date', 'field_event_date_end'] as $field_name) {
      $ajax = $form[$field_name]['widget'][0]['value']['#ajax'];
      $this->assertSame('blur', $ajax['event']);
      $this->assertFalse($ajax['refocus-blur'], "$field_name refocuses after the scheduler refresh.");
      $this->assertTrue($ajax['disable-refocus'], "$field_name refocuses after the scheduler refresh.");
    }
  }

  /**
   * The date inputs stay usable while the scheduler refreshes.
   *
   * @covers ::meetingApiEntityScheduler
   */
  public function testDateInputsStayEnabledDuringTheRefresh(): void {
    $form = [
      'field_event_date' => ['widget' => [0 => ['value' => []]]],
      'field_event_date_end' => ['widget' => [0 => ['value' => []]]],
      'field_event_meeting' => ['widget' => ['meeting_form' => []]],
    ];

    $hooks = (new \ReflectionClass(EventOnline::class))->newInstanceWithoutConstructor();
    $hooks->meetingApiEntityScheduler($form, $this->createMock(FormStateInterface::class));

    $this->assertContains('social_event/event_dates_ajax', $form['#attached']['library']);
    foreach (['field_event_date', 'field_event_date_end'] as $field_name) {
      $this->assertSame('true', $form[$field_name]['widget'][0]['value']['#attributes']['data-ajax-keep-enabled']);
    }
  }

}
