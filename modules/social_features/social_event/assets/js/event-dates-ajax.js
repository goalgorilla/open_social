/**
 * @file
 * Keeps the event date and time inputs usable while the scheduler refreshes.
 *
 * Drupal disables the input that triggered an AJAX request until the response
 * arrives. A user who goes back to that input in the meantime, for example to
 * correct the date, types into a disabled input and loses what they type. The
 * scheduler refresh only reads the dates, and the input's value is already
 * part of the request by the time it is sent, so enable the input again
 * straight away.
 */

(($) => {
  'use strict';

  $(document).on('ajaxSend', (event, jqXHR, settings) => {
    const name = settings.extraData?._triggering_element_name;
    if (!name) {
      return;
    }

    const input = document.querySelector(
      `[name="${CSS.escape(name)}"][data-ajax-keep-enabled]`,
    );
    if (input) {
      input.disabled = false;
    }
  });
})(jQuery);
