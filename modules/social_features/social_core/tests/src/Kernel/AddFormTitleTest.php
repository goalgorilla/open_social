<?php

namespace Drupal\Tests\social_core\Kernel;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\KernelTests\KernelTestBase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the title callback of overridden entity add pages.
 *
 * @group social_core
 */
class AddFormTitleTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'social_core',
    'social_core_test',
    'views_bulk_operations',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Tests that the title is for the route being titled, not the current one.
   *
   * A breadcrumb on the add page's access-denied response titles the add page
   * while the current route is system.403, which has no title override.
   */
  public function testTitleOfAnotherRouteThanTheCurrentOne(): void {
    $request_stack = $this->container->get('request_stack');
    $request_stack->push($this->createRouteRequest('system.403'));

    $request = $this->createRouteRequest('social_core_test.add_form_title');
    $title = $this->container->get('title_resolver')
      ->getTitle($request, $request->attributes->get(RouteObjectInterface::ROUTE_OBJECT));

    // The test's own request, which has a session, is needed on tear down.
    $request_stack->pop();

    $this->assertSame('Create a widget', $title);
  }

  /**
   * Creates a request that is routed to the given route.
   *
   * @param string $route_name
   *   The route name.
   *
   * @return \Symfony\Component\HttpFoundation\Request
   *   The request.
   */
  private function createRouteRequest(string $route_name): Request {
    $route = $this->container->get('router.route_provider')->getRouteByName($route_name);
    $request = Request::create($route->getPath());
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, $route_name);
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, $route);
    return $request;
  }

}
