<?php

declare(strict_types=1);

namespace Drupal\social_event\Hooks;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\Element;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\hux\Attribute\Alter;
use Drupal\hux\Attribute\Hook;
use Drupal\meeting_api\MeetingEntityInterface;
use Drupal\node\NodeInterface;
use Drupal\social_event\Entity\Node\Event;
use Drupal\social_event\Form\EventSettingsForm;
use Drupal\social_event\PluginForm\BigBlueButtonMeetingConfigurationForm;
use Drupal\social_event\PluginForm\ManualMeetingConfigurationForm;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\social_event\Service\EventOnline as EventOnlineService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides hooks related to node event online feature.
 */
final class EventOnline implements ContainerInjectionInterface {

  use StringTranslationTrait;
  use DependencySerializationTrait;

  /**
   * Construct the EventOnline object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\social_event\Service\EventOnline $eventOnlineService
   *   The event online service.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler service.
   * @param \Drupal\Core\Extension\ModuleInstallerInterface $moduleInstaller
   *   The module installer service.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EventOnlineService $eventOnlineService,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ModuleInstallerInterface $moduleInstaller,
    private readonly RouteMatchInterface $routeMatch,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new static(
      $container->get('config.factory'),
      $container->get(EventOnlineService::class),
      $container->get('module_handler'),
      $container->get('module_installer'),
      $container->get('current_route_match'),
    );
  }

  /**
   * Fix the path to the fullcalendar library for meeting_api_scheduler.
   *
   * @param array $libraries
   *   An array of libraries.
   * @param string $extension
   *   The extension name.
   *
   * @see hook_library_info_alter()
   */
  #[Alter('library_info')]
  public function fixFullCalendarJsPath(array &$libraries, string $extension): void {
    if ($extension === 'meeting_api_scheduler' && isset($libraries['fullcalendar']['js'])) {
      foreach ($libraries['fullcalendar']['js'] as $path => $options) {
        // Because the "meeting_api_scheduler" module expects the "fullcalendar"
        // library load by a specific repository rather than npm library,
        // the path to the main source file is broken.
        // Fix it by removing the "dist/" part of the path.
        unset($libraries['fullcalendar']['js'][$path]);
        $libraries['fullcalendar']['js'][str_replace('/dist/', '/', $path)] = $options;
      }
    }
  }

  /**
   * Enables the Meeting API Scheduler module when BigBlueButton is installed.
   *
   * Implements hook_modules_installed() to automatically install the
   * meeting_api_scheduler module when the meeting_api_bbb module is installed.
   * This ensures that scheduling functionality is available for BigBlueButton
   * meetings.
   *
   * @param array $modules
   *   An array of the names of the modules being installed.
   * @param bool $is_syncing
   *   TRUE if the installation is part of a configuration synchronization,
   *   FALSE otherwise.
   *
   * @throws \Drupal\Core\Extension\ExtensionNameLengthException
   * @throws \Drupal\Core\Extension\ExtensionNameReservedException
   * @throws \Drupal\Core\Extension\MissingDependencyException
   *
   * @see hook_modules_installed()
   */
  #[Hook('modules_installed')]
  public function enableSchedulerForBigBlueButton(array $modules, bool $is_syncing): void {
    if ($is_syncing) {
      return;
    }

    if (in_array('meeting_api_bbb', $modules)) {
      // Install "Meeting API Scheduler" module.
      $this->moduleInstaller->install([
        'meeting_api_scheduler',
        'meeting_api_bbb_recordings',
      ]);

      // Grant a verified user role with a permission to see the scheduler.
      user_role_grant_permissions('verified', ['view any meeting_api server schedule']);
    }
  }

  /**
   * Provides theme suggestions based on the event flag status and view mode.
   *
   * @param array $variables
   *   An associative array containing the variables for determining the
   *   appropriate theme suggestions.
   *   It includes keys such as 'theme_hook_original' and 'view_mode'.
   *
   * @return array
   *   An array of theme suggestions constructed from the 'theme_hook_original'
   *   combined with the 'view_mode'.
   *
   * @see hook_theme_suggestions_HOOK()
   */
  #[Hook('theme_suggestions_event_flag_online')]
  #[Hook('theme_suggestions_event_flag_enrolled')]
  public function themeSuggestions(array $variables): array {
    return [
      $variables['theme_hook_original'] . '__' . $variables['view_mode'],
    ];
  }

  /**
   * Exposes the scheduler extra field for meeting_api_meeting entity.
   *
   * @return array
   *   An array of extra field definitions.
   *
   * @see hook_entity_extra_field_info()
   */
  #[Hook('entity_extra_field_info')]
  public function entityExtraFieldInfo(): array {
    // Add a scheduler extra field for meeting_api_meeting entity.
    $extra['meeting_api_meeting']['big_blue_button']['form']['scheduler'] = [
      'label' => $this->t('Scheduler'),
      'description' => $this->t('Scheduler field for meeting management'),
      'weight' => 100,
    ];

    return $extra;
  }

  /**
   * Adds validation constraints to the Meeting entity type.
   *
   * @param array $entity_types
   *   An array of entity type definitions, keyed by entity type ID.
   *
   * @see hook_entity_type_alter()
   */
  #[Alter('entity_type')]
  public function addViolationsToMeetingEntity(array &$entity_types): void {
    if (isset($entity_types['meeting_api_meeting'])) {
      $entity_type = $entity_types['meeting_api_meeting'];
      assert($entity_type instanceof EntityTypeInterface);

      // Add validation constraint to a Meeting entity.
      $entity_types['meeting_api_meeting']->addConstraint('MeetingServerSettings');
    }
  }

  /**
   * Adds validation constraints to specific fields of meeting entities.
   *
   * @param array $fields
   *   An array of base fields for the entity.
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   The entity type definition.
   *
   * @see hook_entity_base_field_info_alter()
   */
  #[Alter('entity_base_field_info')]
  public function addViolationsToMeetingFields(array &$fields, EntityTypeInterface $entity_type): void {
    if ($entity_type->id() !== 'meeting_api_meeting') {
      return;
    }

    if (isset($fields['max_attendees'])) {
      $fields['max_attendees']->addConstraint('MeetingCapacity');
    }

    if (isset($fields['datetime'])) {
      $fields['datetime']->addConstraint('MeetingDateRange');
    }
  }

  /**
   * Alter the backend info definitions for the meeting API module.
   *
   *  We need to make the "URL" form element optional.
   *  In other words, users can create "Custom Link" meetings without
   *  a link and add it later.
   *
   * @param array $definitions
   *   An array of backend definitions for the meeting API.
   *
   * @see hook_meeting_api_backend_info_alter()
   */
  #[Alter('meeting_api_backend_info')]
  public function meetingApiBackendInfoAlter(array &$definitions): void {
    if (isset($definitions['manual'])) {
      $definitions['manual']['forms']['meeting'] = ManualMeetingConfigurationForm::class;
    }
    if (isset($definitions['bigbluebutton'])) {
      $definitions['bigbluebutton']['forms']['meeting'] = BigBlueButtonMeetingConfigurationForm::class;
    }
  }

  /**
   * Prevent users from adding a BBB meeting without backend configuration.
   *
   * @param array $form
   *   The form build.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state object.
   *
   * @see hook_form_FORM_ID_alter()
   */
  #[Alter('form_meeting_api_meeting_big_blue_button_add_form')]
  #[Alter('form_meeting_api_meeting_big_blue_button_edit_form')]
  public function alterBigBlueButtonForm(array &$form, FormStateInterface $form_state): void {
    $form_object = $form_state->getFormObject();
    assert($form_object instanceof EntityFormInterface);

    $meeting = $form_object->getEntity();
    if ($meeting->bundle() !== 'big_blue_button') {
      return;
    }

    // Change min and max attendees.
    if (isset($form['max_attendees']['widget'][0]['value'])) {
      $event_settings = $this->configFactory->get(EventSettingsForm::SETTINGS);
      $max = $event_settings->get('online_meeting.max_attendees') ?: EventOnlineService::MAX_CONCURRENT_BBB_ATTENDEES;
      $min = EventOnlineService::DEFAULT_MEETING_ATTENDEES;

      $form['max_attendees']['widget'][0]['value']['#max'] = $max;
      $form['max_attendees']['widget'][0]['value']['#min'] = $min;
      $form['max_attendees']['widget'][0]['value']['#description'] = $this->t('The maximum allowed number of attendees. Allowed value is from <em>@min</em> to <em>@max</em>.', [
        '@min' => $min,
        '@max' => $max,
      ]);
    }
  }

  /**
   * Enhance "Online" filter display on search page.
   *
   * @param array $form
   *   The form build.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state object.
   *
   * @see hook_form_FORM_ID_alter()
   */
  #[Alter('form_views_exposed_form')]
  public function searchExposedFiltersAlter(array &$form, FormStateInterface $form_state): void {
    if ($form['#id'] !== 'views-exposed-form-search-content-page') {
      return;
    }

    /* @see social_search_alter_content_exposed_filter_block() */
    $form['field_event_meeting']['#group'] = 'settings';
    // Move the field to the top of the form element group.
    $form['field_event_meeting']['#weight'] = -100;
  }

  /**
   * Alters the event node form for specific adjustments for online feature.
   *
   * @param array $form
   *   The form build.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state object.
   *
   * @see hook_form_FORM_ID_alter()
   */
  #[Alter('form_node_event_form')]
  #[Alter('form_node_event_edit_form')]
  public function eventFormAlter(array &$form, FormStateInterface $form_state): void {
    // Only require Address if the Events map is enabled.
    if (!$this->isEventsMapEnabled()) {
      return;
    }

    if (!isset($form['field_event_address'], $form['field_event_meeting'])) {
      return;
    }

    $form['field_event_address']['#element_validate'][] = [static::class, 'validateAddress'];
    // Add after_build to set the required indicator on the Country field.
    $form['field_event_address']['#after_build'][] = [static::class, 'setCountryRequired'];
  }

  /**
   * After build callback to add required indicator to the Country field.
   *
   * @param array $element
   *   The address field element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The modified element.
   */
  public static function setCountryRequired(array $element, FormStateInterface $form_state): array {
    if (!isset($element['widget'][0]['address']['country_code']['country_code'])) {
      return $element;
    }

    $country_select = &$element['widget'][0]['address']['country_code']['country_code'];
    if (!isset($country_select['#title'])) {
      return $element;
    }

    // Check initial online state to set correct visibility.
    $user_input = $form_state->getUserInput();
    $is_online = $user_input['field_event_meeting']['meeting_form']['is_online'] ?? NULL;

    // For the initial form load, check if event is online.
    if ($is_online === NULL) {
      $form_object = $form_state->getFormObject();
      if ($form_object instanceof EntityFormInterface) {
        $event = $form_object->getEntity();
        $is_online = $event instanceof Event && $event->isOnline();
      }
    }

    // Add the required * marker. Visibility toggled by JS.
    $hidden = $is_online ? ' hidden' : '';
    $country_select['#title'] = Markup::create($country_select['#title'] . ' <span class="form-required country-required-marker' . $hidden . '">*</span>');
    $element['#attached']['library'][] = 'social_event/event_meeting_widget';

    return $element;
  }

  /**
   * Shows the event recording field only for past events.
   *
   * The recording field should only be visible when editing an event that
   * has already ended, as recordings are only available after the event.
   *
   * @param array $form
   *   The form build.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state object.
   *
   * @see hook_form_FORM_ID_alter()
   */
  #[Alter('form_node_event_form')]
  #[Alter('form_node_event_edit_form')]
  public function eventRecordingFormAlter(array &$form, FormStateInterface $form_state): void {
    if (!isset($form['field_event_recording'])) {
      return;
    }

    $form_object = $form_state->getFormObject();
    assert($form_object instanceof EntityFormInterface);

    $event = $form_object->getEntity();
    assert($event instanceof Event);

    // Show only for ended events.
    $form['field_event_recording']['#access'] = !$event->isNew() && $event->isEnded();
    // Prevent Socialblue from rendering the recording widget wrappers as cards.
    $form['field_event_recording']['widget']['#bootstrap_panel'] = FALSE;

    if (isset($form['field_event_recording']['widget'][0])) {
      // Also disable panel styling on the inner widget wrapper.
      $form['field_event_recording']['widget'][0]['#bootstrap_panel'] = FALSE;
    }

    // Override IEF button labels and remove card styling from the IEF fieldset.
    $form['field_event_recording']['widget']['#after_build'][] = [static::class, 'overrideRecordingFormActions'];

    // Render a description at the bottom of the Resources block.
    $form['field_event_recording']['description'] = [
      '#type' => 'container',
      '#weight' => 1000,
      '#attributes' => ['class' => ['field-event-recording__description', 'description']],
      'text' => [
        '#markup' => $this->t('This information is shared exclusively with event enrollees.'),
      ],
    ];
  }

  /**
   * Registers an entity builder for the video recording inline entity form.
   *
   * When a video recording media is created via the event form's IEF widget,
   * the name and link title fields may be left empty by the user. This hook
   * attaches an #entity_builders callback that fills in sensible defaults
   * ("Meeting recording" for name, "View video" for link title) before the
   * entity is saved.
   *
   * @param array $entity_form
   *   The inline entity form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @see hook_inline_entity_form_entity_form_alter()
   */
  #[Alter('inline_entity_form_entity_form')]
  public function addRecordingDefaults(array &$entity_form, FormStateInterface &$form_state): void {
    if (
      ($entity_form['#entity_type'] ?? '') !== 'media' ||
      ($entity_form['#bundle'] ?? '') !== 'video_recording_link'
    ) {
      return;
    }

    // Modify each link delta to match the UI design.
    if (isset($entity_form['field_media_links']['widget'])) {
      $widget = &$entity_form['field_media_links']['widget'];

      foreach (Element::children($widget) as $delta) {
        if (!is_int($delta)) {
          continue;
        }
        $link = &$widget[$delta];

        // Replace fieldset with container to skip social base styling.
        $link['#type'] = 'container';
        unset($link['#title'], $link['#description']);

        if (isset($link['uri'])) {
          $link['uri']['#title'] = $this->t('Link');
          unset($link['uri']['#description']);
        }
        if (isset($link['title'])) {
          $link['title']['#title'] = $this->t('Label');
        }

        unset($link);
      }

      unset($widget);
    }

    $entity_form['#entity_builders'][] = [static::class, 'applyRecordingDefaults'];

    // Override submit button labels.
    $entity_form['#after_build'][] = [static::class, 'overrideRecordingFormActions'];
  }

  /**
   * Entity builder callback that fills empty name and link title with defaults.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The media entity being built.
   * @param array $form
   *   The entity form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function applyRecordingDefaults(string $entity_type_id, ContentEntityInterface $entity, array &$form, FormStateInterface &$form_state): void {
    $parents = $form['#parents'];

    $name_parents = array_merge($parents, ['name', 0, 'value']);
    $name_value = (string) $form_state->getValue($name_parents);
    if (empty(trim($name_value))) {
      $entity->set('name', 'Event recording');
    }
  }

  /**
   * Overrides IEF action button labels for video recording media.
   *
   * @param array $element
   *   The inline entity form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The modified element.
   */
  public static function overrideRecordingFormActions(array $element, FormStateInterface $form_state): array {
    // "Add new media item" button on the event video recording field.
    if (isset($element['actions']['ief_add'])) {
      $element['actions']['ief_add']['#value'] = t('Add recording');
    }
    // "Create media item" button on the ief form.
    if (isset($element['actions']['ief_add_save'])) {
      $element['actions']['ief_add_save']['#value'] = t('Create');
    }
    // "Update media item" button on the ief form.
    if (isset($element['actions']['ief_edit_save'])) {
      $element['actions']['ief_edit_save']['#value'] = t('Update');
    }

    // Disable Bootstrap panel/card styling on the IEF fieldset wrapper.
    // The Bootstrap base theme converts fieldsets into panels by default
    // via the #bootstrap_panel property. Must be set here (during form
    // building) because theme suggestions run before preprocess.
    if (isset($element['form'])) {
      $element['form']['#bootstrap_panel'] = FALSE;
    }

    return $element;
  }

  /**
   * Specific for online events form adjustments.
   *
   * Alters the event form to add AJAX callbacks for refreshing the scheduler
   * upon changes in event dates or related meeting data.
   *
   * @param array $form
   *   A structured array representing the form. It is modified in-place by
   *   adding AJAX callbacks to specific form elements like event dates and
   *   meeting-related fields.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   An object that contains the current state of the form. Used for managing
   *   form processing and interactivity.
   */
  #[Alter('form_node_event_form')]
  #[Alter('form_node_event_edit_form')]
  public function meetingApiEntityScheduler(array &$form, FormStateInterface $form_state): void {
    // Add AJAX callback to form elements to refresh the scheduler.
    if (!isset($form['field_event_date'], $form['field_event_date_end'], $form['field_event_meeting'])) {
      return;
    }

    // Mark the form for the AJAX guard behavior that defers form submission
    // while a blur-triggered AJAX request is in flight. This prevents the
    // race condition where Drupal's AJAX system disables the triggering
    // element and the field value is lost on submit.
    // @see https://www.drupal.org/project/drupal/issues/1736308
    $form['#attributes']['data-ajax-guard'] = TRUE;
    $form['#attached']['library'][] = 'social_core/ajax-submit-guard';

    $dates_ajax = [
      'callback' => [static::class, 'refreshOnEventDatesChange'],
      'event' => 'blur',
      // Disable refocusing on blur to prevent form field value loss if
      // a user submits the form immediately.
      'disable-refocus' => TRUE,
      // The response arrives while the user is typing in the next field.
      // Refocusing that field puts the cursor of a native date or time input
      // back on its first part, so the next typed characters overwrite what
      // the user already typed.
      'refocus-blur' => FALSE,
    ];

    // Add ajax callback to update the scheduler on event dates changing.
    foreach (['field_event_date', 'field_event_date_end'] as $field_name) {
      $form[$field_name]['widget'][0]['value']['#ajax'] = $dates_ajax;
      // Keep the input usable while the scheduler refreshes, and refresh the
      // scheduler one request at a time.
      // @see social_event/assets/js/event-dates-ajax.js
      $form[$field_name]['widget'][0]['value']['#attributes']['data-scheduler-refresh'] = 'true';
    }
    $form['#attached']['library'][] = 'social_event/event_dates_ajax';

    $meeting_form =& $form['field_event_meeting']['widget']['meeting_form'];
    foreach (Element::children($meeting_form) as $name) {
      if (isset($meeting_form[$name]['entity_form']['max_attendees'])) {
        // Add ajax callback to update the scheduler on attendees changing.
        $attendees =& $meeting_form[$name]['entity_form']['max_attendees']['widget'][0]['value'];
        $attendees['#ajax'] = $dates_ajax;
        $attendees['#attributes']['data-scheduler-refresh'] = 'true';
        unset($attendees);
      }
    }
  }

  /**
   * AJAX callback to refresh the scheduler when event dates change.
   *
   * @param array $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state object.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The AJAX response with commands to update the scheduler.
   */
  public static function refreshOnEventDatesChange(array &$form, FormStateInterface $form_state): AjaxResponse {
    $response = new AjaxResponse();

    // Check if the meeting form exists.
    if (!isset($form['field_event_meeting']['widget']['meeting_form'])) {
      return $response;
    }

    $meeting_form = &$form['field_event_meeting']['widget']['meeting_form'];

    // Get the selected meeting type.
    $selected_bundle = $form_state->getValue(['field_event_meeting', 'meeting_type']);

    // Check if a scheduler exists for the selected bundle.
    if ($selected_bundle && isset($meeting_form[$selected_bundle]['entity_form']['scheduler'])) {
      $scheduler_element = $meeting_form[$selected_bundle]['entity_form']['scheduler'];

      // Add a replace command to update the scheduler.
      $response->addCommand(new ReplaceCommand(
        '#meeting-scheduler-wrapper',
        $scheduler_element
      ));
    }

    return $response;
  }

  /**
   * Converts specific backend settings to their proper data types.
   *
   * This is a workaround for a bug in the BigBlueButton meetings.
   * It converts the scalar values of the backend settings to boolean values.
   *
   * @param \Drupal\meeting_api\MeetingEntityInterface $meeting
   *   The meeting entity.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   *
   * @see \Drupal\meeting_api_bbb\PluginForm\BigBlueButtonMeetingConfigurationForm::submitConfigurationForm()
   * @see hook_ENTITY_TYPE_presave()
   */
  #[Hook('meeting_api_meeting_presave')]
  public function convertBackendSettingsToProperTypes(MeetingEntityInterface $meeting): void {
    $server_backend_id = $this->eventOnlineService->getMeetingBackendId($meeting);
    // We want to check the BigBlueButton meetings only.
    if ($server_backend_id !== 'bigbluebutton') {
      return;
    }

    // Convert all settings with the "allow" prefix to boolean.
    $settings = $meeting->getSettings();
    foreach ($settings as $key => $value) {
      // Value should be either 0 or 1.
      $value_is_valid = $value === 0 || $value === 1;
      // Key should start with "allow_" or be "auto_start_recording".
      $key_is_valid = str_starts_with($key, 'allow_') || $key === 'auto_start_recording';
      if ($key_is_valid && $value_is_valid) {
        $settings[$key] = (bool) $value;
        $is_changed = TRUE;
      }
    }

    if ($is_changed ?? FALSE) {
      $meeting->set('backend_settings', $settings);
    }
  }

  /**
   * Validates the event address field.
   *
   * Make the "field_event_address" form element required
   * if the event is not online and the events map is enabled.
   *
   * @param array $element
   *   The event address form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state of the entire form.
   */
  public static function validateAddress(array $element, FormStateInterface $form_state): void {
    $is_online = $form_state->getValue(['field_event_meeting', 'meeting_form', 'is_online']);
    $country_code = $form_state->getValue(['field_event_address', 0, 'address', 'country_code']);
    if (!$is_online && !$country_code) {
      $form_state->setErrorByName('field_event_address', t('The country is required.'));
    }
  }

  /**
   * Denies standalone creation of the video_recording_link media type.
   *
   * Only blocks access on the /media/add/video_recording_link route.
   * Inline Entity Form creation within the event form is still allowed.
   *
   * @see hook_ENTITY_TYPE_create_access()
   */
  #[Hook('media_create_access')]
  public function restrictRecordingMediaCreation(AccountInterface $account, array $context, ?string $entity_bundle): AccessResultInterface {
    // EntityAccessControlHandler::createAccess caches the bubbled AccessResult
    // by user/bundle/language only — not by route. Every return path must
    // carry the 'route' cache context so neutral results from non-add routes
    // are not reused on the add routes we want to block.
    $access = AccessResult::neutral()->addCacheContexts(['route']);

    if ($entity_bundle !== 'video_recording_link') {
      return $access;
    }

    $route_name = $this->routeMatch->getRouteName();
    if ($route_name === 'entity.media.add_form' || $route_name === 'entity.media.add_page') {
      return AccessResult::forbidden('This media type can only be created through the event form.')
        ->addCacheContexts(['route']);
    }

    return $access;
  }

  /**
   * Deletes the related meeting entity when an online event is deleted.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node being deleted.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   *
   * @see hook_ENTITY_TYPE_delete()
   */
  #[Hook('node_delete')]
  public function cleanUpMeeting(NodeInterface $node): void {
    if (!$node instanceof Event) {
      return;
    }

    $meeting = $node->getMeeting();
    if ($meeting instanceof MeetingEntityInterface) {
      $meeting->delete();
    }
  }

  /**
   * Determines whether the events map feature is enabled.
   */
  private function isEventsMapEnabled(): bool {
    if (!$this->moduleHandler->moduleExists('social_geolocation_maps')) {
      return FALSE;
    }

    $maps_config = $this->configFactory->get('social_geolocation_maps.settings');
    return (bool) ($maps_config->get('events_map') ?? FALSE);
  }

}
