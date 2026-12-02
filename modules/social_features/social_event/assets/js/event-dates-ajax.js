/**
 * @file
 * Keeps the event fields that refresh the meeting scheduler usable, and the
 * scheduler in step with what the user typed last.
 *
 * Changing an event date, time or the number of attendees refreshes the
 * scheduler. Drupal handles each refresh on its own, which goes wrong when the
 * user keeps typing while a refresh is running:
 * - The field that triggered the refresh is disabled until the response
 *   arrives, so whatever the user types into it meanwhile is lost.
 * - Refreshes that run at the same time share the form's cached state on the
 *   server, so a refresh can be answered for values the user did not send, and
 *   the responses can arrive in any order.
 *
 * So the field stays enabled, and a refresh asked for while the form is busy
 * waits; once the form is free, one refresh is sent with all current values.
 */

(($, Drupal) => {
  'use strict';

  // The refresh waiting for the form to be free, by form.
  const waiting = new WeakMap();

  const refreshesScheduler = (ajax) =>
    ajax.element instanceof Element &&
    ajax.element.hasAttribute('data-scheduler-refresh');

  const formIsBusy = (form) =>
    Drupal.ajax.instances.some(
      (ajax) => ajax && ajax.ajaxing && ajax.$form && ajax.$form[0] === form,
    );

  const { beforeSend, eventResponse } = Drupal.Ajax.prototype;

  Drupal.Ajax.prototype.beforeSend = function (xmlhttprequest, options) {
    const result = beforeSend.call(this, xmlhttprequest, options);
    if (refreshesScheduler(this)) {
      // The value is already part of the request, so the field can stay
      // usable.
      this.element.disabled = false;
    }
    return result;
  };

  Drupal.Ajax.prototype.eventResponse = function (element, event) {
    if (refreshesScheduler(this) && this.$form && formIsBusy(this.$form[0])) {
      event.preventDefault();
      event.stopPropagation();
      waiting.set(this.$form[0], this);
      return;
    }
    return eventResponse.call(this, element, event);
  };

  // Send the waiting refresh once nothing else runs on its form. This fires
  // after the response's commands ran, and after a failed request too. Send it
  // straight away rather than later: jQuery still counts the finished request
  // as running at this point, so code that waits for all AJAX to finish (the
  // submit guard, tests) also waits for the waiting refresh.
  $(document).on('ajaxComplete', () => {
    document.querySelectorAll('form').forEach((form) => {
      const ajax = waiting.get(form);
      if (!ajax || formIsBusy(form)) {
        return;
      }
      waiting.delete(form);
      if (document.body.contains(ajax.element)) {
        ajax.eventResponse(ajax.element, $.Event('blur'));
      }
    });
  });

  // Once the form is really submitted, the request carries every value, so the
  // waiting refresh is not needed. The submit guard stops the event before it
  // gets here while it holds a submit back.
  document.addEventListener('submit', (event) => {
    waiting.delete(event.target);
  });
})(jQuery, Drupal);
