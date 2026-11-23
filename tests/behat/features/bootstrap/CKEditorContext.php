<?php

namespace Drupal\social\Behat;

use Behat\Mink\Element\NodeElement;
use Behat\Mink\Exception\ElementNotFoundException;
use Behat\MinkExtension\Context\RawMinkContext;
use Drupal\editor\Entity\Editor;
use Drupal\filter\Entity\FilterFormat;

/**
 * Defines test steps around CKEditor manipulation.
 */
class CKEditorContext extends RawMinkContext {

  /**
   * Turn off ckeditor.
   *
   * @Given I turn off ckeditor
   */
  public function turnOffCkeditor() {
    // Disable ckeditor for basic and full html.
    \Drupal::configFactory()->getEditable('editor.editor.basic_html')->delete();
    \Drupal::configFactory()->getEditable('editor.editor.full_html')->delete();

  }

  /**
   * Turn on mentions for a text format, as a site manager would in its form.
   *
   * @Given mentions are enabled on the :format text format
   */
  public function enableMentionsOnTextFormat(string $format) : void {
    $filter_format = FilterFormat::load($format);
    assert($filter_format instanceof FilterFormat, "Text format $format does not exist.");
    $filter_format->setFilterConfig('filter_mentions', [
      'status' => TRUE,
      'weight' => 10,
      'settings' => [
        'mentions_filter' => [
          'ProfileMention' => 'ProfileMention',
          'UserMention' => 'UserMention',
        ],
      ],
    ]);
    $filter_format->save();

    $editor = Editor::load($format);
    assert($editor instanceof Editor, "Text format $format has no editor.");
    $settings = $editor->getSettings();
    $settings['plugins']['social_mentions_mention'] = ['enabled' => TRUE];
    $editor->setSettings($settings)->save();
  }

  /**
   * Allow typing in the CKEditor.
   *
   * @When /^I fill in the "([^"]*)" WYSIWYG editor with "([^"]*)"$/
   */
  public function iFillInTheWysiwygEditor($locator, $text) {
    $field = $this->getSession()->getPage()->findField($locator);

    // A random string to use in a script, if the script is evaluated
    // multiple times in the same test we need to make sure that each
    // time the CKEditor instance has a unique name.
    $string = bin2hex(openssl_random_pseudo_bytes(10));
    $string = "a" . $string;

    if (NULL === $field) {
      throw new ElementNotFoundException($this->getSession()->getDriver(), 'form field', 'id|name|label|value|placeholder', $locator);
    }

    $id = str_replace('edit-', '', $field->getAttribute('id'));
    // If the CKEditor is loaded with AJAX, it could be that it gets
    // appended a unique identifier, so we need to remove that.
    if (str_contains($id, "--")) {
      $id = explode("--", $id);
      $id = $id[0];
    }

    $editor = "div.js-form-item-" . $id . " .ck-editor__editable";
    $script = "
      let $string = document.querySelector(\"$editor\");
      if ($string.ckeditorInstance) {
        const editorInstance = $string.ckeditorInstance;
        if (editorInstance) {
          editorInstance.setData(\"$text\");
        } else {
          throw new Exception('Could not get the editor instance!');
        }
      } else {
        throw new Exception('Could not find the element!');
      }
    ";

    $this->getSession()->executeScript($script);
  }

  /**
   * Type at the end of a CKEditor 5 field with real key presses.
   *
   * Unlike setData(), key presses trigger typing features such as mentions.
   *
   * @When I type :text in the :locator WYSIWYG editor
   */
  public function iTypeInTheWysiwygEditor(string $text, string $locator): void {
    $xpath = $this->focusEndOfEditor($locator);
    $driver = $this->getSession()->getDriver();
    foreach (mb_str_split($text) as $char) {
      $driver->keyDown($xpath, $char);
      $driver->keyUp($xpath, $char);
    }
  }

  /**
   * Press Backspace once at the end of a CKEditor 5 field.
   *
   * @When I press backspace in the :locator WYSIWYG editor
   */
  public function iPressBackspaceInTheWysiwygEditor(string $locator): void {
    $xpath = $this->focusEndOfEditor($locator);
    $driver = $this->getSession()->getDriver();
    $driver->keyDown($xpath, 8);
    $driver->keyUp($xpath, 8);
  }

  /**
   * Choose a person from the CKEditor 5 mention suggestions.
   *
   * @When I select :name from the mention suggestions
   */
  public function iSelectFromTheMentionSuggestions(string $name): void {
    $this->waitForMentionSuggestion($name)->click();
  }

  /**
   * Assert that a mention suggestion shows a picture next to the name.
   *
   * @Then I should see :name with a picture in the mention suggestions
   */
  public function assertMentionSuggestionHasPicture(string $name): void {
    if ($this->waitForMentionSuggestion($name)->find('css', 'img') === NULL) {
      throw new \RuntimeException(sprintf('The mention suggestion "%s" has no picture.', $name));
    }
  }

  /**
   * Open the Embed Content screen in the CKEditor.
   *
   * @When /^I click on the embed icon in the WYSIWYG editor$/
   */
  public function clickEmbedIconInWysiwygEditor() {
    $name = 'Url Embed';

    $session = $this->getSession();
    $element = $session->getPage()->find(
      'xpath',
      "//button[span[text()='$name']]"
    );
    if (NULL === $element) {
      throw new \InvalidArgumentException(sprintf('Could not evaluate ckeditor button: "%s"', $name));
    }

    $element->click();
  }

  /**
   * Open the add image dialog in the CKEditor.
   *
   * @When /^I click on the image icon in the WYSIWYG editor$/
   */
  public function clickImageIconInWysiwygEditor() {
    $cssSelector = 'a.cke_button__drupalimage';

    $session = $this->getSession();
    $element = $session->getPage()->find(
      'xpath',
      $session->getSelectorsHandler()->selectorToXpath('css', $cssSelector)
    );
    if (NULL === $element) {
      throw new \InvalidArgumentException(sprintf('Could not evaluate CSS Selector: "%s"', $cssSelector));
    }

    $element->click();
  }

  /**
   * Wait for a visible CKEditor 5 mention suggestion containing a name.
   *
   * @param string $name
   *   The text the suggestion must contain.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The suggestion button.
   */
  protected function waitForMentionSuggestion(string $name): NodeElement {
    $session = $this->getSession();
    $session->wait(10000, sprintf(
      "[...document.querySelectorAll('.ck-mentions .ck-button')].some((button) => button.offsetParent !== null && button.textContent.includes(%s))",
      json_encode($name),
    ));

    foreach ($session->getPage()->findAll('css', '.ck-mentions .ck-button') as $button) {
      if ($button->isVisible() && str_contains($button->getText(), $name)) {
        return $button;
      }
    }

    throw new \RuntimeException(sprintf('No mention suggestion containing "%s" appeared.', $name));
  }

  /**
   * Put the caret at the end of a CKEditor 5 field and focus it.
   *
   * @param string $locator
   *   The label, id or name of the field.
   *
   * @return string
   *   The XPath of the editable element.
   */
  protected function focusEndOfEditor(string $locator): string {
    $field = $this->getSession()->getPage()->findField($locator);
    if (NULL === $field) {
      throw new ElementNotFoundException($this->getSession()->getDriver(), 'form field', 'id|name|label|value|placeholder', $locator);
    }

    $editable = $this->getSession()->getPage()->find('css', '[data-drupal-selector="' . $field->getAttribute('data-drupal-selector') . '"] + .ck-editor .ck-editor__editable');
    if (NULL === $editable) {
      throw new ElementNotFoundException($this->getSession()->getDriver(), 'CKEditor 5 editable', 'css', $locator);
    }

    $this->getSession()->executeScript("{
      const editor = document.evaluate(" . json_encode($editable->getXpath()) . ", document, null, XPathResult.FIRST_ORDERED_NODE_TYPE, null).singleNodeValue.ckeditorInstance;
      const root = editor.model.document.getRoot();
      editor.model.change((writer) => writer.setSelection(root.getChild(root.childCount - 1), 'end'));
      editor.editing.view.focus();
    }");

    return $editable->getXpath();
  }

  /**
   * Get the wysiwyg instance variable to use in Javascript.
   *
   * @param string $instanceId
   *   The instanceId used by the WYSIWYG module to identify the instance.
   *
   * @throws \Exception
   *   Throws an exception if the editor does not exist.
   *
   * @return string
   *   A Javascript expression representing the WYSIWYG instance.
   */
  protected function getWysiwygInstance($instanceId) {
    $instance = "CKEDITOR.instances['$instanceId']";
    if (!$this->getSession()->evaluateScript("return !!$instance")) {
      throw new \Exception(sprintf('The editor "%s" was not found on the page %s', $instanceId, $this->getSession()->getCurrentUrl()));
    }
    return $instance;
  }

}
