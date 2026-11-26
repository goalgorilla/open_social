/**
 * @file
 */

(function ($, once) {

  "use strict";

  // Checks if a textarea uses a text editor. The plain-textarea mentions move
  // the field name to a hidden input that is only updated on input events,
  // which an editor such as CKEditor 5 never fires on the textarea, so any
  // change made in the editor would be lost on submit.
  // The editor's own attribute is only set once it attaches, so the text
  // format of the field is checked as well.
  var usesTextEditor = function (textarea, settings) {
    if (textarea.hasAttribute('data-ckeditor5-id')) {
      return true;
    }

    var formatSelector = textarea.id ? document.querySelector('[data-editor-for="' + CSS.escape(textarea.id) + '"]') : null;
    var format = formatSelector ? formatSelector.value : null;

    return !!(format && settings.editor && settings.editor.formats && settings.editor.formats[format]);
  };

  // Gets the CKEditor 5 instance of a textarea, if it has one.
  var getCkeditor5 = function (textarea) {
    var id = textarea ? textarea.getAttribute('data-ckeditor5-id') : null;
    return id && Drupal.CKEditor5Instances ? Drupal.CKEditor5Instances.get(id) : null;
  };

  // Render Mention Item.
  var renderMentionItem = function (ul, item) {
    var $li = $("<li />"),
      $a = $("<a />", {
        class: "mention__item"
      }).appendTo($li);

    $a.append(item.html_item);
    return $li.appendTo(ul);
  };

  // Markup for Mention Item.
  var markupMentionItem = function(item, settings) {
    var type = settings.socialMentions.suggestionsFormat;
    if (type == "full_name" || (type == "all" && item.profile_id)) {
      return settings.socialMentions.prefix + item.profile_id + settings.socialMentions.suffix;
    }
    return settings.socialMentions.prefix + item.name + settings.socialMentions.suffix;
  };

  // Adds mention input config for the textarea.
  var initMentions = function(element, context, settings) {
    const $textarea = $(element).mentionsInput({
      source: settings.path.baseUrl + "mentions-autocomplete",
      autocomplete: {
        renderItem: function(ul, item) {
          return renderMentionItem(ul, item);
        },
        open: function(event, ui) {
          if (window.matchMedia("(min-width: 600px)").matches) {
            var commentTextarea = $(this).offset().top + $(this).height();
            var userList = $(this).siblings(".ui-autocomplete");
            var userListHeight = $(userList).innerHeight();
            var mainHeight = $('.main-container').innerHeight();
            var documentHeight = $(document).scrollTop() + $(window).height();
            var distanceFromBottom = (documentHeight - commentTextarea);
            if ((distanceFromBottom < userListHeight) || (mainHeight < (commentTextarea + userListHeight))) {
              // class rule set bottom and top position
              // so list displays above the textarea
              $(userList).addClass("upward");
            }
          }
        }
      },
      markup: function(item) {
        return markupMentionItem(item, settings);
      },
      template: function(item) {
        return item.value;
      }
    });

    // Init existing mentions.
    if (settings.socialMentions.initMentions?.mentions?.length) {
      const mentionsInput = $textarea.data("mentionsInput");
      $(settings.socialMentions.initMentions.mentions).each(function () {
        mentionsInput._addMention(this);
      });
      mentionsInput._setValue(settings.socialMentions.initMentions.text);
      mentionsInput.input.trigger('change.mentionsInput');
    }

    // Hook up the autogrow resize event to the highligher resize event handler.
    $textarea.on('autosize:resized', function () { $(element).trigger('resize.mentionsInput'); });
  };

  // Initiate mentions.
  Drupal.behaviors.socialMentions = {
    attach: function(context, settings) {
      var formIds = ".comment-form, #social-post-entity-form";
      const $socialMentionsOnce = $(once('socialMentions', formIds));
      $socialMentionsOnce.each(function (i, element) {
        $.each($(".form-textarea", element), function (i, textarea) {
          // A CKEditor 5 field handles mentions through its own plugin.
          if (!usesTextEditor(textarea, settings)) {
            initMentions(textarea, context, settings);
          }
        });
      });
    }
  };

  // Adds a custom behaviour for clicking on the reply button.
  Drupal.behaviors.socialMentionsReply = {
    attach: function (context, settings) {
      const $socialMentionsReplyOnce =  $(once('socialMentionsReply', '.comment-form', context));
      $socialMentionsReplyOnce.each(function (i, e) {
        var form = e,
          $textarea = $(".form-textarea", form),
          mentionsInput = $textarea.data("mentionsInput");

        if (typeof $("[data-drupal-selector=\"comment-form\"]").offset() !== "undefined") {
          $(".comments .comment__reply-btn a").on("click", function () {
            $("html, body").animate({
              scrollTop: $("[data-drupal-selector=\"comment-form\"]").offset().top
            }, 1000);
          });
        }

        // Make sure we remove any open reply comment forms,
        // we want to add "replying" to main comment form.
        // we ensure this class is only added to reply forms in
        // socialbase/includes/form.inc.
        $(".js-comment .comment__reply-btn a").on("click", function () {
          const $socialMentionsReplyFormCloseOnce = $(once('socialMentionsReplyFormClose', '.ajax-comments-form-reply'));
          $socialMentionsReplyFormCloseOnce.each(function (i, e) {
            $(this).parent('.comments').remove();
            $(this).remove();
          });
        });

        $(".mention-reply").on("click", function (e) {
          e.preventDefault();
          // Make sure we remove any open reply comment forms,
          // we want to add "replying" to main comment form.
          // we ensure this class is only added to reply forms in
          // socialbase/includes/form.inc.
          const $socialMentionsReplyOnReplyFormCloseOnce = $(once('socialMentionsReplyOnReplyFormClose', '.ajax-comments-form-reply'));
          $socialMentionsReplyOnReplyFormCloseOnce.each(function (i, e) {
            $(this).remove();
          });

          var author = $(this).data("author");
          var editor5 = getCkeditor5($textarea[0]);

          if (author) {
            if (editor5) {
              // Insert the author as a mention through the CKEditor 5
              // mentions plugin, so it is stored as the usual token.
              var token = markupMentionItem({ name: author.username, profile_id: author.profile_id }, settings);
              editor5.setData('');
              editor5.execute('mention', {
                marker: '@',
                mention: {
                  id: '@' + token
                },
                text: author.value,
                range: editor5.model.document.selection.getFirstRange()
              });
              editor5.model.change(function (writer) {
                writer.setSelection(editor5.model.document.getRoot(), 'end');
              });
              editor5.editing.view.focus();

              // The comment is no longer a reply once the mention is removed.
              form.socialMentionsReplyToken = token;
              if (form.socialMentionsReplyWatched !== editor5) {
                form.socialMentionsReplyWatched = editor5;
                editor5.model.document.on('change:data', function () {
                  if (form.socialMentionsReplyToken && editor5.getData().indexOf(Drupal.checkPlain(form.socialMentionsReplyToken)) === -1) {
                    form.socialMentionsReplyToken = null;
                    $(".parent-comment", form).val("");
                  }
                });
              }
            }
            else {
              $textarea.val(author.value + ' ');

              mentionsInput.mentions.length = 0;
              mentionsInput._updateMentions();
              mentionsInput._addMention({
                name: author.value,
                pos: 0,
                uid: author.uid,
                profile_id: author.profile_id
              });
              mentionsInput._updateValue();

              $textarea.focus();
            }

            if (this.hash.length) {
              var pid = this.hash.substr(1);

              $(".parent-comment", form).val(pid);
            }
          }
        });
      });
    }
  };

})(jQuery, once);
