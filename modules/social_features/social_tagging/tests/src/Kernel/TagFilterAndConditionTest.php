<?php

declare(strict_types=1);

namespace Drupal\Tests\social_tagging\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\Entity\View;
use Drupal\views\Views;

/**
 * Tests the AND condition of the tag filters on content overviews.
 *
 * With "use_and_condition" enabled, social_tagging_views_query_alter() only
 * keeps content that has every selected tag.
 *
 * @group social_tagging
 */
class TagFilterAndConditionTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'filter',
    'link',
    'field_group',
    'taxonomy',
    'views',
    'select2',
    'social_core',
    'social_node',
    'social_tagging',
  ];

  /**
   * Tags keyed by name.
   *
   * @var array<string, \Drupal\taxonomy\TermInterface>
   */
  private array $tags = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installConfig(['filter', 'node', 'social_tagging']);

    $this->config('social_tagging.settings')
      ->set('enable_content_tagging', TRUE)
      ->set('allow_category_split', TRUE)
      ->set('use_category_parent', FALSE)
      ->set('use_and_condition', TRUE)
      ->save();

    NodeType::create(['type' => 'topic', 'name' => 'Topic'])->save();

    $this->createCategory('Activity', ['Alumni', 'WBAA']);
    $this->createCategory('Country', ['Albania', 'Kosovo']);

    $this->createTopic('Alumni in Albania', ['Alumni', 'Albania']);
    $this->createTopic('Alumni only', ['Alumni']);
    $this->createTopic('Albania only', ['Albania']);
    $this->createTopic('WBAA in Albania', ['WBAA', 'Albania']);
    $this->createTopic('Alumni in Kosovo', ['Alumni', 'Kosovo']);

    $this->createLatestTopicsView();

    // Node access is not what is being tested here.
    $this->setUpCurrentUser([], ['access content', 'bypass node access']);
  }

  /**
   * Two filters sharing an identifier must still match the selected tag.
   *
   * This happens on sites whose stored view config kept the filter of a tag
   * category that was later recreated under a new term ID: the stored filter
   * and the one added by SocialTaggingOverrides then both receive the
   * selected tag.
   */
  public function testFiltersWithSameIdentifierMatchSelectedTag(): void {
    $filters = $this->config('views.view.latest_topics')
      ->get('display.page_latest_topics.display_options.filters');
    $filters['social_tagging_target_id_999999'] = $this->tagFilter('social_tagging_target_id_999999', 'activity');
    $this->config('views.view.latest_topics')
      ->set('display.page_latest_topics.display_options.filters', $filters)
      ->save();

    $this->assertSame(
      ['Alumni in Albania', 'Alumni in Kosovo', 'Alumni only'],
      $this->filterTopics(['activity' => $this->tagId('Alumni')]),
    );
  }

  /**
   * Only content that has a tag from every filtered category is returned.
   */
  public function testContentMustHaveAllSelectedTags(): void {
    $this->assertSame(
      ['Alumni in Albania'],
      $this->filterTopics([
        'activity' => $this->tagId('Alumni'),
        'country' => $this->tagId('Albania'),
      ]),
    );
  }

  /**
   * Nothing is returned when no content has all selected tags together.
   */
  public function testNoResultsWhenNoContentHasAllSelectedTags(): void {
    $this->assertSame(
      [],
      $this->filterTopics([
        'activity' => $this->tagId('WBAA'),
        'country' => $this->tagId('Kosovo'),
      ]),
    );
  }

  /**
   * Creates a tag category with child tags usable on topics.
   *
   * @param string $name
   *   The category name.
   * @param string[] $children
   *   The names of the tags in the category.
   */
  private function createCategory(string $name, array $children): void {
    $category = Term::create([
      'vid' => 'social_tagging',
      'name' => $name,
      'field_category_usage' => serialize(['node_topic']),
    ]);
    $category->save();

    foreach ($children as $child) {
      $tag = Term::create([
        'vid' => 'social_tagging',
        'name' => $child,
        'parent' => $category->id(),
      ]);
      $tag->save();
      $this->tags[$child] = $tag;
    }
  }

  /**
   * Gets the ID of a tag as the exposed filter input expects it.
   *
   * @param string $name
   *   The tag name.
   *
   * @return string
   *   The tag ID.
   */
  private function tagId(string $name): string {
    return (string) $this->tags[$name]->id();
  }

  /**
   * Creates a published topic with the given tags.
   *
   * @param string $title
   *   The topic title.
   * @param string[] $tags
   *   The names of the tags to add.
   */
  private function createTopic(string $title, array $tags): void {
    Node::create([
      'type' => 'topic',
      'title' => $title,
      'status' => TRUE,
      'social_tagging' => array_map(
        fn (string $tag): int|string|null => $this->tags[$tag]->id(),
        $tags,
      ),
    ])->save();
  }

  /**
   * Creates a minimal version of the "All topics" overview.
   *
   * Only the view and display IDs matter: SocialTaggingOverrides adds the tag
   * filters to them and social_tagging_views_query_alter() applies the AND
   * condition to them.
   */
  private function createLatestTopicsView(): void {
    View::create([
      'id' => 'latest_topics',
      'label' => 'Latest topics',
      'base_table' => 'node_field_data',
      'base_field' => 'nid',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_title' => 'Default',
          'display_plugin' => 'default',
          'position' => 0,
          'display_options' => [
            'access' => ['type' => 'none'],
            'cache' => ['type' => 'none'],
            // The AND condition adds a HAVING clause, which only groups per
            // node when the query is distinct like the real overviews.
            'query' => [
              'type' => 'views_query',
              'options' => ['distinct' => TRUE],
            ],
            'exposed_form' => ['type' => 'basic'],
            'pager' => ['type' => 'none'],
            'style' => ['type' => 'default'],
            'row' => ['type' => 'entity:node'],
            'sorts' => [
              'created' => [
                'id' => 'created',
                'table' => 'node_field_data',
                'field' => 'created',
                'order' => 'DESC',
                'entity_type' => 'node',
                'entity_field' => 'created',
                'plugin_id' => 'date',
              ],
            ],
          ],
        ],
        'page_latest_topics' => [
          'id' => 'page_latest_topics',
          'display_title' => 'Page',
          'display_plugin' => 'page',
          'position' => 1,
          'display_options' => [
            'path' => 'all-topics',
            'defaults' => [
              'filters' => FALSE,
              'filter_groups' => FALSE,
            ],
            'filters' => [],
            'filter_groups' => [
              'operator' => 'AND',
              'groups' => [1 => 'AND'],
            ],
          ],
        ],
      ],
    ])->save();
  }

  /**
   * Builds an exposed tag filter like the ones SocialTaggingOverrides adds.
   *
   * @param string $id
   *   The filter ID.
   * @param string $identifier
   *   The exposed filter identifier.
   *
   * @return array<string, mixed>
   *   The filter definition.
   */
  private function tagFilter(string $id, string $identifier): array {
    return [
      'id' => $id,
      'table' => 'node__social_tagging',
      'field' => 'social_tagging_target_id',
      'relationship' => 'none',
      'group_type' => 'group',
      'operator' => '=',
      'value' => ['min' => '', 'max' => '', 'value' => ''],
      'group' => 2,
      'exposed' => TRUE,
      'expose' => [
        'operator_id' => $id . '_op',
        'label' => $identifier,
        'operator' => $id . '_op',
        'identifier' => $identifier,
        'required' => FALSE,
        'remember' => FALSE,
        'multiple' => FALSE,
      ],
      'is_grouped' => FALSE,
      'entity_type' => 'node',
      'entity_field' => 'social_tagging',
      'plugin_id' => 'numeric',
    ];
  }

  /**
   * Runs the overview with the given exposed input.
   *
   * @param array<string, string> $input
   *   The exposed input, keyed by filter identifier.
   *
   * @return string[]
   *   The titles of the returned topics, sorted alphabetically.
   */
  private function filterTopics(array $input): array {
    // The tag filters are config overrides, so they must be recalculated now
    // that the tags exist and the stored view config may have changed.
    $this->container->get('config.factory')->reset();
    $this->container->get('entity_type.manager')->getStorage('view')->resetCache();
    drupal_static_reset();

    $view = Views::getView('latest_topics');
    $this->assertNotNull($view);
    $view->setDisplay('page_latest_topics');
    $view->setExposedInput($input);
    $view->execute();

    $titles = array_map(
      fn (Node $node): string => (string) $node->label(),
      Node::loadMultiple(array_column($view->result, 'nid')),
    );
    $titles = array_values($titles);
    sort($titles);

    return $titles;
  }

}
