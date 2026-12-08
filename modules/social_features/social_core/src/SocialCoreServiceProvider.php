<?php

namespace Drupal\social_core;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\social_core\Service\FieldUninstallValidatorOverride;
use Drupal\social_eda_dispatcher\Dispatcher;

/**
 * Class SocialCoreServiceProvider.
 *
 * @package Drupal\social_core
 */
class SocialCoreServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    // Overrides language_manager class to test domain language negotiation.
    $definition = $container->getDefinition('entity.autocomplete_matcher');
    $definition->setClass('Drupal\social_core\Entity\EntityAutocompleteMatcher');

    if (is_array($modules = $container->getParameter('container.modules'))) {
      // Check if select 2 is installed before we get the definition, otherwise
      // you get a requested a non-existent service
      // "select2.autocomplete_matcher" on update hooks.
      if (isset($modules['select2'])) {
        $definition = $container->getDefinition('select2.autocomplete_matcher');
        $definition->setClass('Drupal\social_core\Entity\Select2EntityAutocompleteMatcher');
      }
    }

    // Override the field uninstall validator to allow uninstalling modules
    // whose field storages all have enforced dependencies on the module.
    // We swap the class (not decorates) to preserve the service_collector tag.
    if ($container->hasDefinition('field.uninstall_validator')) {
      $definition = $container->getDefinition('field.uninstall_validator');
      $definition->setClass(FieldUninstallValidatorOverride::class);
      $definition->setLazy(FALSE);
    }

    // Always apply English config overrides, also when English is not
    // translated. Sites keep customised English texts in them, for example
    // message templates and the sign up help. The locale module sets this
    // parameter from locale.settings, social_core comes after it in the module
    // order so this value is the one that is used.
    if ($container->hasParameter('language.translate_english')) {
      $container->setParameter('language.translate_english', TRUE);
    }

    // Replaces all EDA Handlers with dummies if there is no Publisher.
    // In this case we expect the class not to be found because it exists
    // outside the Open Social distribution.
    if (!$container->hasDefinition(Dispatcher::class)) {
      foreach ($container->findTaggedServiceIds('social.eda.handler') as $id => $attributes) {
        $definition = $container->getDefinition($id);
        $definition->setClass(EdaDummyHandler::class);
      }
    }
  }

}
