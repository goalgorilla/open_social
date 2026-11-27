<?php

declare(strict_types=1);

namespace Drupal\Tests\social_event\Kernel;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Form\FormState;
use Drupal\Tests\node\Traits\NodeCreationTrait;

/**
 * Tests how typed event start and end dates are accepted and validated.
 *
 * @group social_event
 */
class EventDateInputTest extends SocialEventGraphQLKernelTestBase {

  use NodeCreationTrait;

  /**
   * The event time inputs do not ask for seconds.
   */
  public function testEventTimeDoesNotRequireSeconds(): void {
    $event = $this->createNode(['type' => 'event']);

    foreach (['field_event_date', 'field_event_date_end'] as $field_name) {
      $element = ['value' => ['#type' => 'datetime', '#date_increment' => 1]];
      social_event_field_widget_single_element_form_alter($element, new FormState(), [
        'items' => $event->get($field_name),
      ]);

      $this->assertSame(60, $element['value']['#date_increment'], "$field_name asks for seconds.");
    }
  }

  /**
   * A date without a time says the time is missing.
   */
  public function testDateWithoutTimeSaysTheTimeIsMissing(): void {
    $errors = $this->validateStartDate(['date' => '2026-10-30', 'time' => '']);

    $this->assertCount(1, $errors);
    $this->assertSame(
      'The Start time is missing or incomplete. Enter the hours, minutes and, if your clock uses it, AM or PM.',
      strip_tags((string) reset($errors)),
    );
  }

  /**
   * A time without a date says the date is missing.
   */
  public function testTimeWithoutDateSaysTheDateIsMissing(): void {
    $errors = $this->validateStartDate(['date' => '', 'time' => '10:00:00']);

    $this->assertCount(1, $errors);
    $this->assertSame(
      'The Start date is missing or incomplete. Enter the day, month and year.',
      strip_tags((string) reset($errors)),
    );
  }

  /**
   * A complete date and time passes without errors.
   */
  public function testCompleteDateAndTimeIsAccepted(): void {
    $this->assertSame([], $this->validateStartDate([
      'date' => '2026-10-30',
      'time' => '10:00:00',
      'object' => new DrupalDateTime('2026-10-30 10:00:00'),
    ]));
  }

  /**
   * An all-day event needs no time.
   */
  public function testAllDayEventNeedsNoTime(): void {
    $this->assertSame([], $this->validateStartDate(['date' => '2026-10-30', 'time' => ''], TRUE));
  }

  /**
   * Runs the event date validation on the start date element.
   *
   * @param array{date: string, time: string, object?: ?\Drupal\Core\Datetime\DrupalDateTime} $input
   *   The submitted date and time.
   * @param bool $all_day
   *   Whether the event is an all-day event.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup|string>
   *   The form errors, keyed by element name.
   */
  private function validateStartDate(array $input, bool $all_day = FALSE): array {
    $complete_form = [
      'field_event_date' => [
        'widget' => [
          0 => [
            '#title' => 'Start',
            'value' => [
              '#type' => 'datetime',
              '#name' => 'field_event_date[0][value]',
              '#parents' => ['field_event_date', 0, 'value'],
              '#array_parents' => ['field_event_date', 'widget', 0, 'value'],
              '#required' => TRUE,
            ],
          ],
        ],
      ],
    ];

    $form_state = new FormState();
    $form_state->setValues([
      'field_event_date' => [0 => ['value' => $input + ['object' => NULL]]],
      'field_event_all_day' => ['value' => (int) $all_day],
    ]);

    $element = $complete_form['field_event_date']['widget'][0]['value'];
    social_event_date_validate($element, $form_state, $complete_form);

    return $form_state->getErrors();
  }

}
