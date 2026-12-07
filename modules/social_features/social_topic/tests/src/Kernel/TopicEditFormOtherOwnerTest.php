<?php

declare(strict_types=1);

namespace Drupal\Tests\social_topic\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\file\Entity\File;
use Drupal\group\Entity\GroupRelationship;
use Drupal\group\Entity\GroupRelationshipInterface;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\social_group\Entity\Group;
use Drupal\taxonomy\Entity\Term;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;

/**
 * Tests saving the edit form of a group topic the editor doesn't own.
 *
 * Content of a deleted account is reassigned to the anonymous user, and an
 * author can leave the group their topic is in. A group member who may edit
 * such a topic must be able to save it, without the topic leaving the group,
 * losing its visibility or getting a new author.
 *
 * @group social_topic
 */
class TopicEditFormOtherOwnerTest extends SocialTopicGraphQLKernelTestBase {

  /**
   * The group the topic lives in.
   */
  protected Group $group;

  /**
   * The group manager who edits the topic.
   */
  protected UserInterface $editor;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Not core's default, to prove the label comes from the configuration.
    $this->config('user.settings')->set('anonymous', 'Nameless visitor')->save();

    $group = Group::create([
      'type' => 'flexible_group',
      'label' => 'Closed group',
      'field_flexible_group_visibility' => 'members',
      'field_group_allowed_visibility' => ['group'],
    ]);
    $group->save();
    $this->group = $group;

    // A plain group member can't edit topics of others, a group manager can.
    $editor = $this->createUser(['access content', 'view terms in topic_types', 'select terms in topic_types']);
    $this->assertInstanceOf(UserInterface::class, $editor);
    $this->editor = $editor;
    $this->group->addMember($this->editor, ['group_roles' => ['flexible_group-group_manager']]);
  }

  /**
   * A topic owned by the anonymous user can be saved by a group member.
   */
  public function testTopicOwnedByAnonymousUser(): void {
    $anonymous = User::load(0);
    $this->assertInstanceOf(UserInterface::class, $anonymous);

    $this->assertTopicIsKeptAfterSave($this->createGroupTopic($anonymous));
  }

  /**
   * A topic owned by a former group member can be saved by a group member.
   */
  public function testTopicOwnedByFormerMember(): void {
    $former_member = $this->createUser();
    $this->assertInstanceOf(UserInterface::class, $former_member);
    $this->group->addMember($former_member);
    $topic = $this->createGroupTopic($former_member);
    $this->group->removeMember($former_member);
    $this->assertFalse($this->group->hasMember($former_member), 'precondition: the owner left the group');

    $this->assertTopicIsKeptAfterSave($topic);
  }

  /**
   * Creates a topic in the group with visibility "group".
   *
   * @param \Drupal\user\UserInterface $owner
   *   The owner of the topic.
   *
   * @return \Drupal\node\NodeInterface
   *   The topic.
   */
  protected function createGroupTopic(UserInterface $owner): NodeInterface {
    $topic_type = Term::create(['vid' => 'topic_types', 'name' => 'News']);
    $topic_type->save();

    // Core's file widget can't be built in a programmed submission when the
    // field is empty, so the topic gets an attachment.
    file_put_contents('public://attachment.txt', 'Attachment');
    $attachment = File::create(['uri' => 'public://attachment.txt', 'status' => 1]);
    $attachment->save();

    $topic = Node::create([
      'type' => 'topic',
      'title' => 'Topic of someone else',
      'body' => [['value' => 'Body description text']],
      'field_content_visibility' => 'group',
      'field_topic_type' => $topic_type->id(),
      'field_files' => [['target_id' => $attachment->id()]],
      'uid' => $owner->id(),
      'status' => 1,
    ]);
    $topic->save();
    $this->group->addRelationship($topic, 'group_node:topic', ['uid' => $owner->id()]);

    return $topic;
  }

  /**
   * Saves the edit form as the editor and asserts the topic is kept as it was.
   *
   * @param \Drupal\node\NodeInterface $topic
   *   The topic to edit.
   */
  protected function assertTopicIsKeptAfterSave(NodeInterface $topic): void {
    $owner_id = $topic->getOwnerId();
    $this->setCurrentUser($this->editor);
    $this->assertNotSame((int) $owner_id, (int) $this->editor->id(), 'precondition: the editor is not the owner');
    $this->assertTrue($topic->access('update', $this->editor), 'precondition: the editor may edit the topic');

    // Submit the form untouched. Every element keeps its default value, only
    // checkboxes and radios need their current value in a programmed
    // submission.
    $form_object = $this->container->get('entity_type.manager')->getFormObject('node', 'edit');
    $form_object->setEntity($topic);
    $topic_type = $topic->get('field_topic_type')->target_id;
    $form_state = (new FormState())->setValues([
      'field_topic_type' => [$topic_type => $topic_type],
      'field_content_visibility' => $topic->get('field_content_visibility')->value,
      'op' => 'Save',
    ]);
    $this->container->get('form_builder')->submitForm($form_object, $form_state);

    $this->assertSame([], array_map('strval', $form_state->getErrors()));

    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache();
    $saved = $storage->load((int) $topic->id());
    $this->assertInstanceOf(NodeInterface::class, $saved);
    $this->assertSame((int) $owner_id, (int) $saved->getOwnerId(), 'The author is unchanged.');
    $this->assertSame('group', $saved->get('field_content_visibility')->value);
    $groups = array_map(
      static fn (GroupRelationshipInterface $relationship): int => (int) $relationship->getGroupId(),
      GroupRelationship::loadByEntity($saved),
    );
    $this->assertSame([(int) $this->group->id()], array_values($groups), 'The topic is still in its group.');
  }

}
